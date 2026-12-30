<?php

declare(strict_types=1);

use App\Modules\Audit\Presentation\Http\Controllers\AuditLogController;
use App\Modules\Identity\Presentation\Http\Controllers\AuthController;
use App\Modules\Identity\Presentation\Http\Controllers\RoleController;
use App\Modules\Identity\Presentation\Http\Controllers\UserManagementController;
use App\Modules\Tenancy\Presentation\Http\Controllers\TenancyController;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Public health & authentication endpoints
    Route::get('/health', function () {
        DB::select('SELECT 1');

        return ApiResponse::success([
            'service' => 'system-management-care-his',
            'status' => 'healthy',
            'database' => DB::getDriverName(),
        ]);
    });

    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:20,1');

    // Authenticated & Tenant-Isolated endpoints
    Route::middleware(['auth:sanctum', 'tenant.context'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/mfa/enroll', [AuthController::class, 'enrollMfa']);
        Route::post('/auth/mfa/confirm', [AuthController::class, 'confirmMfa']);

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
    });
});
