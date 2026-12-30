<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Infrastructure\Models\Role;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Modules\Identity\Infrastructure\Models\UserRoleScope;
use App\Modules\Ipd\Infrastructure\Models\Bed;
use App\Modules\Ipd\Infrastructure\Models\Ward;
use App\Modules\Notifications\Infrastructure\Models\NotificationMessage;
use App\Modules\Opd\Infrastructure\Models\Clinic;
use App\Modules\Patient\Infrastructure\Models\Patient;
use App\Modules\Patient\Infrastructure\Models\PatientAllergy;
use App\Modules\Tenancy\Infrastructure\Models\Branch;
use App\Modules\Tenancy\Infrastructure\Models\Department;
use App\Modules\Tenancy\Infrastructure\Models\Hospital;
use App\Modules\Tenancy\Infrastructure\Models\Organization;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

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

        // Seed OPD Department, Clinic & Synthetic Patient for Shifa Cairo (Org Alpha)
        $deptOpdAlpha = Department::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['branch_id' => $branchAlpha->id, 'code' => 'OPD-01'],
            [
                'organization_id' => $orgAlpha->id,
                'hospital_id' => $hospAlpha->id,
                'name_ar' => 'العيادات الخارجية — الباطنة والقلب',
                'name_en' => 'Outpatient Clinics — Internal Medicine & Cardiology',
                'department_type' => 'opd',
                'is_clinical' => true,
                'status' => 'active',
            ]
        );

        $clinicCardio = Clinic::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['branch_id' => $branchAlpha->id, 'code' => 'CARD-01'],
            [
                'organization_id' => $orgAlpha->id,
                'hospital_id' => $hospAlpha->id,
                'department_id' => $deptOpdAlpha->id,
                'name_ar' => 'عيادة أمراض القلب والأوعية الدموية',
                'name_en' => 'Cardiology Outpatient Clinic',
                'specialty' => 'Cardiology',
                'status' => 'active',
            ]
        );

        $receptionRole = Role::query()->whereNull('organization_id')->where('slug', 'receptionist')->firstOrFail();
        $receptionAlpha = User::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['email' => 'reception@shifa-cairo.local'],
            [
                'organization_id' => $orgAlpha->id,
                'name' => 'Mariam Samir (Reception)',
                'full_name_ar' => 'أ. مريم سمير — استقبال العيادات',
                'full_name_en' => 'Mariam Samir — OPD Reception',
                'locale' => 'ar',
                'status' => 'active',
                'password' => Hash::make('Reception@2026!'),
            ]
        );
        UserRoleScope::withoutGlobalScope('tenant_organization')->firstOrCreate([
            'organization_id' => $orgAlpha->id,
            'user_id' => $receptionAlpha->id,
            'role_id' => $receptionRole->id,
            'hospital_id' => $hospAlpha->id,
            'branch_id' => $branchAlpha->id,
            'department_id' => null,
        ], ['data_scope_level' => 'branch']);

        $samplePatient = Patient::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['organization_id' => $orgAlpha->id, 'mrn' => 'SHF-26-000001'],
            [
                'national_id' => '29001150101234',
                'full_name_ar' => 'أحمد محمود حسن عبد الله',
                'full_name_en' => 'Ahmed Mahmoud Hassan',
                'date_of_birth' => '1990-01-15',
                'gender' => 'male',
                'phone_primary' => '+201001234567',
                'blood_group' => 'O+',
                'qr_token' => 'QR-SHF26000001SYNTHETIC',
                'status' => 'active',
            ]
        );

        PatientAllergy::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['organization_id' => $orgAlpha->id, 'patient_id' => $samplePatient->id, 'substance' => 'Penicillin'],
            [
                'allergen_type' => 'drug',
                'reaction' => 'Severe urticaria & bronchospasm',
                'severity' => 'anaphylaxis',
                'status' => 'active',
                'recorded_by_user_id' => $doctorAlpha->id,
            ]
        );

        NotificationMessage::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['organization_id' => $orgAlpha->id, 'recipient_user_id' => $adminAlpha->id, 'event_type' => 'system.phase2.ready'],
            [
                'channel' => 'in_app',
                'severity' => 'info',
                'title_ar' => 'تم تفعيل وحدات المرضى والعيادات والملف الطبي EMR',
                'title_en' => 'Patient MPI, OPD & EMR Modules Activated',
                'body_ar' => 'تم تفعيل الترقيم الموحد MRN وكشف التكرار والطوابير والتوقيع الرقمي المحصّن.',
                'body_en' => 'Organization-wide MRN, duplicate detection, OPD queues, and immutable EMR signing are live.',
                'delivery_status' => 'delivered',
            ]
        );

        // Keep atomic sequence above seeded synthetic MRN
        DB::table('tenant_sequences')->upsert(
            [[
                'organization_id' => $orgAlpha->id,
                'sequence_key' => 'mrn',
                'prefix' => 'SHF',
                'current_value' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['organization_id', 'sequence_key'],
            ['updated_at']
        );

        // Seed Phase 3 Wards, Rooms, Beds & Operation Theatre for Shifa Cairo (Org Alpha)
        $wardMed = Ward::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['branch_id' => $branchAlpha->id, 'code' => 'WARD-MED-1'],
            [
                'organization_id' => $orgAlpha->id,
                'hospital_id' => $hospAlpha->id,
                'department_id' => $deptErAlpha->id,
                'name_ar' => 'جناح الباطنة الداخلي — الدور الثالث',
                'name_en' => 'Internal Medicine Ward — 3rd Floor',
                'ward_type' => 'general',
                'floor' => '3F',
                'status' => 'active',
            ]
        );

        $room101 = DB::table('rooms')
            ->where('ward_id', $wardMed->id)
            ->where('room_number', '301')
            ->first();
        $room101Id = $room101 !== null
            ? (int) $room101->id
            : (int) DB::table('rooms')->insertGetId([
                'public_id' => Str::uuid7()->toString(),
                'organization_id' => $orgAlpha->id,
                'ward_id' => $wardMed->id,
                'room_number' => '301',
                'room_class' => 'semi_private',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        foreach (['W3-301-A', 'W3-301-B', 'W3-301-C'] as $bedCode) {
            Bed::withoutGlobalScope('tenant_organization')->firstOrCreate(
                ['ward_id' => $wardMed->id, 'bed_code' => $bedCode],
                [
                    'organization_id' => $orgAlpha->id,
                    'hospital_id' => $hospAlpha->id,
                    'branch_id' => $branchAlpha->id,
                    'room_id' => $room101Id,
                    'bed_type' => 'general',
                    'status' => 'available',
                    'version' => 1,
                ]
            );
        }

        $wardIcu = Ward::withoutGlobalScope('tenant_organization')->firstOrCreate(
            ['branch_id' => $branchAlpha->id, 'code' => 'ICU-MAIN'],
            [
                'organization_id' => $orgAlpha->id,
                'hospital_id' => $hospAlpha->id,
                'department_id' => $deptErAlpha->id,
                'name_ar' => 'وحدة العناية المركزة — ICU',
                'name_en' => 'Adult Intensive Care Unit — ICU',
                'ward_type' => 'icu',
                'floor' => '2F',
                'status' => 'active',
            ]
        );

        $icuRoom = DB::table('rooms')
            ->where('ward_id', $wardIcu->id)
            ->where('room_number', 'ICU-BAY')
            ->first();
        $icuRoomId = $icuRoom !== null
            ? (int) $icuRoom->id
            : (int) DB::table('rooms')->insertGetId([
                'public_id' => Str::uuid7()->toString(),
                'organization_id' => $orgAlpha->id,
                'ward_id' => $wardIcu->id,
                'room_number' => 'ICU-BAY',
                'room_class' => 'icu_bay',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        foreach (['ICU-01', 'ICU-02'] as $bedCode) {
            Bed::withoutGlobalScope('tenant_organization')->firstOrCreate(
                ['ward_id' => $wardIcu->id, 'bed_code' => $bedCode],
                [
                    'organization_id' => $orgAlpha->id,
                    'hospital_id' => $hospAlpha->id,
                    'branch_id' => $branchAlpha->id,
                    'room_id' => $icuRoomId,
                    'bed_type' => 'ventilator',
                    'status' => 'available',
                    'version' => 1,
                ]
            );
        }

        if (! DB::table('operation_theatres')->where('branch_id', $branchAlpha->id)->where('code', 'OR-01')->exists()) {
            DB::table('operation_theatres')->insert([
                'public_id' => Str::uuid7()->toString(),
                'organization_id' => $orgAlpha->id,
                'hospital_id' => $hospAlpha->id,
                'branch_id' => $branchAlpha->id,
                'code' => 'OR-01',
                'name_ar' => 'غرفة العمليات الكبرى 1',
                'name_en' => 'Main Operating Theatre 1',
                'status' => 'available',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $context->clear();
    }
}
