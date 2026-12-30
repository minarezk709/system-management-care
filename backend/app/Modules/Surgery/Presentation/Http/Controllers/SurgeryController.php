<?php

declare(strict_types=1);

namespace App\Modules\Surgery\Presentation\Http\Controllers;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Surgery\Infrastructure\Models\SurgeryBooking;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Numbering\AtomicSequenceGenerator;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SurgeryController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AtomicSequenceGenerator $sequenceGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function listBookings(): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();
        $rows = DB::table('surgery_bookings as s')
            ->join('operation_theatres as ot', 'ot.id', '=', 's.operation_theatre_id')
            ->join('patients as p', 'p.id', '=', 's.patient_id')
            ->where('s.organization_id', $orgId)
            ->orderByDesc('s.scheduled_start_at')
            ->limit(100)
            ->get([
                's.public_id',
                's.booking_number',
                's.procedure_name_ar',
                's.procedure_name_en',
                's.scheduled_start_at',
                's.status',
                's.anesthesia_cleared',
                's.surgical_consent_signed',
                's.who_sign_in_done',
                's.who_time_out_done',
                's.who_sign_out_done',
                'ot.code as theatre_code',
                'ot.name_ar as theatre_name_ar',
                'p.mrn as patient_mrn',
                'p.full_name_ar as patient_name_ar',
            ]);

        return ApiResponse::success($rows);
    }

    public function listTheatres(): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();

        return ApiResponse::success(DB::table('operation_theatres')->where('organization_id', $orgId)->orderBy('id')->get());
    }

    public function schedule(Request $request): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();
        if ($orgId === null) {
            throw new DomainException('Organization context required.', 'TENANT_CONTEXT_MISSING', 422);
        }

        $validated = $request->validate([
            'operation_theatre_public_id' => ['required', 'uuid'],
            'encounter_public_id' => ['required', 'uuid'],
            'procedure_name_ar' => ['required', 'string', 'max:220'],
            'procedure_name_en' => ['required', 'string', 'max:220'],
            'scheduled_start_at' => ['required', 'date'],
            'scheduled_end_at' => ['required', 'date', 'after:scheduled_start_at'],
        ]);

        $theatre = DB::table('operation_theatres')
            ->where('organization_id', $orgId)
            ->where('public_id', $validated['operation_theatre_public_id'])
            ->first(['id', 'hospital_id', 'branch_id']);
        if ($theatre === null) {
            throw new DomainException('Operation theatre not found.', 'THEATRE_NOT_FOUND', 404);
        }

        $encounter = DB::table('encounters')
            ->where('organization_id', $orgId)
            ->where('public_id', $validated['encounter_public_id'])
            ->first(['id', 'patient_id']);
        if ($encounter === null) {
            throw new DomainException('Encounter not found.', 'ENCOUNTER_NOT_FOUND', 404);
        }

        $bookingNumber = $this->sequenceGenerator->nextCode($orgId, 'surgery', 'OR');

        /** @var SurgeryBooking $booking */
        $booking = SurgeryBooking::query()->create([
            'organization_id' => $orgId,
            'hospital_id' => (int) $theatre->hospital_id,
            'branch_id' => (int) $theatre->branch_id,
            'operation_theatre_id' => (int) $theatre->id,
            'encounter_id' => (int) $encounter->id,
            'patient_id' => (int) $encounter->patient_id,
            'lead_surgeon_id' => (int) $request->user()?->getAuthIdentifier(),
            'booking_number' => $bookingNumber,
            'procedure_name_ar' => trim($validated['procedure_name_ar']),
            'procedure_name_en' => trim($validated['procedure_name_en']),
            'scheduled_start_at' => $validated['scheduled_start_at'],
            'scheduled_end_at' => $validated['scheduled_end_at'],
            'status' => 'scheduled',
        ]);

        $this->auditLogger->record('surgery', 'or.schedule', 'SurgeryBooking', $booking->public_id, afterState: [
            'booking_number' => $booking->booking_number,
        ], organizationId: $orgId);

        return ApiResponse::success($booking, 201);
    }

    public function updateWhoChecklist(Request $request, string $bookingPublicId): JsonResponse
    {
        /** @var SurgeryBooking|null $booking */
        $booking = SurgeryBooking::query()->where('public_id', $bookingPublicId)->first();
        if ($booking === null) {
            return ApiResponse::problem('Not Found', 404, 'SURGERY_NOT_FOUND', 'Surgery booking not found.');
        }

        $validated = $request->validate([
            'anesthesia_cleared' => ['sometimes', 'boolean'],
            'surgical_consent_signed' => ['sometimes', 'boolean'],
            'who_sign_in_done' => ['sometimes', 'boolean'],
            'who_time_out_done' => ['sometimes', 'boolean'],
            'who_sign_out_done' => ['sometimes', 'boolean'],
            'implants_consumables' => ['sometimes', 'array'],
        ]);

        $booking->fill($validated)->save();

        return ApiResponse::success($booking);
    }

    /**
     * WHO Surgical Safety Gatekeeper: blocks starting surgery unless Anesthesia + Consent + Sign-In are verified.
     */
    public function startSurgery(string $bookingPublicId): JsonResponse
    {
        /** @var SurgeryBooking|null $booking */
        $booking = SurgeryBooking::query()->where('public_id', $bookingPublicId)->first();
        if ($booking === null) {
            return ApiResponse::problem('Not Found', 404, 'SURGERY_NOT_FOUND', 'Surgery booking not found.');
        }

        if (! $booking->anesthesia_cleared || ! $booking->surgical_consent_signed || ! $booking->who_sign_in_done) {
            throw new DomainException(
                'WHO Surgical Safety Gate blocked start: Anesthesia clearance, signed surgical consent, and WHO Sign-In are all mandatory.',
                'OR_WHO_PREOP_GATE_BLOCKED',
                422
            );
        }

        $booking->forceFill(['status' => 'in_progress', 'started_at' => now()])->save();

        return ApiResponse::success($booking);
    }

    public function completeSurgery(Request $request, string $bookingPublicId): JsonResponse
    {
        /** @var SurgeryBooking|null $booking */
        $booking = SurgeryBooking::query()->where('public_id', $bookingPublicId)->first();
        if ($booking === null) {
            return ApiResponse::problem('Not Found', 404, 'SURGERY_NOT_FOUND', 'Surgery booking not found.');
        }

        if (! $booking->who_time_out_done || ! $booking->who_sign_out_done) {
            throw new DomainException(
                'WHO Surgical Safety Gate blocked completion: WHO Time-Out and WHO Sign-Out (sponge/instrument count) are mandatory.',
                'OR_WHO_SIGNOUT_GATE_BLOCKED',
                422
            );
        }

        $validated = $request->validate(['operation_report' => ['required', 'string', 'min:10']]);

        $booking->forceFill([
            'status' => 'completed',
            'operation_report' => trim($validated['operation_report']),
            'completed_at' => now(),
        ])->save();

        OutboxEvent::record($booking->organization_id, 'surgery.completed', 'SurgeryBooking', $booking->public_id, [
            'booking_number' => $booking->booking_number,
            'implants_consumables' => $booking->implants_consumables ?? [],
        ]);

        return ApiResponse::success($booking);
    }
}
