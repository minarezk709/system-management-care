# TESTING_STRATEGY — Enterprise Clinical, Financial & Security Quality Gates

> **Rule:** لا يُعدّ أي Module مكتملاً بمجرد بناء واجهته. كل PR يجب أن يجتاز بوابات الاختبار الآلي في CI قبل المراجعة والدمج.

---

## 1. Comprehensive 11-Layer Testing Matrix

| # | Test Category | Tooling | Mandatory Coverage & What Is Verified |
| :-: | :--- | :--- | :--- |
| 1 | **Static Analysis & Arch Guards** | `PHPStan (Level 8)`, `Deptrac`, `Laravel Pint`, `ESLint`, `tsc --noEmit` | صفر أخطاء أنواع؛ منع استيراد Models عبر حدود الـ Modules؛ منع Business Logic في Controllers. |
| 2 | **Unit & Golden Clinical Tests** | `Pest PHP` | حالات مرجعية (Golden Vectors) لـ `NEWS2 Scale 1/2`, `ESI 1-5`, `qSOFA`, `CKD-EPI 2021`, `DDI/Allergy Fail-Closed`, `FEFO Batch Selector`, `Co-pay/Deductible Split`. |
| 3 | **Feature / API Workflow Tests** | `Pest PHP` + Real PostgreSQL Test DB | اختبار كل Endpoint (Happy Path + Validation Errors + Idempotency + Optimistic Lock Conflict `409`). |
| 4 | **Multi-Tenant Isolation Tests** | `Pest PHP` (Dedicated Suite) | محاولة مستخدم في Hospital A قراءة/تعديل/تصدير سجل في Hospital B عبر API وعبر Raw SQL ← يجب أن تفشل 100% بـ `403/404` وحظر PostgreSQL RLS. |
| 5 | **RBAC & Separation of Duties Tests** | `Pest PHP` | اختبار مصفوفة الأدوار الـ 20 + منع الطبيب من الفوترة + منع المحقق/المراقب (`Auditor`) من الكتابة + منع اعتماد خصم ذاتي + منع توقيع تقرير باسم طبيب آخر. |
| 6 | **Immutability & Audit Trail Tests** | `Pest PHP` | التحقق من فشل تعديل أو حذف ملاحظة طبية موقّعة أو قيد محاسبي مرحّل على مستوى التطبيق وقاعدة البيانات + التحقق من سلسلة Hash في `audit_logs`. |
| 7 | **Financial & Concurrency Tests** | `Pest PHP` + Parallel Workers | التحقق من `SUM(debit) == SUM(credit)` في كل قيد؛ منع الدفع المزدوج لنفس الفاتورة؛ منع حجز نفس السرير لمريضين في نفس اللحظة؛ منع خصم مخزون أقل من الصفر. |
| 8 | **Domain Integration Tests** | `Pest PHP` | التحقق من تدفق الـ Outbox Events بين الوحدات (`LabOrder` → `LIS Sample` + `Billing Charge` → `Invoice` → `GL Journal`). |
| 9 | **UI Component & RTL/a11y Tests** | `Vitest` + `Testing Library` + `axe-core` | اختبار النماذج، حالات Loading/Empty/Error، اتجاه `dir="rtl"` و`dir="ltr"`، والتباين اللوني ولوحة المفاتيح. |
| 10 | **E2E Hospital Scenarios** | `Playwright` | رحلات كاملة في المتصفح: (1) Tenant Admin Setup (2) OPD Reception → Doctor → Lab → Pharmacy → Cashier (3) ER Triage → IPD Bed → MAR → Discharge. |
| 11 | **Performance, Security & DR Tests** | `k6`, `OWASP ZAP`, `pg_restore` drill | استجابة API `P95 < 250ms` تحت 500 مستخدم متزامن؛ فحص ثغرات OWASP Top 10؛ اختبار استعادة Backup كامل والتحقق من `RPO/RTO`. |

---

## 2. Synthetic Data Policy

- يُمنع منعاً باتاً استخدام بيانات مرضى حقيقية (`Real PHI`) في بيئات التطوير أو الاختبار أو Staging.
- توفر قاعدة البيانات `Database/Seeders/SyntheticHospitalSeeder` يولّد مستشفيين وهميين (`Org Alpha - Shifa Cairo`, `Org Beta - Nile Alex`) بمرضى وأطباء ومخزون وفواتير اصطناعية واقعية لتشغيل اختبارات العزل وPlaywright E2E.

---

## 3. Definition of Done (DoD) Gate Per Module / Ticket

- [ ] مراجعة متطلبات العمل وحدود الـ Domain قبل الكود.
- [ ] Migrations + Foreign Keys + Indexes + PostgreSQL RLS Policy مضافة ومختبرة (`migrate:fresh`).
- [ ] Actions / Domain Services / Policies / Events مفصولة بدون منطق في Controllers.
- [ ] Audit Log & PHI Access Log مُفعّلان لكل إجراء حساس.
- [ ] Frontend مكتمل بـ Arabic RTL + English LTR + Dark/Light + Loading/Empty/Error states.
- [ ] Pest Tests (Unit + Feature + Tenant Isolation + RBAC) + Vitest/Playwright خضراء 100%.
- [ ] OpenAPI Spec ووثائق `docs/his-enterprise/` (بما فيها `IMPLEMENTATION_STATUS.md` و`CHANGELOG.md`) محدّثة.
- [ ] مراجعة PR من Claude (Architecture & Business Logic Review) بدون ملاحظات حرجة مفتوحة.
