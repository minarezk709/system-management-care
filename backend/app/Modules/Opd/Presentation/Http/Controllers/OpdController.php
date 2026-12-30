<?php

declare(strict_types=1);

namespace App\Modules\Opd\Presentation\Http\Controllers;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Opd\Application\Actions\BookAndCheckInAction;
use App\Modules\Opd\Infrastructure\Models\Appointment;
use App\Modules\Opd\Infrastructure\Models\Clinic;
use App\Modules\Opd\Infrastructure\Models\QueueTicket;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OpdController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function listClinics(): JsonResponse
    {
        return ApiResponse::success(Clinic::query()->orderBy('id')->get());
    }

    public function createClinic(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'department_public_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:32'],
            'name_ar' => ['required', 'string', 'max:180'],
            'name_en' => ['required', 'string', 'max:180'],
            'specialty' => ['required', 'string', 'max:100'],
        ]);

        $orgId = $this->tenantContext->organizationId();
        $dept = DB::table('departments')
            ->where('organization_id', $orgId)
            ->where('public_id', $validated['department_public_id'])
            ->first(['id', 'hospital_id', 'branch_id', 'organization_id']);

        if ($dept === null) {
            throw new DomainException('Department not found in current organization.', 'DEPARTMENT_NOT_FOUND', 404);
        }

        $clinic = Clinic::query()->create([
            'organization_id' => (int) $dept->organization_id,
            'hospital_id' => (int) $dept->hospital_id,
            'branch_id' => (int) $dept->branch_id,
            'department_id' => (int) $dept->id,
            'code' => strtoupper(trim($validated['code'])),
            'name_ar' => trim($validated['name_ar']),
            'name_en' => trim($validated['name_en']),
            'specialty' => trim($validated['specialty']),
            'status' => 'active',
        ]);

        $this->auditLogger->record('opd', 'clinic.create', 'Clinic', $clinic->public_id, afterState: $clinic->toArray(), organizationId: $clinic->organization_id);

        return ApiResponse::success($clinic, 201);
    }

    public function listAppointments(): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();
        $rows = DB::table('appointments as a')
            ->join('patients as p', 'p.id', '=', 'a.patient_id')
            ->join('clinics as c', 'c.id', '=', 'a.clinic_id')
            ->where('a.organization_id', $orgId)
            ->orderByDesc('a.scheduled_at')
            ->limit(100)
            ->get([
                'a.public_id',
                'a.booking_type',
                'a.scheduled_at',
                'a.status',
                'a.chief_complaint',
                'p.public_id as patient_public_id',
                'p.mrn as patient_mrn',
                'p.full_name_ar as patient_name_ar',
                'p.full_name_en as patient_name_en',
                'c.public_id as clinic_public_id',
                'c.name_ar as clinic_name_ar',
                'c.name_en as clinic_name_en',
            ]);

        return ApiResponse::success($rows);
    }

    public function createAppointment(Request $request, BookAndCheckInAction $action): JsonResponse
    {
        $validated = $request->validate([
            'clinic_public_id' => ['required', 'uuid'],
            'patient_public_id' => ['required', 'uuid'],
            'doctor_public_id' => ['nullable', 'uuid'],
            'booking_type' => ['sometimes', 'in:scheduled,walk_in,follow_up'],
            'scheduled_at' => ['nullable', 'date'],
            'chief_complaint' => ['nullable', 'string', 'max:500'],
            'auto_check_in' => ['sometimes', 'boolean'],
            'priority' => ['sometimes', 'integer', 'between:1,3'],
        ]);

        return ApiResponse::success($action->execute($validated, (int) $request->user()?->getAuthIdentifier()), 201);
    }

    public function checkIn(Request $request, string $appointmentPublicId, BookAndCheckInAction $action): JsonResponse
    {
        /** @var Appointment|null $appointment */
        $appointment = Appointment::query()->where('public_id', $appointmentPublicId)->first();
        if ($appointment === null) {
            return ApiResponse::problem('Not Found', 404, 'APPOINTMENT_NOT_FOUND', 'Appointment not found.');
        }

        $priority = (int) $request->integer('priority', 3);

        return ApiResponse::success($action->checkInExisting($appointment, max(1, min(3, $priority))), 201);
    }

    public function queueBoard(): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();
        $tickets = DB::table('queue_tickets as q')
            ->join('patients as p', 'p.id', '=', 'q.patient_id')
            ->join('clinics as c', 'c.id', '=', 'q.clinic_id')
            ->where('q.organization_id', $orgId)
            ->whereIn('q.status', ['waiting', 'called', 'in_service'])
            ->orderBy('q.priority')
            ->orderBy('q.checked_in_at')
            ->get([
                'q.public_id',
                'q.ticket_number',
                'q.priority',
                'q.status',
                'q.checked_in_at',
                'q.called_at',
                'p.public_id as patient_public_id',
                'p.mrn as patient_mrn',
                'p.full_name_ar as patient_name_ar',
                'p.full_name_en as patient_name_en',
                'c.public_id as clinic_public_id',
                'c.name_ar as clinic_name_ar',
                'c.name_en as clinic_name_en',
            ]);

        return ApiResponse::success($tickets);
    }

    public function callTicket(string $ticketPublicId): JsonResponse
    {
        /** @var QueueTicket|null $ticket */
        $ticket = QueueTicket::query()->where('public_id', $ticketPublicId)->first();
        if ($ticket === null) {
            return ApiResponse::problem('Not Found', 404, 'TICKET_NOT_FOUND', 'Queue ticket not found.');
        }

        $ticket->forceFill([
            'status' => 'called',
            'called_at' => now(),
        ])->save();

        return ApiResponse::success($ticket);
    }
}
