<?php

declare(strict_types=1);

namespace App\Modules\Icu\Presentation\Http\Controllers;

use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class IcuController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function recordMonitoring(Request $request): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();
        $validated = $request->validate([
            'admission_public_id' => ['required', 'uuid'],
            'ventilator_mode' => ['nullable', 'string', 'max:32'],
            'fio2_pct' => ['nullable', 'numeric', 'between:21,100'],
            'peep_cmh2o' => ['nullable', 'numeric', 'between:0,30'],
            'tidal_volume_ml' => ['nullable', 'integer', 'between:100,1200'],
            'gcs_score' => ['nullable', 'integer', 'between:3,15'],
            'sofa_score' => ['nullable', 'integer', 'between:0,24'],
            'infusion_drug' => ['nullable', 'string', 'max:160'],
            'infusion_rate' => ['nullable', 'string', 'max:64'],
        ]);

        $adm = DB::table('admissions')
            ->where('organization_id', $orgId)
            ->where('public_id', $validated['admission_public_id'])
            ->first(['id', 'patient_id']);
        if ($adm === null) {
            throw new DomainException('Admission not found.', 'ADMISSION_NOT_FOUND', 404);
        }

        $criticalAlert = (isset($validated['gcs_score']) && (int) $validated['gcs_score'] <= 8)
            || (isset($validated['fio2_pct']) && (float) $validated['fio2_pct'] >= 80.0)
            || (isset($validated['sofa_score']) && (int) $validated['sofa_score'] >= 10);

        $publicId = Str::uuid7()->toString();
        DB::table('icu_monitoring_records')->insert([
            'public_id' => $publicId,
            'organization_id' => $orgId,
            'admission_id' => (int) $adm->id,
            'patient_id' => (int) $adm->patient_id,
            'ventilator_mode' => $validated['ventilator_mode'] ?? null,
            'fio2_pct' => $validated['fio2_pct'] ?? null,
            'peep_cmh2o' => $validated['peep_cmh2o'] ?? null,
            'tidal_volume_ml' => $validated['tidal_volume_ml'] ?? null,
            'gcs_score' => $validated['gcs_score'] ?? null,
            'sofa_score' => $validated['sofa_score'] ?? null,
            'infusion_drug' => $validated['infusion_drug'] ?? null,
            'infusion_rate' => $validated['infusion_rate'] ?? null,
            'critical_alert' => $criticalAlert,
            'recorded_by_user_id' => (int) $request->user()?->getAuthIdentifier(),
            'recorded_at' => now(),
        ]);

        if ($criticalAlert && $orgId !== null) {
            OutboxEvent::record($orgId, 'icu.critical_alert.raised', 'IcuMonitoring', $publicId, [
                'gcs_score' => $validated['gcs_score'] ?? null,
                'sofa_score' => $validated['sofa_score'] ?? null,
                'fio2_pct' => $validated['fio2_pct'] ?? null,
            ]);
        }

        return ApiResponse::success([
            'public_id' => $publicId,
            'critical_alert' => $criticalAlert,
        ], 201);
    }
}
