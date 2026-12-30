<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Infrastructure\Models\Role;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Modules\Identity\Infrastructure\Models\UserRoleScope;
use App\Modules\Tenancy\Infrastructure\Models\Branch;
use App\Modules\Tenancy\Infrastructure\Models\Department;
use App\Modules\Tenancy\Infrastructure\Models\Hospital;
use App\Modules\Tenancy\Infrastructure\Models\Organization;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds two isolated synthetic hospital organizations (Shifa Cairo + Nile Alex)
 * for multi-tenant development, QA, and isolation verification. Zero real PHI.
 */
class SyntheticHospitalSeeder extends Seeder
{
    public function run(): void
    {
        /** @var TenantContext $context */
        $context = app(TenantContext::class);
        $context->set(null, null, null, bypassRls: true);

        $hospitalAdminRole = Role::query()->whereNull('organization_id')->where('slug', 'hospital_admin')->firstOrFail();
        $doctorRole = Role::query()->whereNull('organization_id')->where('slug', 'doctor')->firstOrFail();
        $auditorRole = Role::query()->whereNull('organization_id')->where('slug', 'auditor')->firstOrFail();

        // Organization 1: Shifa Cairo Medical Group
        $orgAlpha = Organization::query()->firstOrCreate(
            ['code' => 'SHIFA-GRP'],
            [
                'name_ar' => 'مجموعة الشفاء الطبية — القاهرة',
                'name_en' => 'Shifa Medical Group — Cairo',
                'deployment_mode' => 'hybrid',
                'default_currency' => 'EGP',
                'mrn_prefix' => 'SHF',
                'status' => 'active',
            ]
        );

        $hospAlpha = Hospital::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['organization_id' => $orgAlpha->id, 'code' => 'SHF-MAIN'],
            [
                'name_ar' => 'مستشفى الشفاء التخصصي — المعادي',
                'name_en' => 'Shifa Specialized Hospital — Maadi',
                'license_number' => 'MOH-EG-2026-001',
                'currency_code' => 'EGP',
                'status' => 'active',
            ]
        );

        $branchAlpha = Branch::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['hospital_id' => $hospAlpha->id, 'code' => 'MAADI-HQ'],
            [
                'organization_id' => $orgAlpha->id,
                'name_ar' => 'فرع المعادي الرئيسي',
                'name_en' => 'Maadi Main Branch',
                'timezone' => 'Africa/Cairo',
                'phone' => '+20225550100',
                'status' => 'active',
            ]
        );

        $deptErAlpha = Department::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['branch_id' => $branchAlpha->id, 'code' => 'ER-01'],
            [
                'organization_id' => $orgAlpha->id,
                'hospital_id' => $hospAlpha->id,
                'name_ar' => 'قسم الطوارئ والإصابات',
                'name_en' => 'Emergency & Trauma Department',
                'department_type' => 'er',
                'is_clinical' => true,
                'status' => 'active',
            ]
        );

        $adminAlpha = User::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['email' => 'admin@shifa-cairo.local'],
            [
                'organization_id' => $orgAlpha->id,
                'name' => 'Dr. Mina Rezk',
                'full_name_ar' => 'م. مينا رزق — مدير مستشفى الشفاء',
                'full_name_en' => 'Eng. Mina Rezk — Shifa Hospital Admin',
                'locale' => 'ar',
                'status' => 'active',
                'is_super_admin' => false,
                'password' => Hash::make('ShifaAdmin@2026!'),
            ]
        );

        UserRoleScope::withoutGlobalScope('tenant_organization')->firstOrCreate([
            'organization_id' => $orgAlpha->id,
            'user_id' => $adminAlpha->id,
            'role_id' => $hospitalAdminRole->id,
            'hospital_id' => null,
            'branch_id' => null,
            'department_id' => null,
        ], ['data_scope_level' => 'organization']);

        $doctorAlpha = User::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['email' => 'doctor.er@shifa-cairo.local'],
            [
                'organization_id' => $orgAlpha->id,
                'name' => 'Dr. Karim Mansour',
                'full_name_ar' => 'د. كريم منصور — استشاري الطوارئ',
                'full_name_en' => 'Dr. Karim Mansour — ER Consultant',
                'locale' => 'ar',
                'status' => 'active',
                'password' => Hash::make('DoctorPass@2026!'),
            ]
        );

        UserRoleScope::withoutGlobalScope('tenant_organization')->firstOrCreate([
            'organization_id' => $orgAlpha->id,
            'user_id' => $doctorAlpha->id,
            'role_id' => $doctorRole->id,
            'hospital_id' => $hospAlpha->id,
            'branch_id' => $branchAlpha->id,
            'department_id' => $deptErAlpha->id,
        ], ['data_scope_level' => 'department']);

        $auditorAlpha = User::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['email' => 'auditor@shifa-cairo.local'],
            [
                'organization_id' => $orgAlpha->id,
                'name' => 'Nadia Hassan (Auditor)',
                'full_name_ar' => 'أ. نادية حسن — المراجع الداخلي',
                'full_name_en' => 'Nadia Hassan — Internal Auditor',
                'locale' => 'ar',
                'status' => 'active',
                'password' => Hash::make('AuditorPass@2026!'),
            ]
        );

        UserRoleScope::withoutGlobalScope('tenant_organization')->firstOrCreate([
            'organization_id' => $orgAlpha->id,
            'user_id' => $auditorAlpha->id,
            'role_id' => $auditorRole->id,
            'hospital_id' => null,
            'branch_id' => null,
            'department_id' => null,
        ], ['data_scope_level' => 'organization']);

        // Organization 2: Nile Alexandria Hospital (Completely Isolated Tenant)
        $orgBeta = Organization::query()->firstOrCreate(
            ['code' => 'NILE-ALEX'],
            [
                'name_ar' => 'مجموعة النيل الطبية — الإسكندرية',
                'name_en' => 'Nile Medical Group — Alexandria',
                'deployment_mode' => 'cloud',
                'default_currency' => 'EGP',
                'mrn_prefix' => 'NIL',
                'status' => 'active',
            ]
        );

        $hospBeta = Hospital::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['organization_id' => $orgBeta->id, 'code' => 'NIL-MAIN'],
            [
                'name_ar' => 'مستشفى النيل الدولي — سموحة',
                'name_en' => 'Nile International Hospital — Smouha',
                'license_number' => 'MOH-EG-2026-002',
                'currency_code' => 'EGP',
                'status' => 'active',
            ]
        );

        $adminBeta = User::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['email' => 'admin@nile-alex.local'],
            [
                'organization_id' => $orgBeta->id,
                'name' => 'Dr. Tarek El-Masry',
                'full_name_ar' => 'د. طارق المصري — مدير مستشفى النيل',
                'full_name_en' => 'Dr. Tarek El-Masry — Nile Hospital Admin',
                'locale' => 'ar',
                'status' => 'active',
                'password' => Hash::make('NileAdmin@2026!'),
            ]
        );

        UserRoleScope::withoutGlobalScope('tenant_organization')->firstOrCreate([
            'organization_id' => $orgBeta->id,
            'user_id' => $adminBeta->id,
            'role_id' => $hospitalAdminRole->id,
            'hospital_id' => $hospBeta->id,
            'branch_id' => null,
            'department_id' => null,
        ], ['data_scope_level' => 'hospital']);

        $context->clear();
    }
}
