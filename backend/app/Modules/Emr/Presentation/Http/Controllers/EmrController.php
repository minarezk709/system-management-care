<?php

declare(strict_types=1);

namespace App\Modules\Emr\Presentation\Http\Controllers;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Emr\Application\Actions\EmrClinicalWorkflowAction;
use App\Modules\Emr\Infrastructure\Models\ClinicalNote;
use App\Modules\Emr\Infrastructure\Models\Diagnosis;
use App\Modules\Emr\Infrastructure\Models\Encounter;
use App\Modules\Emr\Infrastructure\Models\VitalSign;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class EmrController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function listEncounters(): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();
        $rows = DB::table('encounters as e')
            ->join('patients as p', 'p.id', '=', 'e.patient_id')
            ->where('e.organization_id', $orgId)
            ->orderByDesc('e.started_at')
            ->limit(100)
            ->get([
                'e.public_id',
                'e.encounter_number',
                'e.encounter_type',
                'e.status',
                'e.chief_complaint',
                'e.started_at',
                'e.closed_at',
                'p.public_id as patient_public_id',
                'p.mrn as patient_mrn',
                'p.full_name_ar as patient_name_ar',
                'p.full_name_en as patient_name_en',
            ]);

        return ApiResponse::success($rows);
    }

    public function openEncounter(Request $request, EmrClinicalWorkflowAction $action): JsonResponse
    {
        $validated = $request->validate([
            'patient_public_id' => ['required', 'uuid'],
            'department_public_id' => ['required', 'uuid'],
            'clinic_public_id' => ['nullable', 'uuid'],
            'appointment_public_id' => ['nullable', 'uuid'],
            'encounter_type' => ['sometimes', 'in:opd,ipd,er,day_case'],
            'chief_complaint' => ['nullable', 'string', 'max:500'],
        ]);

        return ApiResponse::success($action->openEncounter($validated, (int) $request->user()?->getAuthIdentifier()), 201);
    }

    public function showEncounter(string $encounterPublicId): JsonResponse
    {
        /** @var Encounter|null $encounter */
        $encounter = Encounter::query()->with(['vitals', 'notes.amendments', 'diagnoses'])->where('public_id', $encounterPublicId)->first();
        if ($encounter === null) {
            return ApiResponse::problem('Not Found', 404, 'ENCOUNTER_NOT_FOUND', 'Encounter not found.');
        }

        $patient = DB::table('patients')->where('id', $encounter->patient_id)->first(['public_id', 'mrn', 'full_name_ar', 'full_name_en', 'gender', 'blood_group', 'date_of_birth']);
        if ($patient !== null) {
            $this->auditLogger->recordPhiAccess((string) $patient->public_id, 'Encounter', 'view', false, $encounter->organization_id);
        }

        $orders = DB::table('service_orders')->where('encounter_id', $encounter->id)->orderByDesc('ordered_at')->get();

        return ApiResponse::success([
            'encounter' => $encounter,
            'patient' => $patient,
            'orders' => $orders,
        ]);
    }

    public function recordVitals(Request $request, string $encounterPublicId): JsonResponse
    {
        /** @var Encounter|null $encounter */
        $encounter = Encounter::query()->where('public_id', $encounterPublicId)->first();
        if ($encounter === null) {
            return ApiResponse::problem('Not Found', 404, 'ENCOUNTER_NOT_FOUND', 'Encounter not found.');
        }

        $validated = $request->validate([
            'systolic_bp' => ['nullable', 'integer', 'between:40,300'],
            'diastolic_bp' => ['nullable', 'integer', 'between:20,200'],
            'heart_rate' => ['nullable', 'integer', 'between:20,260'],
            'respiratory_rate' => ['nullable', 'integer', 'between:4,80'],
            'temperature_c' => ['nullable', 'numeric', 'between:30,45'],
            'spo2_pct' => ['nullable', 'integer', 'between:40,100'],
            'weight_kg' => ['nullable', 'numeric', 'between:0.5,400'],
            'height_cm' => ['nullable', 'numeric', 'between:20,260'],
            'pain_score' => ['nullable', 'integer', 'between:0,10'],
        ]);

        $vitals = VitalSign::query()->create(array_merge($validated, [
            'organization_id' => $encounter->organization_id,
            'encounter_id' => $encounter->id,
            'patient_id' => $encounter->patient_id,
            'recorded_by_user_id' => (int) $request->user()?->getAuthIdentifier(),
            'recorded_at' => now(),
        ]));

        return ApiResponse::success($vitals, 201);
    }

    public function createNote(Request $request, string $encounterPublicId): JsonResponse
    {
        /** @var Encounter|null $encounter */
        $encounter = Encounter::query()->where('public_id', $encounterPublicId)->first();
        if ($encounter === null) {
            return ApiResponse::problem('Not Found', 404, 'ENCOUNTER_NOT_FOUND', 'Encounter not found.');
        }

        $validated = $request->validate([
            'note_type' => ['sometimes', 'in:soap,progress,consultation,discharge'],
            'subjective' => ['nullable', 'string'],
            'objective' => ['nullable', 'string'],
            'assessment' => ['nullable', 'string'],
            'plan' => ['nullable', 'string'],
        ]);

        $note = ClinicalNote::query()->create([
            'organization_id' => $encounter->organization_id,
            'encounter_id' => $encounter->id,
            'patient_id' => $encounter->patient_id,
            'note_type' => $validated['note_type'] ?? 'soap',
            'subjective' => $validated['subjective'] ?? null,
            'objective' => $validated['objective'] ?? null,
            'assessment' => $validated['assessment'] ?? null,
            'plan' => $validated['plan'] ?? null,
            'status' => 'draft',
            'author_user_id' => (int) $request->user()?->getAuthIdentifier(),
        ]);

        return ApiResponse::success($note, 201);
    }

    public function signNote(Request $request, string $notePublicId, EmrClinicalWorkflowAction $action): JsonResponse
    {
        /** @var ClinicalNote|null $note */
        $note = ClinicalNote::query()->where('public_id', $notePublicId)->first();
        if ($note === null) {
            return ApiResponse::problem('Not Found', 404, 'CLINICAL_NOTE_NOT_FOUND', 'Clinical note not found.');
        }

        return ApiResponse::success($action->signNote($note, (int) $request->user()?->getAuthIdentifier()));
    }

    public function amendNote(Request $request, string $notePublicId, EmrClinicalWorkflowAction $action): JsonResponse
    {
        /** @var ClinicalNote|null $note */
        $note = ClinicalNote::query()->where('public_id', $notePublicId)->first();
        if ($note === null) {
            return ApiResponse::problem('Not Found', 404, 'CLINICAL_NOTE_NOT_FOUND', 'Clinical note not found.');
        }

        $validated = $request->validate([
            'amendment_reason' => ['required', 'string', 'min:5', 'max:500'],
            'addendum_text' => ['required', 'string', 'min:3'],
        ]);

        return ApiResponse::success(
            $action->amendSignedNote($note, $validated['amendment_reason'], $validated['addendum_text'], (int) $request->user()?->getAuthIdentifier()),
            201
        );
    }

    public function addDiagnosis(Request $request, string $encounterPublicId): JsonResponse
    {
        /** @var Encounter|null $encounter */
        $encounter = Encounter::query()->where('public_id', $encounterPublicId)->first();
        if ($encounter === null) {
            return ApiResponse::problem('Not Found', 404, 'ENCOUNTER_NOT_FOUND', 'Encounter not found.');
        }

        $validated = $request->validate([
            'icd10_code' => ['required', 'string', 'max:16'],
            'description_ar' => ['nullable', 'string', 'max:240'],
            'description_en' => ['required', 'string', 'max:240'],
            'diagnosis_type' => ['sometimes', 'in:primary,secondary,differential,rule_out'],
            'clinical_status' => ['sometimes', 'in:working,confirmed,resolved'],
        ]);

        $diagnosis = Diagnosis::query()->create([
            'organization_id' => $encounter->organization_id,
            'encounter_id' => $encounter->id,
            'patient_id' => $encounter->patient_id,
            'icd10_code' => strtoupper(trim($validated['icd10_code'])),
            'description_ar' => $validated['description_ar'] ?? null,
            'description_en' => trim($validated['description_en']),
            'diagnosis_type' => $validated['diagnosis_type'] ?? 'primary',
            'clinical_status' => $validated['clinical_status'] ?? 'confirmed',
            'recorded_by_user_id' => (int) $request->user()?->getAuthIdentifier(),
        ]);

        return ApiResponse::success($diagnosis, 201);
    }

    public function closeEncounter(Request $request, string $encounterPublicId, EmrClinicalWorkflowAction $action): JsonResponse
    {
        /** @var Encounter|null $encounter */
        $encounter = Encounter::query()->where('public_id', $encounterPublicId)->first();
        if ($encounter === null) {
            return ApiResponse::problem('Not Found', 404, 'ENCOUNTER_NOT_FOUND', 'Encounter not found.');
        }

        return ApiResponse::success($action->closeEncounter($encounter, (int) $request->user()?->getAuthIdentifier()));
    }
}
