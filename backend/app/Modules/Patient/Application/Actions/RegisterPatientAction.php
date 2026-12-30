<?php

declare(strict_types=1);

namespace App\Modules\Patient\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Patient\Infrastructure\Models\Patient;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Numbering\AtomicSequenceGenerator;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RegisterPatientAction
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AtomicSequenceGenerator $sequenceGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Checks exact National ID (Hard Block) and trigram/phone/DOB similarity (Soft Warning).
     *
     * @param  array{national_id?: string|null, full_name_ar?: string|null, phone_primary?: string|null, date_of_birth?: string|null}  $criteria
     * @return array{exact_national_id_match: bool, candidates: list<array<string, mixed>>}
     */
    public function detectDuplicates(array $criteria): array
    {
        $orgId = $this->tenantContext->organizationId();
        if ($orgId === null) {
            throw new DomainException('Organization context required.', 'TENANT_CONTEXT_MISSING', 422);
        }

        $candidates = [];
        $exactNationalId = false;

        if (! empty($criteria['national_id'])) {
            $match = Patient::query()
                ->where('status', '!=', 'merged')
                ->where('national_id', trim($criteria['national_id']))
                ->first();
            if ($match !== null) {
                $exactNationalId = true;
                $candidates[$match->id] = [
                    'public_id' => $match->public_id,
                    'mrn' => $match->mrn,
                    'full_name_ar' => $match->full_name_ar,
                    'phone_primary' => $match->phone_primary,
                    'date_of_birth' => $match->date_of_birth?->format('Y-m-d'),
                    'match_reason' => 'EXACT_NATIONAL_ID',
                    'score' => 1.0,
                ];
            }
        }

        if (! empty($criteria['phone_primary'])) {
            $phoneMatches = Patient::query()
                ->where('status', '!=', 'merged')
                ->where('phone_primary', trim($criteria['phone_primary']))
                ->limit(5)
                ->get();
            foreach ($phoneMatches as $pm) {
                if (! isset($candidates[$pm->id])) {
                    $candidates[$pm->id] = [
                        'public_id' => $pm->public_id,
                        'mrn' => $pm->mrn,
                        'full_name_ar' => $pm->full_name_ar,
                        'phone_primary' => $pm->phone_primary,
                        'date_of_birth' => $pm->date_of_birth?->format('Y-m-d'),
                        'match_reason' => 'PHONE_MATCH',
                        'score' => 0.85,
                    ];
                }
            }
        }

        if (! empty($criteria['full_name_ar']) && DB::getDriverName() === 'pgsql') {
            $nameMatches = DB::select(
                "SELECT id, public_id, mrn, full_name_ar, phone_primary, date_of_birth,
                        similarity(full_name_ar, ?) AS sim
                 FROM patients
                 WHERE organization_id = ? AND status <> 'merged'
                   AND similarity(full_name_ar, ?) >= 0.45
                 ORDER BY sim DESC
                 LIMIT 5",
                [trim($criteria['full_name_ar']), $orgId, trim($criteria['full_name_ar'])]
            );

            foreach ($nameMatches as $row) {
                $id = (int) $row->id;
                if (! isset($candidates[$id])) {
                    $candidates[$id] = [
                        'public_id' => $row->public_id,
                        'mrn' => $row->mrn,
                        'full_name_ar' => $row->full_name_ar,
                        'phone_primary' => $row->phone_primary,
                        'date_of_birth' => $row->date_of_birth,
                        'match_reason' => 'NAME_TRIGRAM_SIMILARITY',
                        'score' => round((float) $row->sim, 2),
                    ];
                }
            }
        }

        return [
            'exact_national_id_match' => $exactNationalId,
            'candidates' => array_values($candidates),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Patient
    {
        $orgId = $this->tenantContext->organizationId();
        if ($orgId === null) {
            throw new DomainException('Organization context is required to register a patient.', 'TENANT_CONTEXT_MISSING', 422);
        }

        if (! empty($data['national_id'])) {
            $exists = Patient::query()
                ->where('status', '!=', 'merged')
                ->where('national_id', trim((string) $data['national_id']))
                ->exists();
            if ($exists) {
                throw new DomainException(
                    'A patient with this National ID already exists in this organization.',
                    'PATIENT_DUPLICATE_NATIONAL_ID',
                    409
                );
            }
        }

        $orgRow = DB::table('organizations')->where('id', $orgId)->first(['mrn_prefix']);
        $prefix = $orgRow !== null ? (string) $orgRow->mrn_prefix : 'MRN';

        return DB::transaction(function () use ($data, $orgId, $prefix): Patient {
            $mrn = $this->sequenceGenerator->nextCode($orgId, 'mrn', $prefix);

            /** @var Patient $patient */
            $patient = Patient::query()->create([
                'organization_id' => $orgId,
                'mrn' => $mrn,
                'national_id' => isset($data['national_id']) && $data['national_id'] !== '' ? trim((string) $data['national_id']) : null,
                'passport_number' => $data['passport_number'] ?? null,
                'full_name_ar' => trim((string) $data['full_name_ar']),
                'full_name_en' => isset($data['full_name_en']) ? trim((string) $data['full_name_en']) : null,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'gender' => $data['gender'] ?? 'unknown',
                'phone_primary' => $data['phone_primary'] ?? null,
                'email' => $data['email'] ?? null,
                'address_ar' => $data['address_ar'] ?? null,
                'address_en' => $data['address_en'] ?? null,
                'blood_group' => $data['blood_group'] ?? 'unknown',
                'is_anonymous' => (bool) ($data['is_anonymous'] ?? false),
                'qr_token' => 'QR-'.strtoupper(Str::random(24)),
                'status' => 'active',
            ]);

            if (! empty($data['emergency_contact_name']) && ! empty($data['emergency_contact_phone'])) {
                $patient->contacts()->create([
                    'organization_id' => $orgId,
                    'name' => trim((string) $data['emergency_contact_name']),
                    'relationship' => (string) ($data['emergency_contact_relationship'] ?? 'emergency'),
                    'phone' => trim((string) $data['emergency_contact_phone']),
                    'is_next_of_kin' => true,
                ]);
            }

            OutboxEvent::record($orgId, 'patient.registered', 'Patient', $patient->public_id, [
                'mrn' => $patient->mrn,
                'is_anonymous' => $patient->is_anonymous,
            ]);

            $this->auditLogger->record(
                domain: 'patient',
                action: 'patient.register',
                resourceType: 'Patient',
                resourceId: $patient->public_id,
                afterState: ['mrn' => $patient->mrn, 'full_name_ar' => $patient->full_name_ar],
                organizationId: $orgId,
            );

            return $patient->load(['contacts', 'allergies']);
        });
    }
}
