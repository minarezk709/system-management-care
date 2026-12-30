<?php

declare(strict_types=1);

namespace App\Modules\Ipd\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Ipd\Infrastructure\Models\Admission;
use App\Modules\Ipd\Infrastructure\Models\Bed;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Numbering\AtomicSequenceGenerator;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Enforces Bed State Machine and Zero Double-Allocation using SELECT FOR UPDATE
 * backed by PostgreSQL partial unique index uq_bed_single_active_allocation.
 */
final class IpdBedWorkflowAction
{
    /** @var array<string, list<string>> */
    private const ALLOWED_BED_TRANSITIONS = [
        'available' => ['reserved', 'occupied', 'maintenance'],
        'reserved' => ['occupied', 'available'],
        'occupied' => ['dirty'],
        'dirty' => ['cleaning', 'maintenance'],
        'cleaning' => ['available', 'dirty'],
        'maintenance' => ['dirty'],
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AtomicSequenceGenerator $sequenceGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{encounter_public_id: string, bed_public_id: string, admission_source?: string, admission_reason?: string|null}  $data
     */
    public function admitPatient(array $data, int $actorUserId): Admission
    {
        $orgId = $this->tenantContext->organizationId();
        if ($orgId === null) {
            throw new DomainException('Organization context required.', 'TENANT_CONTEXT_MISSING', 422);
        }

        $encounter = DB::table('encounters')
            ->where('organization_id', $orgId)
            ->where('public_id', $data['encounter_public_id'])
            ->first(['id', 'hospital_id', 'branch_id', 'patient_id', 'attending_doctor_id']);

        if ($encounter === null) {
            throw new DomainException('Encounter not found in current organization.', 'ENCOUNTER_NOT_FOUND', 404);
        }

        return DB::transaction(function () use ($data, $orgId, $encounter, $actorUserId): Admission {
            /** @var Bed|null $bed */
            $bed = Bed::query()->where('public_id', $data['bed_public_id'])->lockForUpdate()->first();
            if ($bed === null) {
                throw new DomainException('Bed not found in current organization.', 'BED_NOT_FOUND', 404);
            }

            if (! in_array($bed->status, ['available', 'reserved'], true)) {
                throw new DomainException(
                    "Bed [{$bed->bed_code}] is currently [{$bed->status}] and cannot be allocated.",
                    'BED_NOT_AVAILABLE',
                    409
                );
            }

            $admNumber = $this->sequenceGenerator->nextCode($orgId, 'admission', 'ADM');

            /** @var Admission $admission */
            $admission = Admission::query()->create([
                'organization_id' => $orgId,
                'hospital_id' => (int) $encounter->hospital_id,
                'branch_id' => (int) $encounter->branch_id,
                'encounter_id' => (int) $encounter->id,
                'patient_id' => (int) $encounter->patient_id,
                'attending_doctor_id' => (int) $encounter->attending_doctor_id,
                'current_bed_id' => $bed->id,
                'admission_number' => $admNumber,
                'admission_source' => $data['admission_source'] ?? 'opd',
                'status' => 'admitted',
                'admission_reason' => $data['admission_reason'] ?? null,
                'admitted_at' => now(),
            ]);

            DB::table('bed_movements')->insert([
                'public_id' => Str::uuid7()->toString(),
                'organization_id' => $orgId,
                'admission_id' => $admission->id,
                'bed_id' => $bed->id,
                'movement_type' => 'occupied',
                'started_at' => now(),
                'moved_by_user_id' => $actorUserId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $bed->forceFill(['status' => 'occupied', 'version' => $bed->version + 1])->save();

            OutboxEvent::record($orgId, 'ipd.patient.admitted', 'Admission', $admission->public_id, [
                'admission_number' => $admission->admission_number,
                'bed_code' => $bed->bed_code,
            ]);

            $this->auditLogger->record('ipd', 'admission.create', 'Admission', $admission->public_id, afterState: [
                'admission_number' => $admission->admission_number,
                'bed_code' => $bed->bed_code,
            ], organizationId: $orgId);

            return $admission->load('currentBed.ward');
        });
    }

    public function transferBed(Admission $admission, string $targetBedPublicId, int $actorUserId, ?string $notes = null): Admission
    {
        if ($admission->status !== 'admitted') {
            throw new DomainException('Only active admitted patients can be transferred between beds.', 'ADMISSION_NOT_ACTIVE', 422);
        }

        return DB::transaction(function () use ($admission, $targetBedPublicId, $actorUserId, $notes): Admission {
            /** @var Bed|null $newBed */
            $newBed = Bed::query()->where('public_id', $targetBedPublicId)->lockForUpdate()->first();
            if ($newBed === null) {
                throw new DomainException('Target bed not found.', 'BED_NOT_FOUND', 404);
            }
            if ($newBed->status !== 'available') {
                throw new DomainException("Target bed [{$newBed->bed_code}] is [{$newBed->status}], not available.", 'BED_NOT_AVAILABLE', 409);
            }

            $oldBedId = $admission->current_bed_id;
            if ($oldBedId !== null) {
                /** @var Bed|null $oldBed */
                $oldBed = Bed::query()->where('id', $oldBedId)->lockForUpdate()->first();
                DB::table('bed_movements')
                    ->where('admission_id', $admission->id)
                    ->where('bed_id', $oldBedId)
                    ->whereNull('ended_at')
                    ->update(['ended_at' => now(), 'updated_at' => now()]);

                if ($oldBed !== null) {
                    $oldBed->forceFill(['status' => 'dirty', 'version' => $oldBed->version + 1])->save();
                }
            }

            DB::table('bed_movements')->insert([
                'public_id' => Str::uuid7()->toString(),
                'organization_id' => $admission->organization_id,
                'admission_id' => $admission->id,
                'bed_id' => $newBed->id,
                'movement_type' => 'occupied',
                'started_at' => now(),
                'moved_by_user_id' => $actorUserId,
                'notes' => $notes,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $newBed->forceFill(['status' => 'occupied', 'version' => $newBed->version + 1])->save();
            $admission->forceFill(['current_bed_id' => $newBed->id])->save();

            OutboxEvent::record($admission->organization_id, 'ipd.bed.transferred', 'Admission', $admission->public_id, [
                'new_bed_code' => $newBed->bed_code,
            ]);

            $this->auditLogger->record('ipd', 'bed.transfer', 'Admission', $admission->public_id, afterState: [
                'new_bed_code' => $newBed->bed_code,
            ], organizationId: $admission->organization_id);

            return $admission->fresh(['currentBed.ward']) ?? $admission;
        });
    }

    /**
     * @return array{admission: Admission, length_of_stay_hours: float}
     */
    public function dischargePatient(Admission $admission, string $summary, string $disposition, int $actorUserId): array
    {
        if ($admission->status === 'discharged') {
            throw new DomainException('Admission is already discharged.', 'ADMISSION_ALREADY_DISCHARGED', 409);
        }

        return DB::transaction(function () use ($admission, $summary, $disposition, $actorUserId): array {
            $now = now();
            if ($admission->current_bed_id !== null) {
                /** @var Bed|null $bed */
                $bed = Bed::query()->where('id', $admission->current_bed_id)->lockForUpdate()->first();
                DB::table('bed_movements')
                    ->where('admission_id', $admission->id)
                    ->where('bed_id', $admission->current_bed_id)
                    ->whereNull('ended_at')
                    ->update(['ended_at' => $now, 'updated_at' => $now]);

                if ($bed !== null) {
                    $bed->forceFill(['status' => 'dirty', 'version' => $bed->version + 1])->save();
                }
            }

            $admission->forceFill([
                'status' => 'discharged',
                'current_bed_id' => null,
                'discharge_summary' => trim($summary),
                'discharge_disposition' => $disposition,
                'discharged_at' => $now,
                'discharged_by_user_id' => $actorUserId,
            ])->save();

            $losHours = round($admission->admitted_at->diffInMinutes($now) / 60, 2);

            OutboxEvent::record($admission->organization_id, 'ipd.patient.discharged', 'Admission', $admission->public_id, [
                'admission_number' => $admission->admission_number,
                'length_of_stay_hours' => $losHours,
                'disposition' => $disposition,
            ]);

            $this->auditLogger->record('ipd', 'admission.discharge', 'Admission', $admission->public_id, afterState: [
                'status' => 'discharged',
                'length_of_stay_hours' => $losHours,
            ], organizationId: $admission->organization_id);

            return ['admission' => $admission, 'length_of_stay_hours' => $losHours];
        });
    }

    public function transitionBedStatus(Bed $bed, string $targetStatus): Bed
    {
        $allowed = self::ALLOWED_BED_TRANSITIONS[$bed->status] ?? [];
        if (! in_array($targetStatus, $allowed, true)) {
            throw new DomainException(
                "Invalid bed state transition [{$bed->status}] -> [{$targetStatus}].",
                'BED_INVALID_TRANSITION',
                422
            );
        }

        $bed->forceFill(['status' => $targetStatus, 'version' => $bed->version + 1])->save();

        return $bed;
    }
}
