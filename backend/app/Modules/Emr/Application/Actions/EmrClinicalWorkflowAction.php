<?php

declare(strict_types=1);

namespace App\Modules\Emr\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Emr\Infrastructure\Models\ClinicalAmendment;
use App\Modules\Emr\Infrastructure\Models\ClinicalNote;
use App\Modules\Emr\Infrastructure\Models\Encounter;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Numbering\AtomicSequenceGenerator;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class EmrClinicalWorkflowAction
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AtomicSequenceGenerator $sequenceGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{patient_public_id: string, department_public_id: string, clinic_public_id?: string|null, appointment_public_id?: string|null, encounter_type?: string, chief_complaint?: string|null}  $data
     */
    public function openEncounter(array $data, int $doctorUserId): Encounter
    {
        $orgId = $this->tenantContext->organizationId();
        if ($orgId === null) {
            throw new DomainException('Organization context required.', 'TENANT_CONTEXT_MISSING', 422);
        }

        $patient = DB::table('patients')
            ->where('organization_id', $orgId)
            ->where('public_id', $data['patient_public_id'])
            ->where('status', '!=', 'merged')
            ->first(['id', 'public_id']);

        if ($patient === null) {
            throw new DomainException('Active patient not found in current organization.', 'PATIENT_NOT_FOUND', 404);
        }

        $dept = DB::table('departments')
            ->where('organization_id', $orgId)
            ->where('public_id', $data['department_public_id'])
            ->first(['id', 'hospital_id', 'branch_id']);

        if ($dept === null) {
            throw new DomainException('Department not found in current organization.', 'DEPARTMENT_NOT_FOUND', 404);
        }

        $clinicId = null;
        if (! empty($data['clinic_public_id'])) {
            $clinic = DB::table('clinics')->where('organization_id', $orgId)->where('public_id', $data['clinic_public_id'])->first(['id']);
            $clinicId = $clinic !== null ? (int) $clinic->id : null;
        }

        $appointmentId = null;
        if (! empty($data['appointment_public_id'])) {
            $appt = DB::table('appointments')->where('organization_id', $orgId)->where('public_id', $data['appointment_public_id'])->first(['id']);
            $appointmentId = $appt !== null ? (int) $appt->id : null;
        }

        return DB::transaction(function () use ($data, $orgId, $patient, $dept, $clinicId, $appointmentId, $doctorUserId): Encounter {
            $encNumber = $this->sequenceGenerator->nextCode($orgId, 'encounter', 'ENC');

            /** @var Encounter $encounter */
            $encounter = Encounter::query()->create([
                'organization_id' => $orgId,
                'hospital_id' => (int) $dept->hospital_id,
                'branch_id' => (int) $dept->branch_id,
                'department_id' => (int) $dept->id,
                'clinic_id' => $clinicId,
                'appointment_id' => $appointmentId,
                'patient_id' => (int) $patient->id,
                'attending_doctor_id' => $doctorUserId,
                'encounter_number' => $encNumber,
                'encounter_type' => $data['encounter_type'] ?? 'opd',
                'status' => 'in_progress',
                'chief_complaint' => $data['chief_complaint'] ?? null,
                'started_at' => now(),
            ]);

            if ($appointmentId !== null) {
                DB::table('appointments')->where('id', $appointmentId)->update(['status' => 'in_consultation', 'updated_at' => now()]);
                DB::table('queue_tickets')->where('appointment_id', $appointmentId)->update(['status' => 'in_service', 'updated_at' => now()]);
            }

            OutboxEvent::record($orgId, 'emr.encounter.opened', 'Encounter', $encounter->public_id, [
                'encounter_number' => $encounter->encounter_number,
                'patient_public_id' => $patient->public_id,
                'encounter_type' => $encounter->encounter_type,
            ]);

            $this->auditLogger->record('emr', 'encounter.open', 'Encounter', $encounter->public_id, afterState: $encounter->toArray(), organizationId: $orgId);

            return $encounter;
        });
    }

    /**
     * Clinician signs a draft note strictly under their own authenticated identity (No Proxy Signing).
     */
    public function signNote(ClinicalNote $note, int $authenticatedUserId): ClinicalNote
    {
        if ($note->status !== 'draft') {
            throw new DomainException("Clinical note is already [{$note->status}] and cannot be re-signed.", 'CLINICAL_NOTE_ALREADY_SIGNED', 409);
        }

        return DB::transaction(function () use ($note, $authenticatedUserId): ClinicalNote {
            $note->forceFill([
                'status' => 'signed',
                'signed_by_user_id' => $authenticatedUserId,
                'signed_at' => now(),
            ])->save();

            OutboxEvent::record($note->organization_id, 'emr.clinical_note.signed', 'ClinicalNote', $note->public_id, [
                'signed_by_user_id' => $authenticatedUserId,
            ]);

            $this->auditLogger->record('emr', 'note.sign', 'ClinicalNote', $note->public_id, afterState: [
                'status' => 'signed',
                'signed_by_user_id' => $authenticatedUserId,
            ], organizationId: $note->organization_id);

            return $note->fresh(['amendments']) ?? $note;
        });
    }

    /**
     * Appends an immutable ClinicalAmendment without altering the signed original content.
     */
    public function amendSignedNote(ClinicalNote $note, string $reason, string $addendumText, int $authenticatedUserId): ClinicalAmendment
    {
        if (! in_array($note->status, ['signed', 'amended'], true)) {
            throw new DomainException('Only signed clinical notes require an amendment; edit draft notes directly.', 'CLINICAL_NOTE_NOT_SIGNED', 422);
        }

        return DB::transaction(function () use ($note, $reason, $addendumText, $authenticatedUserId): ClinicalAmendment {
            $nextVersion = ((int) ClinicalAmendment::query()->where('clinical_note_id', $note->id)->max('amendment_version')) + 1;

            /** @var ClinicalAmendment $amendment */
            $amendment = ClinicalAmendment::query()->create([
                'organization_id' => $note->organization_id,
                'clinical_note_id' => $note->id,
                'amendment_version' => $nextVersion,
                'amendment_reason' => trim($reason),
                'addendum_text' => trim($addendumText),
                'amended_by_user_id' => $authenticatedUserId,
                'amended_at' => now(),
            ]);

            if ($note->status !== 'amended') {
                $note->forceFill(['status' => 'amended'])->save();
            }

            $this->auditLogger->record('emr', 'note.amend', 'ClinicalNote', $note->public_id, afterState: [
                'amendment_version' => $nextVersion,
                'amendment_reason' => $reason,
            ], organizationId: $note->organization_id);

            return $amendment;
        });
    }

    public function closeEncounter(Encounter $encounter, int $authenticatedUserId): Encounter
    {
        if ($encounter->status === 'closed') {
            throw new DomainException('Encounter is already closed.', 'ENCOUNTER_ALREADY_CLOSED', 409);
        }

        return DB::transaction(function () use ($encounter, $authenticatedUserId): Encounter {
            $encounter->forceFill([
                'status' => 'closed',
                'closed_at' => now(),
                'closed_by_user_id' => $authenticatedUserId,
            ])->save();

            if ($encounter->appointment_id !== null) {
                DB::table('appointments')->where('id', $encounter->appointment_id)->update(['status' => 'completed', 'updated_at' => now()]);
                DB::table('queue_tickets')->where('appointment_id', $encounter->appointment_id)->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Publish domain event for downstream Billing/RCM charge capture (decoupled from Doctor UI!)
            OutboxEvent::record($encounter->organization_id, 'emr.encounter.closed', 'Encounter', $encounter->public_id, [
                'encounter_number' => $encounter->encounter_number,
                'encounter_type' => $encounter->encounter_type,
                'closed_by_user_id' => $authenticatedUserId,
            ]);

            $this->auditLogger->record('emr', 'encounter.close', 'Encounter', $encounter->public_id, afterState: [
                'status' => 'closed',
                'closed_by_user_id' => $authenticatedUserId,
            ], organizationId: $encounter->organization_id);

            return $encounter;
        });
    }
}
