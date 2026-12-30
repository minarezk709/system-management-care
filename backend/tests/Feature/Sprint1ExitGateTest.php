<?php

declare(strict_types=1);

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Identity\Domain\Services\TotpService;
use App\Modules\Tenancy\Infrastructure\Models\Organization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

test('Sprint 1 Exit Gate: login, create hospital/branch/dept, create scoped user, enforce RBAC, and verify MFA', function (): void {
    // 1. Login as Org Alpha Hospital Admin
    $loginRes = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@shifa-cairo.local',
        'password' => 'ShifaAdmin@2026!',
    ])->assertOk();

    $adminToken = $loginRes->json('data.token');
    expect($adminToken)->not->toBeEmpty();

    // 2. Create Hospital, Branch, and Department in Org Alpha
    $hospitalRes = $this->withToken($adminToken)->postJson('/api/v1/hospitals', [
        'code' => 'SHF-NEWCAIRO',
        'name_ar' => 'مستشفى الشفاء — التجمع الخامس',
        'name_en' => 'Shifa Hospital — New Cairo',
        'currency_code' => 'EGP',
    ])->assertCreated();

    $hospitalPublicId = $hospitalRes->json('data.public_id');

    $branchRes = $this->withToken($adminToken)->postJson('/api/v1/branches', [
        'hospital_public_id' => $hospitalPublicId,
        'code' => 'NC-WEST',
        'name_ar' => 'فرع التجمع الغربي',
        'name_en' => 'New Cairo West Branch',
        'timezone' => 'Africa/Cairo',
    ])->assertCreated();

    $branchPublicId = $branchRes->json('data.public_id');

    $deptRes = $this->withToken($adminToken)->postJson('/api/v1/departments', [
        'branch_public_id' => $branchPublicId,
        'code' => 'ICU-01',
        'name_ar' => 'وحدة العناية المركزة',
        'name_en' => 'Intensive Care Unit',
        'department_type' => 'icu',
        'is_clinical' => true,
    ])->assertCreated();

    $deptPublicId = $deptRes->json('data.public_id');

    // 3. Create custom restricted role (view hospitals ONLY)
    $customRoleRes = $this->withToken($adminToken)->postJson('/api/v1/roles', [
        'name_ar' => 'مراقب فرع التجمع',
        'name_en' => 'New Cairo Branch Viewer',
        'default_data_scope' => 'branch',
        'permission_keys' => ['tenancy.hospital.view', 'tenancy.branch.view'],
    ])->assertCreated();

    $rolePublicId = $customRoleRes->json('data.public_id');

    // 4. Create new user and assign restricted branch scope
    $newUserRes = $this->withToken($adminToken)->postJson('/api/v1/users', [
        'name' => 'Eng. Salma Adel',
        'full_name_ar' => 'م. سلمى عادل',
        'full_name_en' => 'Eng. Salma Adel',
        'email' => 'salma.viewer@shifa-cairo.local',
        'password' => 'SalmaSecure@2026!',
        'locale' => 'ar',
    ])->assertCreated();

    $newUserPublicId = $newUserRes->json('data.public_id');

    $this->withToken($adminToken)->postJson("/api/v1/users/{$newUserPublicId}/scopes", [
        'role_public_id' => $rolePublicId,
        'hospital_public_id' => $hospitalPublicId,
        'branch_public_id' => $branchPublicId,
        'department_public_id' => $deptPublicId,
        'data_scope_level' => 'branch',
    ])->assertCreated();

    // 5. Login as the newly created scoped user
    $scopedLogin = $this->postJson('/api/v1/auth/login', [
        'email' => 'salma.viewer@shifa-cairo.local',
        'password' => 'SalmaSecure@2026!',
    ])->assertOk();

    $scopedToken = $scopedLogin->json('data.token');
    auth()->forgetGuards();

    // Allowed within assigned branch
    $this->withToken($scopedToken)
        ->withHeader('X-Hospital-Id', $hospitalPublicId)
        ->withHeader('X-Branch-Id', $branchPublicId)
        ->getJson('/api/v1/hospitals')
        ->assertOk();

    // Forbidden: lacks tenancy.hospital.create permission
    $this->withToken($scopedToken)
        ->withHeader('X-Hospital-Id', $hospitalPublicId)
        ->withHeader('X-Branch-Id', $branchPublicId)
        ->postJson('/api/v1/hospitals', [
            'code' => 'UNAUTH-HOSP',
            'name_ar' => 'غير مصرح',
            'name_en' => 'Unauthorized',
        ])->assertForbidden();

    // 6. Enroll and verify RFC 6238 TOTP MFA
    $enroll = $this->withToken($scopedToken)->postJson('/api/v1/auth/mfa/enroll')->assertOk();
    $secret = $enroll->json('data.secret');
    $code = (new TotpService)->generateCode($secret);

    $this->withToken($scopedToken)->postJson('/api/v1/auth/mfa/confirm', ['code' => $code])->assertOk();

    // Next login without MFA code must require MFA
    $this->postJson('/api/v1/auth/login', [
        'email' => 'salma.viewer@shifa-cairo.local',
        'password' => 'SalmaSecure@2026!',
    ])->assertOk()->assertJsonPath('data.requires_mfa', true);

    // Login with valid MFA code succeeds
    $this->postJson('/api/v1/auth/login', [
        'email' => 'salma.viewer@shifa-cairo.local',
        'password' => 'SalmaSecure@2026!',
        'mfa_code' => (new TotpService)->generateCode($secret),
    ])->assertOk()->assertJsonPath('data.requires_mfa', false);
});

test('Multi-Tenant Isolation: API and PostgreSQL FORCE ROW LEVEL SECURITY strictly isolate two hospitals', function (): void {
    // Login as Org Alpha Admin & Org Beta Admin
    $alphaToken = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@shifa-cairo.local',
        'password' => 'ShifaAdmin@2026!',
    ])->assertOk()->json('data.token');

    $betaToken = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@nile-alex.local',
        'password' => 'NileAdmin@2026!',
    ])->assertOk()->json('data.token');

    auth()->forgetGuards();
    $alphaHospitals = $this->withToken($alphaToken)->getJson('/api/v1/hospitals')->assertOk()->json('data');

    auth()->forgetGuards();
    $betaHospitals = $this->withToken($betaToken)->getJson('/api/v1/hospitals')->assertOk()->json('data');

    expect(collect($alphaHospitals)->pluck('code')->all())->toContain('SHF-MAIN')
        ->and(collect($alphaHospitals)->pluck('code')->all())->not->toContain('NIL-MAIN')
        ->and(collect($betaHospitals)->pluck('code')->all())->toContain('NIL-MAIN')
        ->and(collect($betaHospitals)->pluck('code')->all())->not->toContain('SHF-MAIN');

    // Cross-tenant write attempt: Beta Admin tries to attach a branch to Alpha's hospital_public_id
    $alphaHospitalPublicId = $alphaHospitals[0]['public_id'];
    $this->withToken($betaToken)->postJson('/api/v1/branches', [
        'hospital_public_id' => $alphaHospitalPublicId,
        'code' => 'HIJACK',
        'name_ar' => 'محاولة اختراق',
        'name_en' => 'Hijack Attempt',
    ])->assertNotFound();

    // Direct PostgreSQL NOBYPASSRLS proof using SET LOCAL ROLE his_app (even raw SQL cannot leak across tenants!)
    $orgAlpha = Organization::query()->where('code', 'SHIFA-GRP')->firstOrFail();
    $orgBeta = Organization::query()->where('code', 'NILE-ALEX')->firstOrFail();

    [$activeRole, $rawHospitals, $rawUsers] = DB::transaction(function () use ($orgBeta): array {
        DB::statement('SET LOCAL ROLE his_app');
        DB::select("SELECT set_config('app.bypass_rls', 'off', true)");
        DB::select("SELECT set_config('app.current_organization_id', ?, true)", [(string) $orgBeta->id]);

        $roleRow = DB::selectOne('SELECT current_user AS role_name');
        $hospitals = DB::select('SELECT organization_id, code FROM hospitals');
        $users = DB::select('SELECT organization_id, email FROM users');

        return [(string) $roleRow->role_name, $hospitals, $users];
    });

    expect($activeRole)->toBe('his_app')
        ->and(count($rawHospitals))->toBeGreaterThan(0)
        ->and(collect($rawHospitals)->every(fn ($r) => (int) $r->organization_id === $orgBeta->id))->toBeTrue()
        ->and(collect($rawUsers)->every(fn ($r) => (int) $r->organization_id === $orgBeta->id))->toBeTrue()
        ->and(collect($rawHospitals)->pluck('organization_id')->contains($orgAlpha->id))->toBeFalse();
});

test('Auditor role is strictly read-only and Audit Trail is tamper-evident and append-only in PostgreSQL', function (): void {
    $adminToken = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@shifa-cairo.local',
        'password' => 'ShifaAdmin@2026!',
    ])->assertOk()->json('data.token');

    // Trigger audited mutations
    auth()->forgetGuards();
    $this->withToken($adminToken)->postJson('/api/v1/hospitals', [
        'code' => 'SHF-AUDIT',
        'name_ar' => 'مستشفى اختبار التدقيق',
        'name_en' => 'Audit Test Hospital',
    ])->assertCreated();

    // Login as Auditor
    $auditorToken = $this->postJson('/api/v1/auth/login', [
        'email' => 'auditor@shifa-cairo.local',
        'password' => 'AuditorPass@2026!',
    ])->assertOk()->json('data.token');

    auth()->forgetGuards();
    // Auditor can read and verify hash chain
    $verifyRes = $this->withToken($auditorToken)->getJson('/api/v1/audit-logs/verify')->assertOk();
    expect($verifyRes->json('data.valid'))->toBeTrue()
        ->and($verifyRes->json('data.checked_records'))->toBeGreaterThanOrEqual(2);

    // Auditor cannot write
    $this->withToken($auditorToken)->postJson('/api/v1/hospitals', [
        'code' => 'AUD-WRITE',
        'name_ar' => 'ممنوع',
        'name_en' => 'Forbidden',
    ])->assertForbidden();

    // Direct PostgreSQL mutation attempt against audit_logs must throw trigger exception
    $orgAlpha = Organization::query()->where('code', 'SHIFA-GRP')->firstOrFail();
    $auditIntegrity = app(AuditLogger::class)->verifyChainIntegrity($orgAlpha->id);
    expect($auditIntegrity['valid'])->toBeTrue();

    expect(fn () => DB::statement("UPDATE audit_logs SET action = 'tampered' WHERE id = (SELECT id FROM audit_logs LIMIT 1)"))
        ->toThrow(QueryException::class);

    expect(fn () => DB::statement('DELETE FROM audit_logs WHERE id = (SELECT id FROM audit_logs LIMIT 1)'))
        ->toThrow(QueryException::class);
});
