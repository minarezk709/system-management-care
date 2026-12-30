<?php

declare(strict_types=1);

namespace App\Modules\Nursing\Presentation\Http\Controllers;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Nursing\Infrastructure\Models\MedicationAdminRecord;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class NursingController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function listMar(Request $request): JsonResponse
    {
        $query = MedicationAdminRecord::query()->orderBy('scheduled_at');
        if ($request->filled('admission_public_id')) {
            $adm = DB::table('admissions')
                ->where('organization_id', $this->tenantContext->organizationId())
                ->where('public_id', (string) $request->string('admission_public_id'))
                ->first(['id']);
            if ($adm !== null) {
                $query->where('admission_id', (int) $adm->id);
            }
        }

        return ApiResponse::success($query->limit(100)->get());
    }

    public function scheduleMar(Request $request): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();
        $validated = $request->validate([
            'admission_public_id' => ['required', 'uuid'],
            'drug_name' => ['required', 'string', 'max:200'],
            'dose' => ['required', 'string', 'max:80'],
            'route' => ['required', 'in:oral,iv,im,sc,inhaled,topical'],
            'batch_number' => ['nullable', 'string', 'max:64'],
            'scheduled_at' => ['required', 'date'],
        ]);

        $adm = DB::table('admissions')
            ->where('organization_id', $orgId)
            ->where('public_id', $validated['admission_public_id'])
            ->first(['id', 'patient_id']);
        if ($adm === null) {
            throw new DomainException('Admission not found.', 'ADMISSION_NOT_FOUND', 404);
        }

        $record = MedicationAdminRecord::query()->create([
            'organization_id' => $orgId,
            'admission_id' => (int) $adm->id,
            'patient_id' => (int) $adm->patient_id,
            'drug_name' => trim($validated['drug_name']),
            'dose' => trim($validated['dose']),
            'route' => $validated['route'],
            'batch_number' => $validated['batch_number'] ?? null,
            'scheduled_at' => $validated['scheduled_at'],
            'status' => 'scheduled',
        ]);

        return ApiResponse::success($record, 201);
    }

    /**
     * Hard-enforces 5-Rights Medication Verification before allowing status = administered.
     */
    public function administerMar(Request $request, string $marPublicId): JsonResponse
    {
        /** @var MedicationAdminRecord|null $mar */
        $mar = MedicationAdminRecord::query()->where('public_id', $marPublicId)->first();
        if ($mar === null) {
            return ApiResponse::problem('Not Found', 404, 'MAR_NOT_FOUND', 'MAR entry not found.');
        }

        $validated = $request->validate([
            'status' => ['required', 'in:administered,held,refused'],
            'right_patient_verified' => ['required', 'boolean'],
            'right_drug_verified' => ['required', 'boolean'],
            'right_dose_verified' => ['required', 'boolean'],
            'right_route_verified' => ['required', 'boolean'],
            'right_time_verified' => ['required', 'boolean'],
            'batch_number' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:400'],
        ]);

        if ($validated['status'] === 'administered') {
            $allFive = $validated['right_patient_verified']
                && $validated['right_drug_verified']
                && $validated['right_dose_verified']
                && $validated['right_route_verified']
                && $validated['right_time_verified'];

            if (! $allFive) {
                throw new DomainException(
                    'All 5 Medication Rights (Patient, Drug, Dose, Route, Time) must be verified before administering.',
                    'MAR_FIVE_RIGHTS_INCOMPLETE',
                    422
                );
            }
        }

        $mar->forceFill([
            'status' => $validated['status'],
            'right_patient_verified' => (bool) $validated['right_patient_verified'],
            'right_drug_verified' => (bool) $validated['right_drug_verified'],
            'right_dose_verified' => (bool) $validated['right_dose_verified'],
            'right_route_verified' => (bool) $validated['right_route_verified'],
            'right_time_verified' => (bool) $validated['right_time_verified'],
            'batch_number' => $validated['batch_number'] ?? $mar->batch_number,
            'notes' => $validated['notes'] ?? null,
            'administered_at' => $validated['status'] === 'administered' ? now() : null,
            'administered_by_user_id' => (int) $request->user()?->getAuthIdentifier(),
        ])->save();

        OutboxEvent::record($mar->organization_id, 'nursing.mar.recorded', 'MedicationAdminRecord', $mar->public_id, [
            'drug_name' => $mar->drug_name,
            'status' => $mar->status,
        ]);

        $this->auditLogger->record('nursing', 'mar.administer', 'MedicationAdminRecord', $mar->public_id, afterState: [
            'drug_name' => $mar->drug_name,
            'status' => $mar->status,
            'five_rights_verified' => $validated['status'] === 'administered',
        ], organizationId: $mar->organization_id);

        return ApiResponse::success($mar);
    }

    public function recordAssessment(Request $request): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();
        $validated = $request->validate([
            'admission_public_id' => ['required', 'uuid'],
            'morse_fall_score' => ['nullable', 'integer', 'between:0,125'],
            'braden_pressure_score' => ['nullable', 'integer', 'between:6,23'],
            'intake_ml' => ['sometimes', 'integer', 'min:0'],
            'output_ml' => ['sometimes', 'integer', 'min:0'],
            'care_plan_notes' => ['nullable', 'string'],
            'shift_handover_sbar' => ['nullable', 'string'],
        ]);

        $adm = DB::table('admissions')
            ->where('organization_id', $orgId)
            ->where('public_id', $validated['admission_public_id'])
            ->first(['id', 'patient_id']);
        if ($adm === null) {
            throw new DomainException('Admission not found.', 'ADMISSION_NOT_FOUND', 404);
        }

        $publicId = Str::uuid7()->toString();
        $intake = (int) ($validated['intake_ml'] ?? 0);
        $output = (int) ($validated['output_ml'] ?? 0);

        DB::table('nursing_assessments')->insert([
            'public_id' => $publicId,
            'organization_id' => $orgId,
            'admission_id' => (int) $adm->id,
            'patient_id' => (int) $adm->patient_id,
            'morse_fall_score' => $validated['morse_fall_score'] ?? null,
            'braden_pressure_score' => $validated['braden_pressure_score'] ?? null,
            'intake_ml' => $intake,
            'output_ml' => $output,
            'care_plan_notes' => $validated['care_plan_notes'] ?? null,
            'shift_handover_sbar' => $validated['shift_handover_sbar'] ?? null,
            'nurse_user_id' => (int) $request->user()?->getAuthIdentifier(),
            'assessed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ApiResponse::success([
            'public_id' => $publicId,
            'fluid_balance_ml' => $intake - $output,
            'high_fall_risk' => isset($validated['morse_fall_score']) && (int) $validated['morse_fall_score'] >= 45,
            'high_pressure_injury_risk' => isset($validated['braden_pressure_score']) && (int) $validated['braden_pressure_score'] <= 12,
        ], 201);
    }
}
