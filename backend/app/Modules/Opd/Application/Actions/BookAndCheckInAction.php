<?php

declare(strict_types=1);

namespace App\Modules\Opd\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Opd\Infrastructure\Models\Appointment;
use App\Modules\Opd\Infrastructure\Models\Clinic;
use App\Modules\Opd\Infrastructure\Models\QueueTicket;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class BookAndCheckInAction
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{clinic_public_id: string, patient_public_id: string, doctor_public_id?: string|null, booking_type?: string, scheduled_at?: string|null, chief_complaint?: string|null, auto_check_in?: bool, priority?: int}  $data
     * @return array{appointment: Appointment, queue_ticket: QueueTicket|null}
     */
    public function execute(array $data, int $actorUserId): array
    {
        $orgId = $this->tenantContext->organizationId();
        if ($orgId === null) {
            throw new DomainException('Organization context required.', 'TENANT_CONTEXT_MISSING', 422);
        }

        /** @var Clinic|null $clinic */
        $clinic = Clinic::query()->where('public_id', $data['clinic_public_id'])->first();
        if ($clinic === null) {
            throw new DomainException('Clinic not found in current organization.', 'CLINIC_NOT_FOUND', 404);
        }

        $patientRow = DB::table('patients')
            ->where('organization_id', $orgId)
            ->where('public_id', $data['patient_public_id'])
            ->where('status', '!=', 'merged')
            ->first(['id', 'public_id', 'mrn', 'full_name_ar']);

        if ($patientRow === null) {
            throw new DomainException('Active patient not found in current organization.', 'PATIENT_NOT_FOUND', 404);
        }

        $doctorId = null;
        if (! empty($data['doctor_public_id'])) {
            $doctorRow = DB::table('users')
                ->where('organization_id', $orgId)
                ->where('public_id', $data['doctor_public_id'])
                ->first(['id']);
            $doctorId = $doctorRow !== null ? (int) $doctorRow->id : null;
        }

        return DB::transaction(function () use ($data, $clinic, $patientRow, $doctorId, $actorUserId): array {
            $autoCheckIn = (bool) ($data['auto_check_in'] ?? (($data['booking_type'] ?? 'scheduled') === 'walk_in'));

            /** @var Appointment $appointment */
            $appointment = Appointment::query()->create([
                'organization_id' => $clinic->organization_id,
                'hospital_id' => $clinic->hospital_id,
                'branch_id' => $clinic->branch_id,
                'clinic_id' => $clinic->id,
                'patient_id' => (int) $patientRow->id,
                'doctor_user_id' => $doctorId,
                'booking_type' => $data['booking_type'] ?? 'scheduled',
                'scheduled_at' => $data['scheduled_at'] ?? now(),
                'status' => $autoCheckIn ? 'checked_in' : 'booked',
                'chief_complaint' => $data['chief_complaint'] ?? null,
                'created_by_user_id' => $actorUserId,
            ]);

            $ticket = null;
            if ($autoCheckIn) {
                $ticket = $this->issueTicket($appointment, $clinic, (int) ($data['priority'] ?? 3));
            }

            OutboxEvent::record($clinic->organization_id, 'opd.appointment.created', 'Appointment', $appointment->public_id, [
                'patient_public_id' => $patientRow->public_id,
                'clinic_code' => $clinic->code,
                'status' => $appointment->status,
            ]);

            $this->auditLogger->record('opd', 'appointment.create', 'Appointment', $appointment->public_id, afterState: $appointment->toArray(), organizationId: $clinic->organization_id);

            return ['appointment' => $appointment->load('clinic'), 'queue_ticket' => $ticket];
        });
    }

    public function checkInExisting(Appointment $appointment, int $priority = 3): QueueTicket
    {
        if (! in_array($appointment->status, ['booked'], true)) {
            throw new DomainException("Appointment in status [{$appointment->status}] cannot be checked in.", 'APPOINTMENT_INVALID_STATE', 422);
        }

        /** @var Clinic $clinic */
        $clinic = Clinic::query()->findOrFail($appointment->clinic_id);

        return DB::transaction(function () use ($appointment, $clinic, $priority): QueueTicket {
            $appointment->forceFill(['status' => 'checked_in'])->save();
            $ticket = $this->issueTicket($appointment, $clinic, $priority);

            $this->auditLogger->record('opd', 'appointment.check_in', 'Appointment', $appointment->public_id, afterState: [
                'ticket_number' => $ticket->ticket_number,
            ], organizationId: $appointment->organization_id);

            return $ticket;
        });
    }

    private function issueTicket(Appointment $appointment, Clinic $clinic, int $priority): QueueTicket
    {
        // Lock parent clinic row to serialize daily ticket numbering without aggregate FOR UPDATE
        DB::table('clinics')->where('id', $clinic->id)->lockForUpdate()->first(['id']);

        $todayCount = QueueTicket::query()
            ->where('clinic_id', $clinic->id)
            ->whereDate('checked_in_at', now()->toDateString())
            ->count();

        $ticketNumber = sprintf('%s-%03d', $clinic->code, $todayCount + 1);

        /** @var QueueTicket $ticket */
        $ticket = QueueTicket::query()->create([
            'organization_id' => $clinic->organization_id,
            'branch_id' => $clinic->branch_id,
            'clinic_id' => $clinic->id,
            'appointment_id' => $appointment->id,
            'patient_id' => $appointment->patient_id,
            'ticket_number' => $ticketNumber,
            'priority' => $priority,
            'status' => 'waiting',
            'checked_in_at' => now(),
        ]);

        return $ticket;
    }
}
