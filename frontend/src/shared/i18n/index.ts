import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';

const resources = {
  ar: {
    translation: {
      brand: 'نظام الرعاية المؤسسي',
      brandSub: 'منصة إدارة المستشفيات متعددة الفروع',
      nav: {
        dashboard: 'لوحة القيادة',
        reception: 'الاستقبال والطوابير',
        patients: 'ملف المريض الموحد',
        doctor: 'مساحة عمل الطبيب',
        tenancy: 'المستشفيات والفروع',
        users: 'المستخدمون والنطاقات',
        roles: 'الأدوار ومصفوفة الصلاحيات',
        audit: 'سجل التدقيق المحصّن',
        security: 'الأمان والتحقق الثنائي',
      },
      actions: {
        signIn: 'تسجيل الدخول',
        signOut: 'تسجيل الخروج',
        create: 'إنشاء جديد',
        save: 'حفظ',
        verifyChain: 'التحقق من سلامة السلسلة',
        toggleTheme: 'تبديل المظهر',
        switchLang: 'English',
        enrollMfa: 'تفعيل التحقق الثنائي (TOTP)',
        confirmMfa: 'تأكيد الرمز وتفعيل MFA',
      },
      login: {
        title: 'بوابة العاملين بالمستشفى',
        subtitle: 'دخول مؤمّن بعزل كامل للبيانات وتحقق ثنائي',
        email: 'البريد الإلكتروني الوظيفي',
        password: 'كلمة المرور',
        mfaCode: 'رمز التحقق الثنائي (6 أرقام)',
        mfaPrompt: 'أدخل رمز تطبيق المصادقة لإتمام الدخول',
        demoHint: 'حسابات التطوير التجريبية (بيانات اصطناعية)',
      },
      dashboard: {
        title: 'نظرة تنفيذية — المرحلة الأولى (المنصة الأساسية)',
        activeOrg: 'المؤسسة النشطة',
        hospitalsCount: 'المستشفيات',
        usersCount: 'المستخدمون',
        rolesCount: 'الأدوار الديناميكية',
        auditIntegrity: 'سلامة سجل التدقيق',
        verified: 'سلسلة SHA-256 سليمة 100%',
        rlsStatus: 'عزل البيانات بين المستشفيات',
        rlsActive: 'PostgreSQL FORCE RLS مفعّل',
      },
      tenancy: {
        title: 'إدارة الهيكل التنظيمي (المستشفيات، الفروع، الأقسام)',
        addHospital: 'إضافة مستشفى جديد',
        addBranch: 'إضافة فرع',
        addDepartment: 'إضافة قسم',
        code: 'الكود',
        nameAr: 'الاسم بالعربية',
        nameEn: 'الاسم بالإنجليزية',
        currency: 'العملة',
        timezone: 'المنطقة الزمنية',
        deptType: 'نوع القسم',
      },
      users: {
        title: 'إدارة المستخدمين ونطاقات الصلاحيات',
        addUser: 'إنشاء مستخدم جديد',
        assignScope: 'إسناد دور ونطاق عمل',
        role: 'الدور',
        hospital: 'المستشفى (اختياري = الكل)',
        branch: 'الفرع (اختياري = الكل)',
        scopeLevel: 'مستوى النطاق',
      },
      roles: {
        title: 'محرك الصلاحيات الديناميكي (20 دوراً افتراضياً + أدوار مخصصة)',
        addRole: 'إنشاء دور مخصص',
        readOnly: 'للقراءة فقط',
        systemRole: 'دور نظامي',
        customRole: 'دور مخصص',
      },
      audit: {
        title: 'سجل التدقيق غير القابل للتعديل (Tamper-Evident Audit Log)',
        actor: 'المستخدم',
        domain: 'النطاق',
        action: 'الإجراء',
        resource: 'المورد',
        hash: 'بصمة SHA-256',
        time: 'التوقيت',
      },
      states: {
        loading: 'جارٍ تحميل البيانات...',
        empty: 'لا توجد سجلات لعرضها في النطاق الحالي.',
        forbidden: 'ليست لديك صلاحية للوصول إلى هذا المورد.',
      },
    },
  },
  en: {
    translation: {
      brand: 'System Management Care',
      brandSub: 'Multi-Hospital Enterprise HIS Platform',
      nav: {
        dashboard: 'Executive Dashboard',
        reception: 'Reception & Queues',
        patients: 'Unified Patient EMR',
        doctor: 'Doctor Workspace',
        tenancy: 'Hospitals & Branches',
        users: 'Users & Scopes',
        roles: 'Roles & Permission Matrix',
        audit: 'Immutable Audit Trail',
        security: 'Security & MFA',
      },
      actions: {
        signIn: 'Sign In',
        signOut: 'Sign Out',
        create: 'Create New',
        save: 'Save',
        verifyChain: 'Verify Hash Chain',
        toggleTheme: 'Toggle Theme',
        switchLang: 'العربية',
        enrollMfa: 'Enroll TOTP MFA',
        confirmMfa: 'Verify Code & Enable MFA',
      },
      login: {
        title: 'Hospital Staff Portal',
        subtitle: 'Tenant-isolated enterprise authentication with TOTP MFA',
        email: 'Work Email',
        password: 'Password',
        mfaCode: 'MFA Verification Code (6 digits)',
        mfaPrompt: 'Enter your authenticator app code to complete sign-in',
        demoHint: 'Synthetic Development Accounts (Non-PHI)',
      },
      dashboard: {
        title: 'Executive Overview — Phase 1 Core Platform',
        activeOrg: 'Active Organization',
        hospitalsCount: 'Hospitals',
        usersCount: 'Users',
        rolesCount: 'Dynamic Roles',
        auditIntegrity: 'Audit Trail Integrity',
        verified: 'SHA-256 Chain Verified',
        rlsStatus: 'Multi-Tenant Isolation',
        rlsActive: 'PostgreSQL FORCE RLS Active',
      },
      tenancy: {
        title: 'Organizational Hierarchy (Hospitals, Branches, Departments)',
        addHospital: 'Add New Hospital',
        addBranch: 'Add Branch',
        addDepartment: 'Add Department',
        code: 'Code',
        nameAr: 'Arabic Name',
        nameEn: 'English Name',
        currency: 'Currency',
        timezone: 'Timezone',
        deptType: 'Department Type',
      },
      users: {
        title: 'User Management & Scope Assignments',
        addUser: 'Create User',
        assignScope: 'Assign Role & Scope',
        role: 'Role',
        hospital: 'Hospital (Optional = All)',
        branch: 'Branch (Optional = All)',
        scopeLevel: 'Scope Level',
      },
      roles: {
        title: 'Dynamic RBAC Engine (20 System Roles + Custom Roles)',
        addRole: 'Create Custom Role',
        readOnly: 'Read-Only',
        systemRole: 'System Role',
        customRole: 'Custom Role',
      },
      audit: {
        title: 'Tamper-Evident Immutable Audit Log',
        actor: 'Actor',
        domain: 'Domain',
        action: 'Action',
        resource: 'Resource',
        hash: 'SHA-256 Hash',
        time: 'Timestamp',
      },
      states: {
        loading: 'Loading data...',
        empty: 'No records available in the active scope.',
        forbidden: 'You do not have permission to access this resource.',
      },
    },
  },
};

i18n.use(initReactI18next).init({
  resources,
  lng: 'ar',
  fallbackLng: 'en',
  interpolation: { escapeValue: false },
});

export function applyDocumentDirection(lang: string): void {
  const dir = lang === 'ar' ? 'rtl' : 'ltr';
  document.documentElement.lang = lang;
  document.documentElement.dir = dir;
}

applyDocumentDirection('ar');

export default i18n;
