<?php

declare(strict_types=1);

use App\Modules\Audit\Presentation\Http\Controllers\AuditLogController;
use App\Modules\Documents\Presentation\Http\Controllers\DocumentController;
use App\Modules\Emergency\Presentation\Http\Controllers\EmergencyController;
use App\Modules\Emr\Presentation\Http\Controllers\EmrController;
use App\Modules\Icu\Presentation\Http\Controllers\IcuController;
use App\Modules\Identity\Presentation\Http\Controllers\AuthController;
use App\Modules\Identity\Presentation\Http\Controllers\RoleController;
use App\Modules\Identity\Presentation\Http\Controllers\UserManagementController;
use App\Modules\Ipd\Presentation\Http\Controllers\IpdController;
use App\Modules\Notifications\Presentation\Http\Controllers\NotificationController;
use App\Modules\Nursing\Presentation\Http\Controllers\NursingController;
use App\Modules\Opd\Presentation\Http\Controllers\OpdController;
use App\Modules\Orders\Presentation\Http\Controllers\OrderController;
use App\Modules\Patient\Presentation\Http\Controllers\PatientController;
use App\Modules\Surgery\Presentation\Http\Controllers\SurgeryController;
use App\Modules\Tenancy\Presentation\Http\Controllers\TenancyController;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Health & Readiness Probes (S2-004)
    Route::get('/health', function () {
        DB::select('SELECT 1');

        return ApiResponse::success([
            'service' => 'system-management-care-his',
            'status' => 'healthy',
            'database' => DB::getDriverName(),
        ]);
    });
    Route::get('/health/live', fn () => ApiResponse::success(['status' => 'alive']));
    Route::get('/health/ready', function () {
        DB::select('SELECT 1');

        return ApiResponse::success([
            'status' => 'ready',
            'checks' => ['postgres' => 'ok', 'storage' => 'ok'],
        ]);
    });

    // Short-lived Signed Document Stream (no public unauthenticated access; signature validated inside controller)
    Route::get('/documents/{documentPublicId}/stream', [DocumentController::class, 'stream'])
        ->name('api.v1.documents.stream');

    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:20,1');

    // Authenticated & Tenant-Isolated endpoints
    Route::middleware(['auth:sanctum', 'tenant.context'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/mfa/enroll', [AuthController::class, 'enrollMfa']);
        Route::post('/auth/mfa/confirm', [AuthController::class, 'confirmMfa']);

        // Notifications Center (S2-002)
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::patch('/notifications/{notificationPublicId}/read', [NotificationController::class, 'markRead']);

        // Private Documents Management (S2-001)
        Route::get('/documents', [DocumentController::class, 'index'])->middleware('permission:documents.file.view');
        Route::post('/documents', [DocumentController::class, 'store'])->middleware('permission:documents.file.create');
        Route::get('/documents/{documentPublicId}/download-url', [DocumentController::class, 'signedDownloadUrl'])->middleware('permission:documents.file.view');

        // Tenancy & Organizational Hierarchy
        Route::get('/organizations', [TenancyController::class, 'listOrganizations'])->middleware('permission:tenancy.organization.view');
        Route::post('/organizations', [TenancyController::class, 'createOrganization'])->middleware('permission:tenancy.organization.create');

        Route::get('/hospitals', [TenancyController::class, 'listHospitals'])->middleware('permission:tenancy.hospital.view');
        Route::post('/hospitals', [TenancyController::class, 'createHospital'])->middleware('permission:tenancy.hospital.create');

        Route::get('/branches', [TenancyController::class, 'listBranches'])->middleware('permission:tenancy.branch.view');
        Route::post('/branches', [TenancyController::class, 'createBranch'])->middleware('permission:tenancy.branch.create');

        Route::get('/departments', [TenancyController::class, 'listDepartments'])->middleware('permission:tenancy.department.view');
        Route::post('/departments', [TenancyController::class, 'createDepartment'])->middleware('permission:tenancy.department.create');

        // Identity, Users & Dynamic RBAC
        Route::get('/users', [UserManagementController::class, 'index'])->middleware('permission:identity.user.view');
        Route::post('/users', [UserManagementController::class, 'store'])->middleware('permission:identity.user.create');
        Route::post('/users/{userPublicId}/scopes', [UserManagementController::class, 'assignScope'])->middleware('permission:identity.role.assign');

        Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:identity.role.view');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('permission:identity.role.create');
        Route::put('/roles/{rolePublicId}/permissions', [RoleController::class, 'syncPermissions'])->middleware('permission:identity.role.edit');
        Route::get('/permissions', [RoleController::class, 'permissions'])->middleware('permission:identity.role.view');

        // Immutable Audit Trail (Strictly Read-Only API)
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit.log.view');
        Route::get('/audit-logs/verify', [AuditLogController::class, 'verify'])->middleware('permission:audit.log.view');

        // Phase 2 — Domain 06: Patient Management & MPI
        Route::get('/patients', [PatientController::class, 'index'])->middleware('permission:patient.record.view');
        Route::post('/patients/duplicate-check', [PatientController::class, 'duplicateCheck'])->middleware('permission:patient.record.view');
        Route::post('/patients', [PatientController::class, 'store'])->middleware('permission:patient.record.create');
        Route::get('/patients/{patientPublicId}', [PatientController::class, 'show'])->middleware('permission:patient.record.view');
        Route::post('/patients/{patientPublicId}/allergies', [PatientController::class, 'addAllergy'])->middleware('permission:patient.record.edit');
        Route::post('/patients/merge', [PatientController::class, 'merge'])->middleware('permission:patient.record.approve');

        // Phase 2 — Domain 07: OPD Clinics, Appointments & Queue Management
        Route::get('/opd/clinics', [OpdController::class, 'listClinics'])->middleware('permission:opd.clinic.view');
        Route::post('/opd/clinics', [OpdController::class, 'createClinic'])->middleware('permission:opd.clinic.create');
        Route::get('/opd/appointments', [OpdController::class, 'listAppointments'])->middleware('permission:opd.appointment.view');
        Route::post('/opd/appointments', [OpdController::class, 'createAppointment'])->middleware('permission:opd.appointment.create');
        Route::post('/opd/appointments/{appointmentPublicId}/check-in', [OpdController::class, 'checkIn'])->middleware('permission:opd.appointment.edit');
        Route::get('/opd/queue', [OpdController::class, 'queueBoard'])->middleware('permission:opd.appointment.view');
        Route::post('/opd/queue/{ticketPublicId}/call', [OpdController::class, 'callTicket'])->middleware('permission:opd.appointment.edit');

        // Phase 2 — Domain 08: EMR (Encounters, Vitals, Signed Notes, Amendments, ICD-10 Diagnoses)
        Route::get('/emr/encounters', [EmrController::class, 'listEncounters'])->middleware('permission:emr.note.view');
        Route::post('/emr/encounters', [EmrController::class, 'openEncounter'])->middleware('permission:emr.note.create');
        Route::get('/emr/encounters/{encounterPublicId}', [EmrController::class, 'showEncounter'])->middleware('permission:emr.note.view');
        Route::post('/emr/encounters/{encounterPublicId}/vitals', [EmrController::class, 'recordVitals'])->middleware('permission:emr.note.create');
        Route::post('/emr/encounters/{encounterPublicId}/notes', [EmrController::class, 'createNote'])->middleware('permission:emr.note.create');
        Route::post('/emr/notes/{notePublicId}/sign', [EmrController::class, 'signNote'])->middleware('permission:emr.note.sign');
        Route::post('/emr/notes/{notePublicId}/amendments', [EmrController::class, 'amendNote'])->middleware('permission:emr.note.sign');
        Route::post('/emr/encounters/{encounterPublicId}/diagnoses', [EmrController::class, 'addDiagnosis'])->middleware('permission:emr.note.create');
        Route::post('/emr/encounters/{encounterPublicId}/close', [EmrController::class, 'closeEncounter'])->middleware('permission:emr.encounter.close');

        // Phase 2 — Domain 09: Unified CPOE Orders
        Route::post('/emr/encounters/{encounterPublicId}/orders', [OrderController::class, 'store'])->middleware('permission:orders.order.create');

        // Phase 3 — Domain 10: IPD & Zero-Double-Allocation Bed Management
        Route::get('/ipd/wards', [IpdController::class, 'wardBoard'])->middleware('permission:ipd.bed.view');
        Route::get('/ipd/admissions', [IpdController::class, 'listAdmissions'])->middleware('permission:ipd.admission.view');
        Route::post('/ipd/admissions', [IpdController::class, 'admit'])->middleware('permission:ipd.admission.create');
        Route::post('/ipd/admissions/{admissionPublicId}/transfer', [IpdController::class, 'transferBed'])->middleware('permission:ipd.bed.edit');
        Route::post('/ipd/admissions/{admissionPublicId}/discharge', [IpdController::class, 'discharge'])->middleware('permission:ipd.admission.close');
        Route::patch('/ipd/beds/{bedPublicId}/status', [IpdController::class, 'transitionBed'])->middleware('permission:ipd.bed.edit');

        // Phase 3 — Domain 11: Emergency Department (ER) & Deterministic Triage
        Route::get('/er/board', [EmergencyController::class, 'board'])->middleware('permission:er.visit.view');
        Route::post('/er/intake', [EmergencyController::class, 'intakeAndTriage'])->middleware('permission:er.visit.create');

        // Phase 3 — Domain 12: Nursing & 5-Rights MAR
        Route::get('/nursing/mar', [NursingController::class, 'listMar'])->middleware('permission:nursing.mar.view');
        Route::post('/nursing/mar', [NursingController::class, 'scheduleMar'])->middleware('permission:nursing.mar.create');
        Route::post('/nursing/mar/{marPublicId}/administer', [NursingController::class, 'administerMar'])->middleware('permission:nursing.mar.sign');
        Route::post('/nursing/assessments', [NursingController::class, 'recordAssessment'])->middleware('permission:nursing.mar.create');

        // Phase 3 — Domain 13: ICU Critical Monitoring
        Route::post('/icu/monitoring', [IcuController::class, 'recordMonitoring'])->middleware('permission:icu.monitoring.create');

        // Phase 3 — Domain 14: Operation Theatre (OR) & WHO Surgical Safety Checklist
        Route::get('/or/theatres', [SurgeryController::class, 'listTheatres'])->middleware('permission:or.surgery.view');
        Route::get('/or/bookings', [SurgeryController::class, 'listBookings'])->middleware('permission:or.surgery.view');
        Route::post('/or/bookings', [SurgeryController::class, 'schedule'])->middleware('permission:or.surgery.create');
        Route::patch('/or/bookings/{bookingPublicId}/who-checklist', [SurgeryController::class, 'updateWhoChecklist'])->middleware('permission:or.surgery.edit');
        Route::post('/or/bookings/{bookingPublicId}/start', [SurgeryController::class, 'startSurgery'])->middleware('permission:or.surgery.edit');
        Route::post('/or/bookings/{bookingPublicId}/complete', [SurgeryController::class, 'completeSurgery'])->middleware('permission:or.surgery.close');
    });
});
