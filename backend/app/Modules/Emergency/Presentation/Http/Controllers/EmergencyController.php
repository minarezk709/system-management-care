<?php

declare(strict_types=1);

namespace App\Modules\Emergency\Presentation\Http\Controllers;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Emergency\Domain\Services\ClinicalTriageEngine;
use App\Modules\Emergency\Infrastructure\Models\ErVisit;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Numbering\AtomicSequenceGenerator;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EmergencyController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly ClinicalTriageEngine $triageEngine,
        private readonly AtomicSequenceGenerator $sequenceGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function board(): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();
        $visits = DB::table('er_visits as ev')
            ->join('patients as p', 'p.id', '=', 'ev.patient_id')
            ->join('encounters as e', 'e.id', '=', 'ev.encounter_id')
            ->where('ev.organization_id', $orgId)
            ->orderBy('ev.esi_level')
            ->orderByDesc('ev.arrived_at')
            ->limit(100)
            ->get([
                'ev.public_id',
                'ev.arrival_mode',
                'ev.is_trauma',
                'ev.esi_level',
                'ev.news2_score',
                'ev.news2_risk_band',
                'ev.qsofa_score',
                'ev.sepsis_alert',
                'ev.stroke_alert',
                'ev.acs_alert',
                'ev.disposition',
                'ev.arrived_at',
                'e.public_id as encounter_public_id',
                'e.encounter_number',
                'p.public_id as patient_public_id',
                'p.mrn as patient_mrn',
                'p.full_name_ar as patient_name_ar',
                'p.is_anonymous',
            ]);

        return ApiResponse::success($visits);
    }

    public function intakeAndTriage(Request $request): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();
        if ($orgId === null) {
            throw new DomainException('Organization context required.', 'TENANT_CONTEXT_MISSING', 422);
        }

        $validated = $request->validate([
            'department_public_id' => ['required', 'uuid'],
            'patient_public_id' => ['nullable', 'uuid'],
            'anonymous_label' => ['nullable', 'string', 'max:180'],
            'arrival_mode' => ['sometimes', 'in:walk_in,ambulance,police,transfer'],
            'is_trauma' => ['sometimes', 'boolean'],
            'chief_complaint' => ['nullable', 'string', 'max:500'],
            'respiratory_rate' => ['required', 'integer', 'between:4,70'],
            'spo2_pct' => ['required', 'integer', 'between:40,100'],
            'on_supplemental_o2' => ['sometimes', 'boolean'],
            'spo2_scale' => ['sometimes', 'in:1,2'],
            'systolic_bp' => ['required', 'integer', 'between:40,300'],
            'heart_rate' => ['required', 'integer', 'between:20,260'],
            'temperature_c' => ['required', 'numeric', 'between:30,44'],
            'consciousness' => ['sometimes', 'in:A,C,V,P,U'],
            'requires_lifesaving_intervention' => ['sometimes', 'boolean'],
            'expected_resources' => ['sometimes', 'integer', 'between:0,10'],
            'be_fast_positive' => ['sometimes', 'boolean'],
            'acs_chest_pain' => ['sometimes', 'boolean'],
            'severe_pain_or_distress' => ['sometimes', 'boolean'],
        ]);

        $dept = DB::table('departments')
            ->where('organization_id', $orgId)
            ->where('public_id', $validated['department_public_id'])
            ->first(['id', 'hospital_id', 'branch_id']);

        if ($dept === null) {
            throw new DomainException('ER department not found in organization.', 'DEPARTMENT_NOT_FOUND', 404);
        }

        $triage = $this->triageEngine->evaluate([
            'respiratory_rate' => (int) $validated['respiratory_rate'],
            'spo2_pct' => (int) $validated['spo2_pct'],
            'on_supplemental_o2' => (bool) ($validated['on_supplemental_o2'] ?? false),
            'spo2_scale' => (int) ($validated['spo2_scale'] ?? 1),
            'systolic_bp' => (int) $validated['systolic_bp'],
            'heart_rate' => (int) $validated['heart_rate'],
            'temperature_c' => (float) $validated['temperature_c'],
            'consciousness' => (string) ($validated['consciousness'] ?? 'A'),
            'requires_lifesaving_intervention' => (bool) ($validated['requires_lifesaving_intervention'] ?? false),
            'expected_resources' => (int) ($validated['expected_resources'] ?? 1),
            'be_fast_positive' => (bool) ($validated['be_fast_positive'] ?? false),
            'acs_chest_pain' => (bool) ($validated['acs_chest_pain'] ?? false),
            'severe_pain_or_distress' => (bool) ($validated['severe_pain_or_distress'] ?? false),
        ]);

        $actorUserId = (int) $request->user()?->getAuthIdentifier();

        $result = DB::transaction(function () use ($validated, $orgId, $dept, $triage, $actorUserId): array {
            if (! empty($validated['patient_public_id'])) {
                $patient = DB::table('patients')
                    ->where('organization_id', $orgId)
                    ->where('public_id', $validated['patient_public_id'])
                    ->first(['id', 'public_id', 'mrn']);
                if ($patient === null) {
                    throw new DomainException('Patient not found.', 'PATIENT_NOT_FOUND', 404);
                }
                $patientId = (int) $patient->id;
                $patientPublicId = (string) $patient->public_id;
                $patientMrn = (string) $patient->mrn;
            } else {
                // Emergency Anonymous Patient Provisioning
                $patientMrn = $this->sequenceGenerator->nextCode($orgId, 'mrn_er_anon', 'ER-ANON');
                $patientPublicId = Str::uuid7()->toString();
                $patientId = (int) DB::table('patients')->insertGetId([
                    'public_id' => $patientPublicId,
                    'organization_id' => $orgId,
                    'mrn' => $patientMrn,
                    'full_name_ar' => $validated['anonymous_label'] ?? "مريض طوارئ مجهول الهوية ({$patientMrn})",
                    'full_name_en' => "Unknown ER Patient ({$patientMrn})",
                    'gender' => 'unknown',
                    'blood_group' => 'unknown',
                    'is_anonymous' => true,
                    'qr_token' => 'QR-'.strtoupper(Str::random(24)),
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $encNumber = $this->sequenceGenerator->nextCode($orgId, 'encounter', 'ER');
            $encPublicId = Str::uuid7()->toString();
            $encounterId = (int) DB::table('encounters')->insertGetId([
                'public_id' => $encPublicId,
                'organization_id' => $orgId,
                'hospital_id' => (int) $dept->hospital_id,
                'branch_id' => (int) $dept->branch_id,
                'department_id' => (int) $dept->id,
                'patient_id' => $patientId,
                'attending_doctor_id' => $actorUserId,
                'encounter_number' => $encNumber,
                'encounter_type' => 'er',
                'status' => 'in_progress',
                'chief_complaint' => $validated['chief_complaint'] ?? null,
                'started_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            /** @var ErVisit $visit */
            $visit = ErVisit::query()->create([
                'organization_id' => $orgId,
                'hospital_id' => (int) $dept->hospital_id,
                'branch_id' => (int) $dept->branch_id,
                'encounter_id' => $encounterId,
                'patient_id' => $patientId,
                'arrival_mode' => $validated['arrival_mode'] ?? 'walk_in',
                'is_trauma' => (bool) ($validated['is_trauma'] ?? false),
                'esi_level' => $triage['esi_level'],
                'news2_score' => $triage['news2_score'],
                'news2_risk_band' => $triage['news2_risk_band'],
                'qsofa_score' => $triage['qsofa_score'],
                'sepsis_alert' => $triage['sepsis_alert'],
                'stroke_alert' => $triage['stroke_alert'],
                'acs_alert' => $triage['acs_alert'],
                'triage_payload' => $triage,
                'disposition' => 'in_er',
                'arrived_at' => now(),
                'triaged_at' => now(),
                'triaged_by_user_id' => $actorUserId,
            ]);

            if ($triage['esi_level'] <= 2 || $triage['sepsis_alert'] || $triage['stroke_alert'] || $triage['acs_alert']) {
                OutboxEvent::record($orgId, 'er.critical_alert.raised', 'ErVisit', $visit->public_id, [
                    'esi_level' => $triage['esi_level'],
                    'news2_score' => $triage['news2_score'],
                    'sepsis_alert' => $triage['sepsis_alert'],
                    'stroke_alert' => $triage['stroke_alert'],
                    'acs_alert' => $triage['acs_alert'],
                ]);
            }

            $this->auditLogger->record('emergency', 'er.triage', 'ErVisit', $visit->public_id, afterState: [
                'patient_mrn' => $patientMrn,
                'esi_level' => $triage['esi_level'],
                'news2_score' => $triage['news2_score'],
            ], organizationId: $orgId);

            return [
                'er_visit' => $visit,
                'encounter_public_id' => $encPublicId,
                'encounter_number' => $encNumber,
                'patient_public_id' => $patientPublicId,
                'patient_mrn' => $patientMrn,
                'triage' => $triage,
            ];
        });

        return ApiResponse::success($result, 201);
    }
}
