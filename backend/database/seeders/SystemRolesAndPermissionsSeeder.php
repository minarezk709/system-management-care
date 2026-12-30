<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Infrastructure\Models\Permission;
use App\Modules\Identity\Infrastructure\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SystemRolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissionsCatalog = [
            // Tenancy
            ['tenancy', 'organization', 'view', 'عرض المؤسسات', 'View organizations'],
            ['tenancy', 'organization', 'create', 'إنشاء مؤسسة', 'Create organization'],
            ['tenancy', 'organization', 'edit', 'تعديل مؤسسة', 'Edit organization'],
            ['tenancy', 'hospital', 'view', 'عرض المستشفيات', 'View hospitals'],
            ['tenancy', 'hospital', 'create', 'إنشاء مستشفى', 'Create hospital'],
            ['tenancy', 'hospital', 'edit', 'تعديل مستشفى', 'Edit hospital'],
            ['tenancy', 'branch', 'view', 'عرض الفروع', 'View branches'],
            ['tenancy', 'branch', 'create', 'إنشاء فرع', 'Create branch'],
            ['tenancy', 'branch', 'edit', 'تعديل فرع', 'Edit branch'],
            ['tenancy', 'department', 'view', 'عرض الأقسام', 'View departments'],
            ['tenancy', 'department', 'create', 'إنشاء قسم', 'Create department'],
            ['tenancy', 'department', 'edit', 'تعديل قسم', 'Edit department'],

            // Identity & RBAC
            ['identity', 'user', 'view', 'عرض المستخدمين', 'View users'],
            ['identity', 'user', 'create', 'إنشاء مستخدم', 'Create user'],
            ['identity', 'user', 'edit', 'تعديل مستخدم', 'Edit user'],
            ['identity', 'user', 'archive', 'تعليق مستخدم', 'Suspend/archive user'],
            ['identity', 'role', 'view', 'عرض الأدوار والصلاحيات', 'View roles and permissions'],
            ['identity', 'role', 'create', 'إنشاء دور مخصص', 'Create custom role'],
            ['identity', 'role', 'edit', 'تعديل صلاحيات دور', 'Edit role permissions'],
            ['identity', 'role', 'assign', 'إسناد صلاحيات لمستخدم', 'Assign role scopes to user'],
            ['identity', 'break_glass', 'override', 'وصول طارئ موثق Break-Glass', 'Emergency Break-Glass access'],

            // Audit & Compliance
            ['audit', 'log', 'view', 'عرض سجل التدقيق', 'View audit logs'],
            ['audit', 'log', 'export', 'تصدير سجل التدقيق', 'Export audit logs'],

            // Documents
            ['documents', 'file', 'view', 'عرض المستندات الخاصة', 'View private documents'],
            ['documents', 'file', 'create', 'رفع مستند خاص', 'Upload private document'],

            // OPD & Scheduling
            ['opd', 'clinic', 'view', 'عرض العيادات الخارجية', 'View OPD clinics'],
            ['opd', 'clinic', 'create', 'إنشاء عيادة خارجية', 'Create OPD clinic'],
            ['opd', 'appointment', 'view', 'عرض المواعيد والطوابير', 'View appointments and queues'],
            ['opd', 'appointment', 'create', 'حجز موعد / Walk-in', 'Book appointment or walk-in'],
            ['opd', 'appointment', 'edit', 'تسجيل الوصول واستدعاء الدور', 'Check-in and call queue ticket'],

            // Orders (CPOE)
            ['orders', 'order', 'view', 'عرض الطلبات الطبية', 'View clinical orders'],
            ['orders', 'order', 'create', 'إصدار طلب تحاليل/أشعة/دواء', 'Place clinical order'],

            // Phase 3 — IPD, ER, Nursing/MAR, ICU, Operation Theatre (OR)
            ['ipd', 'bed', 'view', 'عرض خريطة الأسرة والأجنحة', 'View wards and beds'],
            ['ipd', 'bed', 'edit', 'نقل وتجهيز وتنظيف الأسرة', 'Transfer and transition bed status'],
            ['ipd', 'admission', 'view', 'عرض حالات الدخول الداخلي', 'View admissions'],
            ['ipd', 'admission', 'create', 'إدخال مريض وتخصيص سرير', 'Admit patient to bed'],
            ['ipd', 'admission', 'close', 'خروج مريض وملخص الخروج', 'Discharge patient'],
            ['er', 'visit', 'view', 'عرض لوحة الطوارئ', 'View ER triage board'],
            ['er', 'visit', 'create', 'استقبال وفرز حالة طوارئ', 'ER intake and triage'],
            ['nursing', 'mar', 'view', 'عرض سجل إعطاء الدواء MAR', 'View nursing MAR'],
            ['nursing', 'mar', 'create', 'جدولة جرعات وتقييم تمريضي', 'Schedule MAR and nursing assessments'],
            ['nursing', 'mar', 'sign', 'توثيق إعطاء الدواء بالحقوق الخمسة', 'Verify 5-Rights and sign MAR'],
            ['icu', 'monitoring', 'create', 'توثيق العناية المركزة والتنفس الصناعي', 'Record ICU ventilator and infusions'],
            ['or', 'surgery', 'view', 'عرض جدول غرف العمليات', 'View OR surgery schedule'],
            ['or', 'surgery', 'create', 'حجز عملية جراحية', 'Schedule surgery'],
            ['or', 'surgery', 'edit', 'تحديث قائمة أمان WHO وبدء العملية', 'Update WHO checklist and start surgery'],
            ['or', 'surgery', 'close', 'إنهاء وتقرير العملية الجراحية', 'Complete surgery and sign report'],

            // Core Clinical / Diagnostic / Financial placeholders for dynamic RBAC matrix
            ['patient', 'record', 'view', 'عرض ملف المريض', 'View patient record'],
            ['patient', 'record', 'create', 'تسجيل مريض', 'Register patient'],
            ['patient', 'record', 'edit', 'تعديل بيانات المريض', 'Edit patient demographics'],
            ['patient', 'record', 'approve', 'اعتماد دمج ملفات المرضى', 'Approve patient merge'],
            ['emr', 'note', 'view', 'عرض الملاحظات الطبية', 'View clinical notes'],
            ['emr', 'note', 'create', 'كتابة ملاحظة طبية', 'Create clinical note'],
            ['emr', 'note', 'sign', 'توقيع ملاحظة طبية', 'Sign clinical note'],
            ['emr', 'note', 'override', 'تجاوز تاريخ/تعديل استثنائي', 'Clinical override'],
            ['emr', 'encounter', 'close', 'إغلاق زيارة طبية', 'Close encounter'],
            ['lis', 'result', 'view', 'عرض نتائج المعمل', 'View lab results'],
            ['lis', 'result', 'create', 'إدخال نتائج المعمل', 'Enter lab results'],
            ['lis', 'result', 'approve', 'اعتماد نتائج المعمل', 'Approve lab results'],
            ['lis', 'result', 'reject', 'رفض عينة معمل', 'Reject lab sample'],
            ['ris', 'report', 'view', 'عرض تقارير الأشعة', 'View radiology reports'],
            ['ris', 'report', 'sign', 'توقيع تقرير الأشعة', 'Sign radiology report'],
            ['pharmacy', 'dispense', 'create', 'صرف دواء', 'Dispense medication'],
            ['pharmacy', 'dispense', 'override', 'تجاوز تداخل دوائي مبرر', 'Override drug interaction'],
            ['billing', 'invoice', 'view', 'عرض الفواتير', 'View invoices'],
            ['billing', 'invoice', 'create', 'إصدار فاتورة', 'Create invoice'],
            ['billing', 'invoice', 'print', 'طباعة فاتورة', 'Print invoice'],
            ['billing', 'invoice', 'refund', 'إصدار مرتجع / Credit Note', 'Refund / credit note'],
            ['billing', 'discount', 'approve', 'اعتماد خصم', 'Approve discount'],
            ['accounting', 'journal', 'view', 'عرض القيود المحاسبية', 'View journal entries'],
            ['accounting', 'journal', 'create', 'إنشاء قيد محاسبي', 'Create journal entry'],
            ['accounting', 'period', 'close', 'إغلاق فترة محاسبية', 'Close fiscal period'],
        ];

        $permissionMap = [];
        foreach ($permissionsCatalog as [$domain, $resource, $action, $descAr, $descEn]) {
            $key = "{$domain}.{$resource}.{$action}";
            $perm = Permission::query()->updateOrCreate(
                ['key' => $key],
                [
                    'domain' => $domain,
                    'resource' => $resource,
                    'action' => $action,
                    'description_ar' => $descAr,
                    'description_en' => $descEn,
                ]
            );
            $permissionMap[$key] = $perm->id;
        }

        // All 20 default commercial HIS roles from PERMISSIONS_MATRIX.md
        $rolesCatalog = [
            ['super_admin', 'مدير المنصة العام', 'Super Admin', 'organization', false, array_keys($permissionMap)],
            ['hospital_admin', 'مدير المستشفى التقني', 'Hospital Admin', 'hospital', false, [
                'tenancy.organization.view', 'tenancy.hospital.view', 'tenancy.hospital.create', 'tenancy.hospital.edit',
                'tenancy.branch.view', 'tenancy.branch.create', 'tenancy.branch.edit',
                'tenancy.department.view', 'tenancy.department.create', 'tenancy.department.edit',
                'identity.user.view', 'identity.user.create', 'identity.user.edit', 'identity.user.archive',
                'identity.role.view', 'identity.role.create', 'identity.role.edit', 'identity.role.assign',
                'audit.log.view', 'audit.log.export',
                'documents.file.view', 'documents.file.create',
                'patient.record.view', 'patient.record.create', 'patient.record.edit', 'patient.record.approve',
                'opd.clinic.view', 'opd.clinic.create', 'opd.appointment.view', 'opd.appointment.create', 'opd.appointment.edit',
                'emr.note.view', 'emr.note.create', 'emr.note.sign', 'emr.encounter.close',
                'orders.order.view', 'orders.order.create',
                'ipd.bed.view', 'ipd.bed.edit', 'ipd.admission.view', 'ipd.admission.create', 'ipd.admission.close',
                'er.visit.view', 'er.visit.create',
                'nursing.mar.view', 'nursing.mar.create', 'nursing.mar.sign',
                'icu.monitoring.create',
                'or.surgery.view', 'or.surgery.create', 'or.surgery.edit', 'or.surgery.close',
            ]],
            ['hospital_manager', 'مدير تشغيل المستشفى', 'Hospital Manager', 'hospital', false, [
                'tenancy.hospital.view', 'tenancy.branch.view', 'tenancy.department.view',
                'ipd.bed.view', 'ipd.admission.view', 'er.visit.view', 'or.surgery.view',
                'billing.invoice.view', 'billing.discount.approve', 'billing.invoice.refund', 'audit.log.view',
            ]],
            ['medical_director', 'المدير الطبي', 'Medical Director', 'hospital', false, [
                'tenancy.hospital.view', 'tenancy.branch.view', 'tenancy.department.view',
                'patient.record.view', 'patient.record.approve', 'emr.note.view', 'emr.note.override',
                'opd.clinic.view', 'opd.appointment.view', 'orders.order.view', 'documents.file.view',
                'ipd.bed.view', 'ipd.admission.view', 'er.visit.view', 'or.surgery.view',
                'lis.result.view', 'ris.report.view', 'audit.log.view',
            ]],
            ['doctor', 'طبيب', 'Doctor', 'assigned_only', false, [
                'tenancy.department.view', 'patient.record.view', 'patient.record.edit',
                'opd.clinic.view', 'opd.appointment.view', 'opd.appointment.edit',
                'emr.note.view', 'emr.note.create', 'emr.note.sign', 'emr.encounter.close',
                'orders.order.view', 'orders.order.create', 'documents.file.view', 'documents.file.create',
                'ipd.bed.view', 'ipd.admission.view', 'ipd.admission.create', 'ipd.admission.close',
                'er.visit.view', 'er.visit.create', 'icu.monitoring.create',
                'or.surgery.view', 'or.surgery.create', 'or.surgery.edit', 'or.surgery.close',
                'lis.result.view', 'ris.report.view',
                'pharmacy.dispense.override', 'identity.break_glass.override',
            ]],
            ['nurse', 'تمريض', 'Nurse', 'department', false, [
                'tenancy.department.view', 'patient.record.view', 'opd.appointment.view',
                'ipd.bed.view', 'ipd.bed.edit', 'ipd.admission.view', 'er.visit.view', 'er.visit.create',
                'nursing.mar.view', 'nursing.mar.create', 'nursing.mar.sign', 'icu.monitoring.create',
                'or.surgery.view', 'or.surgery.edit',
                'emr.note.view', 'emr.note.create', 'lis.result.view', 'documents.file.view',
            ]],
            ['receptionist', 'موظف استقبال', 'Receptionist', 'branch', false, [
                'tenancy.branch.view', 'tenancy.department.view',
                'patient.record.view', 'patient.record.create', 'patient.record.edit',
                'opd.clinic.view', 'opd.appointment.view', 'opd.appointment.create', 'opd.appointment.edit',
                'documents.file.view', 'documents.file.create',
            ]],
            ['cashier', 'أمين خزينة', 'Cashier', 'branch', false, [
                'billing.invoice.view', 'billing.invoice.create', 'billing.invoice.print',
            ]],
            ['pharmacist', 'صيدلي', 'Pharmacist', 'branch', false, [
                'patient.record.view', 'pharmacy.dispense.create', 'pharmacy.dispense.override',
            ]],
            ['lab_technician', 'فني معمل', 'Lab Technician', 'branch', false, [
                'lis.result.view', 'lis.result.create', 'lis.result.reject',
            ]],
            ['lab_supervisor', 'مشرف معمل / أخصائي باثولوجي', 'Lab Supervisor', 'hospital', false, [
                'lis.result.view', 'lis.result.create', 'lis.result.approve', 'lis.result.reject',
            ]],
            ['radiologist', 'طبيب أشعة', 'Radiologist', 'hospital', false, [
                'patient.record.view', 'ris.report.view', 'ris.report.sign',
            ]],
            ['insurance_officer', 'مسؤول التأمين الطبي', 'Insurance Officer', 'hospital', false, [
                'patient.record.view', 'billing.invoice.view',
            ]],
            ['hr_manager', 'مدير الموارد البشرية', 'HR Manager', 'organization', false, [
                'tenancy.hospital.view', 'tenancy.branch.view', 'tenancy.department.view', 'identity.user.view',
            ]],
            ['accountant', 'محاسب', 'Accountant', 'organization', false, [
                'billing.invoice.view', 'billing.invoice.refund', 'accounting.journal.view', 'accounting.journal.create', 'accounting.period.close',
            ]],
            ['store_keeper', 'أمين مخزن', 'Store Keeper', 'branch', false, ['tenancy.branch.view']],
            ['procurement_officer', 'مسؤول مشتريات', 'Procurement Officer', 'organization', false, ['tenancy.hospital.view']],
            ['quality_officer', 'مسؤول الجودة وسلامة المرضى', 'Quality Officer', 'hospital', false, ['audit.log.view', 'emr.note.view']],
            ['auditor', 'مراجع داخلي / مدقق', 'Auditor', 'organization', true, [
                'tenancy.organization.view', 'tenancy.hospital.view', 'tenancy.branch.view', 'tenancy.department.view',
                'identity.user.view', 'identity.role.view', 'audit.log.view', 'audit.log.export',
                'billing.invoice.view', 'accounting.journal.view',
            ]],
            ['patient', 'مريض (بوابة المريض)', 'Patient', 'self_only', false, ['patient.record.view', 'lis.result.view', 'ris.report.view']],
        ];

        foreach ($rolesCatalog as [$slug, $nameAr, $nameEn, $scope, $isReadOnly, $permKeys]) {
            $role = Role::query()->updateOrCreate(
                ['organization_id' => null, 'slug' => $slug],
                [
                    'public_id' => Str::uuid7()->toString(),
                    'name_ar' => $nameAr,
                    'name_en' => $nameEn,
                    'default_data_scope' => $scope,
                    'is_system' => true,
                    'is_read_only' => $isReadOnly,
                ]
            );

            $ids = array_values(array_filter(array_map(
                fn (string $k): ?int => $permissionMap[$k] ?? null,
                $permKeys
            )));
            $role->permissions()->sync($ids);
        }
    }
}
