# PHASE_1_IMPLEMENTATION_PLAN — Core Platform (Executable Sprint 1 & Sprint 2 Plan)

> **Pre-Condition:** يتوقف التنفيذ حتى اعتماد بوابة `Phase 0` وقرارات `CFG-01` إلى `CFG-05` من البشمهندس مينا ومراجعة Claude المعمارية.  
> **Exit Gate (Sprint 1):** تسجيل الدخول مع MFA ← إنشاء Organization ومستشفى وفرع وقسم ← إنشاء مستخدم بدور وصلاحية مقيدة بالفرع/القسم ← تسجيل الدخول بهذه الصلاحيات ← إثبات عزل البيانات 100% بين مستشفيين عبر API وعبر PostgreSQL RLS + تسجيل كامل في `audit_logs`.

---

## 1. Sprint 1 — Foundation (`S1-001` → `S1-014`)

كل تذكرة تُنفّذ على Feature Branch مستقل (`feat/S1-XXX-slug`) وتخضع لاختبارات آلية ومراجعة PR قبل الدمج في `main`.

| Ticket | Title | Dependencies | Concrete Technical Deliverables | Verification / Acceptance Criteria |
| :---: | :--- | :---: | :--- | :--- |
| **S1-001** | **Project Setup & Docker Stack** | Approved `CFG-05` | إنشاء هيكل المستودع، `docker-compose.yml` (`php:8.3-fpm`, `nginx`, `postgres:16`, `redis:7`, `minio`, `frontend`, `mailpit`), `Makefile`, `.env.example`, `docker/postgres/init.sql` (`pgcrypto`, `pg_trgm`, `btree_gist`). | `make up` يشغّل جميع الخدمات بحالة `healthy` مع صفر أخطاء. |
| **S1-002** | **Laravel 12 Modular Architecture** | `S1-001` | تنصيب Laravel 12، إعداد `app/Shared/` (ValueObjects: `Money`, `TenantId`; `ApiResponse`; `OutboxEvent`) و`app/Modules/` Auto-loading + `phpstan.neon` (Level 8) + `deptrac.yaml` + `Pest Arch Tests`. | `composer test:arch` و`phpstan` ناجحان؛ أي استيراد مخالف بين وحدتين يفشل CI فوراً. |
| **S1-003** | **React + TypeScript + Tailwind Frontend** | `S1-001` | تهيئة Vite + React 19 + TS Strict + Tailwind CSS v4 + TanStack Query + React Router + Axios API client + i18next. | `npm run typecheck && npm run build` ناجحان. |
| **S1-004** | **PostgreSQL Configuration & RLS Foundation** | `S1-002` | ربط Laravel بـ PostgreSQL 16 (حساب تطبيق غير Superuser حتى تُفرض `FORCE RLS`), إنشاء `TenantContext`, `SetPostgresRlsMiddleware`, Trait `BelongsToTenant`, وجدول `outbox_events`. | اختبار وحدة يثبت رفض PostgreSQL قراءة صف من `org_2` عند ضبط سياق `org_1` حتى في Raw SQL. |
| **S1-005** | **Authentication, Sessions & MFA** | `S1-004` | Module `Identity`: `users`, `user_sessions`, `login_attempts`, `mfa_recovery_codes`; Laravel Sanctum + Argon2id + TOTP MFA + Rate Limiting + Session Timeout + Remote Session Revoke + شاشات Login / MFA Setup / Active Sessions. | Login + MFA + Lockout بعد 5 محاولات فاشلة + Session Revoke مختبرة بـ Pest وPlaywright. |
| **S1-006** | **Organization & Hospital Management** | `S1-004`, `S1-005` | Module `Tenancy`: Migrations + Actions + Policies + API `/api/v1/organizations` و`/hospitals` + شاشات CRUD وإدارة إعدادات المؤسسة (العملة، وضع التشغيل، اللغات). | إنشاء مؤسستين ومستشفيين وعزل كل منهما تماماً. |
| **S1-007** | **Branch, Department & Facility Hierarchy** | `S1-006` | `branches`, `departments`, `facilities` مع `timezone` لكل فرع + محوّل المستشفى/الفرع في الشريط العلوي (`X-Hospital-Id`, `X-Branch-Id`). | لا يمكن لمستخدم اختيار فرع غير مسند له في نطاقه (يرجع `403`). |
| **S1-008** | **User Management** | `S1-007` | إدارة المستخدمين داخل المؤسسة (Create/Invite, Suspend, Force Password Reset, Reset MFA, Assign Hospital/Branch/Department Scopes) + واجهة جدول متقدمة. | مدير مستشفى A لا يرى ولا يعدل مستخدمي مستشفى B. |
| **S1-009** | **Dynamic Role & Permission Engine** | `S1-008` | جداول `roles`, `permissions`, `role_permissions`, `user_role_scopes`, `break_glass_sessions`; Seeder للأدوار الـ 20 والأفعال الـ 12؛ `PermissionEvaluator` مع Redis Cache وإبطال فوري؛ واجهة مصفوفة الصلاحيات (`Permission Matrix UI`). | إنشاء دور مخصص بصلاحية محددة لفرع واحد ← تسجيل الدخول به ← تحقق من إخفاء الشاشات غير المصرح بها ورفض API بـ `403`. |
| **S1-010** | **Immutable Audit & PHI Access Logging** | `S1-009` | Module `Audit`: جدول `audit_logs` (Partitioned شهرياً + `prev_hash`/`row_hash` Tamper-Evident Chain + `REVOKE UPDATE, DELETE`) + Middleware/Subscriber آلي يسجّل كل Mutation وLogin وPermission Change + واجهة `Audit Viewer` (Read-Only) للـ Auditor وAdmin. | اختبار يؤكد فشل `UPDATE/DELETE` على `audit_logs` وصحة التحقق من سلسلة الـ Hash. |
| **S1-011** | **Arabic RTL & English LTR Infrastructure** | `S1-003` | ملفات ترجمة `ar.json` / `en.json`، تبديل فوري لـ `<html dir="rtl|ltr" lang="ar|en">`, قواعد ESLint/Stylelint تمنع directional classes غير المنطقية، ومكوّن `<Bdi>` لعزل الأكواد والأرقام. | اختبار بصري وPlaywright على اللغتين بدون كسر محاذاة أو تداخل نصوص. |
| **S1-012** | **Enterprise Design System & Shell** | `S1-011`, `S1-009` | بناء `EnterpriseShell` (Dynamic RBAC Sidebar + Topbar + Global Search `Ctrl+K` + Theme Toggle Light/Dark), `ClinicalDataTable`, `Modal`, `Drawer`, `Form Controls`, `Toast`, `Skeleton/Empty/Error States`. | تطابق 100% مع `UI_DESIGN_SYSTEM.md` وتباين WCAG AA. |
| **S1-013** | **Automated Testing Suite (Sprint 1 Gate)** | `S1-010`, `S1-012` | `SyntheticHospitalSeeder` (Org Alpha + Org Beta) + حزمة اختبارات `TenantIsolationTest` + `RbacPermissionTest` + `AuditImmutabilityTest` + سيناريو Playwright E2E كامل للـ Sprint 1 Exit Gate. | 100% Pass لجميع الاختبارات بدون skips. |
| **S1-014** | **CI/CD Foundation** | `S1-013` | `.github/workflows/ci.yml` (`gitleaks`, `pint`, `phpstan`, `deptrac`, `pest` على Postgres 16/Redis 7، `eslint`, `tsc`, `vitest`, `playwright`) + Branch Protection rules على `main`. | PR تجريبي يمر بكل فحوصات CI ويمنع الدمج عند أي فشل. |

---

## 2. Sprint 2 — Remaining Phase 1 Platform Services (`S2-001` → `S2-005`)

لإغلاق `Phase 1` بالكامل قبل الدخول في `Phase 2 (Patient & OPD)`:

| Ticket | Deliverable | Core Capabilities |
| :---: | :--- | :--- |
| **S2-001** | **Document Management Module (`Documents`)** | رفع خاص إلى MinIO/S3، التحقق من MIME/Magic Bytes، Versioning، `document_access_logs`، وإصدار Short-Lived Signed URLs (`<= 60s`). |
| **S2-002** | **Notification Engine (`Notifications`)** | `notification_templates` (AR/EN)، مركز إشعارات لحظي عبر Laravel Reverb (In-App) + Email (Mailpit/SMTP) + Interfaces جاهزة لـ SMS/WhatsApp/Push مع سجل تسليم وإعادة محاولة. |
| **S2-003** | **Tenant Settings & Numbering Engine** | إعدادات ديناميكية لكل مستشفى/فرع (حدود الخصم، مهلة الجلسة، سياسة التوقيع، سلاسل الترقيم المتسلسلة الخالية من الثغرات `MRN`, `INV`, `ENC`). |
| **S2-004** | **System Health & Observability** | `/api/v1/health/live`, `/api/v1/health/ready` (فحص Postgres, Redis, MinIO, Queue lag), Structured JSON Logs مع `request_id`, ولوحة `System Health` في الإدارة. |
| **S2-005** | **Phase 1 Exit Gate Audit & Sign-Off** | مراجعة أمنية ومعمارية مع Claude، تحديث `IMPLEMENTATION_STATUS.md` و`CHANGELOG.md`، وإغلاق المرحلة الأولى رسمياً. |
