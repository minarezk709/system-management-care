# PROJECT_MASTER_PLAN — Shifa Enterprise HIS / HMIS

> **Document Status:** Phase 0 — Architecture & Discovery Baseline (Awaiting Review & Approval)  
> **Product Positioning:** Commercial, Multi-Hospital, Multi-Branch Enterprise Hospital Information Management System (HMIS / HIS)  
> **Strategic Configuration (Recommended Baseline):** `Hybrid Deployment` + `Multi-Hospital / Multi-Branch` + `Full Accounting & General Ledger` + `Full EMR`  
> **Target Stack:** Laravel 12 (PHP 8.3+, Modular Monolith + DDD) · PostgreSQL 16 · Redis 7 · React + TypeScript + Tailwind CSS · Private S3-Compatible Storage · Docker

---

## 1. Executive Vision & Commercial Positioning

هذا المشروع ليس نظاماً تجريبياً ولا مجموعة شاشات CRUD لإدارة عيادة؛ بل هو **منصة إدارة مستشفيات تجارية (Enterprise HIS / HMIS)** مصممة لتنافس الأنظمة العالمية والإقليمية، وقابلة للبيع والتركيب والتشغيل لدى:

- **مستشفى منفرد (Single Hospital)** يعمل على سيرفر داخلي (On-Premise).
- **مجموعة طبية متعددة الفروع والتخصصات (Multi-Hospital / Multi-Branch Group)** تعمل على السحابة (Cloud) أو بنمط هجين (Hybrid).
- **مراكز متخصصة** (معامل، مراكز أشعة، جراحة يوم واحد، علاج طبيعي، رعاية مركزة).

### المبادئ الهندسية والطبية غير القابلة للتفاوض (Non-Negotiable Pillars)
1. **Deterministic-First Clinical Safety:** كل الحسابات الطبية الحرجة (تقييم الطوارئ `ESI`/`NEWS2`/`qSOFA`، تداخلات الأدوية، حسابات الجرعات الكلوية `CKD-EPI 2021`، التحقق من الحقوق الخمسة لإعطاء الدواء `5 Rights`، والتنبيهات الحرجة للمعمل) تعتمد على محركات حتمية قابلة للتدقيق 100% — وأي مساعد ذكاء اصطناعي يُستخدم كطبقة مساعدة اختيارية غير ملزمة.
2. **Strict Multi-Tenant Isolation:** عزل كامل لبيانات كل مؤسسة ومستشفى على مستوى التطبيق (Application Scopes) وقاعدة البيانات (PostgreSQL Row-Level Security).
3. **Immutable Clinical & Financial Truth:** لا يوجد حذف صامت (`DELETE`) ولا تعديل صامت (`UPDATE`) لأي سجل طبي معتمد أو قيد مالي مرحّل. التعديل الطبي يتم عبر `Amendment` موثق، والتصحيح المالي عبر `Credit Note` أو `Reversing Journal Entry`.
4. **Domain Separation:** شاشة الطبيب لا تحتوي منطق فوترة، وشاشة الفوترة لا تعدل في السجل الطبي؛ التواصل بين النطاقات يتم حصراً عبر `Domain Events` و`Service Contracts`.
5. **Preserve Existing Baseline:** النموذج الحالي الحي في مستودع `shifa-ai-hospital` (Express/React/Firebase على `https://shifa-hospital.cloud.run`) يظل محفوظاً دون مساس حتى يتم اعتماد قرار فصل المستودع (انظر `DECISIONS.md` — `ADR-001`).

---

## 2. Workspace Inspection & Baseline Assessment (Phase 0 Audit)

تم فحص بيئة العمل الحالية قبل إنشاء أو استبدال أي ملفات، والنتائج كالتالي:

| المكوّن | الحالة الحالية في بيئة العمل | التقييم والأثر المعماري |
| :--- | :--- | :--- |
| `/home/antigravity/minarezk709/ai-council` | مستودع نظام AI Council المستقل | **ممنوع الخلط تماماً** — يظل منفصلاً ويُستخدم فقط للمراجعة المعمارية عند الحاجة. |
| `/home/antigravity/minarezk709/shifa-ai-hospital` | MVP عامل (Node.js/Express 5 + React/Vite + Vanilla CSS + Firebase/Firestore) ومنشور على Cloud Run | **يُحفظ بالكامل دون كسر**. يمكن نقل قواعد المحركات الحتمية فيه (`NEWS2`, `ESI`, `qSOFA`, `BE-FAST`, `CKD-EPI 2021`, DDI/Allergy, Lab Critical Ranges) لاحقاً إلى PHP Domain Services داخل Laravel 12. |
| Toolchain (VM) | `PHP 8.3.6`, `Composer 2.11.2`, `Node v22.23.5`, `pnpm`, `bun`, `Docker 29.10.0`, `Docker Compose v5.8.0` | جاهز لتشغيل Laravel 12 + React + Docker. **ملاحظة بيئية:** إضافات `pdo_pgsql` و`redis` غير مثبتة على الـ Host مباشرة، لذا سيعتمد التطوير على Docker Compose (`php:8.3-fpm` مع `pdo_pgsql` + `pgsql` + `redis` + `PostgreSQL 16` + `Redis 7` + `MinIO`) لضمان تطابق 100% بين التطوير والإنتاج. |

---

## 3. Master Scope — 30 Business Domains (Mapped from 25 Functional Areas)

تم تفكيك النطاق الوظيفي إلى **30 نطاقاً (Bounded Contexts)** موزعة على 6 أعمدة تشغيلية لضمان عدم تضخم أي وحدة:

| Pillar | # | Domain (Bounded Context) | Phase | Priority |
| :--- | :---: | :--- | :---: | :---: |
| **A. Core Platform** | 01 | `Tenancy & Organization` (Org / Hospital / Branch / Dept / Facility) | Phase 1 | P0 |
| | 02 | `Identity & Access Control` (Auth, MFA, Dynamic RBAC, Scope Engine) | Phase 1 | P0 |
| | 03 | `Audit & Compliance` (Immutable Audit Log, Access Log, Consent) | Phase 1 | P0 |
| | 04 | `Document Management` (Private S3 Storage, Versioning, Signed URLs) | Phase 1 | P0 |
| | 05 | `Notification & Workflow Engine` (In-App, Email, SMS, WhatsApp, Push) | Phase 1 | P0 |
| **B. Patient & Clinical** | 06 | `Patient Management & MPI` (MRN, Duplicate Detection, Controlled Merge, QR) | Phase 2 | P0 |
| | 07 | `OPD & Scheduling` (Clinics, Doctor Rosters, Appointments, Walk-in, Queues) | Phase 2 | P0 |
| | 08 | `EMR & Clinical Documentation` (Encounters, SOAP, ICD-10, Allergies, Amendments) | Phase 2 | P0 |
| | 09 | `Order Management (CPOE)` (Unified Lab/Rad/Proc/Med Orders & Lifecycle) | Phase 2 | P0 |
| | 10 | `IPD & Bed Management` (Admissions, Wards/Rooms/Beds, Transfers, Discharge) | Phase 3 | P0 |
| | 11 | `Emergency Department (ER)` (Anonymous Intake, ESI/NEWS2 Triage, Trauma, Resus) | Phase 3 | P0 |
| | 12 | `Nursing & MAR` (Care Plans, 5-Rights MAR, Vitals, I/O, Fall/Braden, Handover) | Phase 3 | P0 |
| | 13 | `ICU & Critical Care` (Ventilator, Infusions, Continuous Monitoring, Scoring) | Phase 3 | P1 |
| | 14 | `Operation Theatre (OR)` (Scheduling, Anesthesia, WHO Checklist, Implants) | Phase 3 | P1 |
| **C. Diagnostics & Meds** | 15 | `Laboratory (LIS)` (Catalog, Barcodes, Samples, Analyzers, Verification, QC) | Phase 4 | P0 |
| | 16 | `Radiology (RIS)` (Orders, Scheduling, Prep, Worklist, Structured Reporting) | Phase 4 | P0 |
| | 17 | `PACS & DICOM Integration` (Modality Worklist, Study Linking, Viewer, Critical) | Phase 4 | P1 |
| | 18 | `Pharmacy Management` (Drug Master, DDI/Allergy, Dispensing, FEFO, Controlled) | Phase 5 | P0 |
| **D. Revenue & Finance** | 19 | `Billing & Revenue Cycle (RCM)` (Charge Master, Price Lists, Invoices, Cashier) | Phase 5 | P0 |
| | 20 | `Insurance & Claims` (Payers, Policies, Pre-Auth, Co-pay, Claims, Resubmission) | Phase 5 | P0 |
| | 21 | `Accounting & General Ledger` (COA, GL, Journal Entries, AR/AP, Trial Balance, FS) | Phase 5 | P0 |
| **E. Operations & People** | 22 | `Inventory & Supply Chain` (Items, Warehouses, Batches, Transfers, Stocktake) | Phase 6 | P1 |
| | 23 | `Procurement & Vendors` (RFQ, Quotations, Comparative, PO, GRN, Vendor Eval) | Phase 6 | P1 |
| | 24 | `HR & Workforce` (Employees, Contracts, Rosters, Attendance, Leave, Credentials) | Phase 6 | P1 |
| | 25 | `Payroll Engine` (Allowances, Deductions, Overtime, Loans, Cost Allocation) | Phase 6 | P1 |
| | 26 | `Support Clinical Services` (Ambulance, Physiotherapy/Rehab, Dietary/Nutrition) | Phase 6 | P2 |
| | 27 | `Asset & Biomedical Maintenance` (Equipment Register, PM/CM, Calibration, SLA) | Phase 6 | P2 |
| **F. Governance & Portal** | 28 | `Quality & Patient Safety` (Incidents, RCA, CAPA, Infection Control, Accreditation) | Phase 7 | P1 |
| | 29 | `BI & Report Engine` (Dynamic Report Builder, KPIs, Executive Dashboards, Export) | Phase 7 | P1 |
| | 30 | `Patient Portal & Interoperability` (Portal, FHIR R4, HL7 v2, Webhooks, Gateways) | Phase 7 | P1 |

---

## 4. Phased Delivery Roadmap & Stage Gates

لا يتم الانتقال من أي مرحلة إلى التالية إلا بعد استيفاء **Exit Gate** (اختبارات آلية ناجحة + مراجعة معمارية + تحديث الوثائق + صفر عيوب حرجة).

```mermaid
flowchart LR
    P0["Phase 0\nDiscovery & Architecture\n(Current Gate)"]
    P1["Phase 1\nCore Platform\nSprint 1-2"]
    P2["Phase 2\nPatient & OPD/EMR\nSprint 3-5"]
    P3["Phase 3\nIPD, ER, Nursing, ICU, OR\nSprint 6-9"]
    P4["Phase 4\nLIS, RIS & PACS\nSprint 10-12"]
    P5["Phase 5\nPharmacy, Billing,\nInsurance & GL\nSprint 13-17"]
    P6["Phase 6\nInventory, Procurement,\nHR, Payroll, Assets\nSprint 18-21"]
    P7["Phase 7\nQuality, BI, Portal,\nFHIR/HL7/Integrations\nSprint 22-25"]
    P8["Phase 8\nSecurity Audit, Load,\nDR, UAT & Go-Live\nSprint 26-28"]

    P0 --> P1 --> P2 --> P3 --> P4 --> P5 --> P6 --> P7 --> P8
```

### ملخص بوابات الخروج لكل مرحلة (Exit Gates)
- **Phase 0 (Current):** اعتماد الوثائق الـ 14 والـ 4 قرارات استراتيجية وخطة Sprint 1 من البشمهندس مينا وClaude قبل كتابة كود الإنتاج.
- **Phase 1 (Core Platform):** تسجيل الدخول مع MFA، إنشاء Organization → Hospital → Branch → Department، إنشاء مستخدم بدور ديناميكي وصلاحية مقيدة بالفرع/القسم، تسجيل Audit Log لكل عملية حساسة، و**اجتياز اختبار عزل البيانات بين مستشفيين (Tenant Isolation Test)** بنسبة 100%.
- **Phase 2 (Patient & OPD):** رحلة مريض خارجي كاملة من التسجيل (`MRN` + كشف التكرار + الدمج المتحكم به) ← الحجز والطابور ← العلامات الحيوية ← الكشف الطبي (`SOAP` + `ICD-10` + `Orders`) ← إغلاق الزيارة بتوقيع رقمي غير قابل للتعديل الصامت.
- **Phase 3 (Clinical Operations):** دخول طوارئ (بما فيها مريض مجهول الهوية) ← فرز `ESI/NEWS2` ← تحويل لـ IPD/ICU مع حجز سرير يمنع التخصيص المزدوج ← تنفيذ مهام التمريض و`MAR` ← عملية جراحية مع `WHO Safety Checklist` ← خروج وملخص خروج معتمد.
- **Phase 4 (Diagnostics):** دورة عينة معملية بالباركود مع فصل الإدخال عن اعتماد أخصائي الباثولوجي وتنبيه النتائج الحرجة + دورة أشعة `RIS` وربط `DICOM/PACS` وتقارير أولية ونهائية.
- **Phase 5 (Pharmacy & Finance):** صرف دوائي بـ `FEFO` وفحص الحساسية والتداخلات + فوترة آلية بقوائم أسعار وتأمين (`Pre-Auth`, `Co-pay`, `Deductible`) + قيود يومية آلية متوازنة في `General Ledger` + إغلاق خزينة ومطابقة.
- **Phase 6 (Operations & HR):** دورة مشتريات كاملة (`PR → RFQ → PO → GRN → Stock → AP`) + مخازن متعددة + صيانة معايرة الأجهزة الطبية + موارد بشرية ورواتب مع توزيع التكلفة على مراكز التكلفة + الخدمات المساندة (الإسعاف، العلاج الطبيعي، التغذية).
- **Phase 7 (BI, Quality & Interoperability):** محرك تقارير ديناميكي + لوحات تنفيذية + نظام الجودة وسلامة المرضى (`RCA/CAPA`) + بوابة المريض + محرك تكامل `HL7 v2 / FHIR R4 / DICOM / Webhooks` مع إعادة المحاولة والمراقبة.
- **Phase 8 (Production & Certification Readiness):** اختبار اختراق (Penetration Test)، اختبارات ضغط وأحمال، اختبارات Backup/Restore وDisaster Recovery (`RPO/RTO`)، قبول المستخدمين (`UAT`)، والتجهيز لمتطلبات حماية البيانات الصحية المصرية ومعايير الاعتماد (`GAHAR` / `HIPAA-aligned controls`).

---

## 5. Collaboration Governance (Antigravity + Claude + Git)

| الطرف | المسؤولية الصارمة |
| :--- | :--- |
| **Antigravity (Execution Team)** | تصميم وتنفيذ الـ Backend (Laravel 12) والـ Frontend (React/TS) وقاعدة البيانات والاختبارات والوثائق وDocker/CI. |
| **Claude (Architecture & Business Logic Reviewer)** | مراجعة الـ ADRs والـ ERD والـ Pull Requests واكتشاف ثغرات الـ Business Logic والـ Multi-Tenancy والقيود المحاسبية والطبية قبل الدمج. |
| **Git Workflow** | Trunk-based / Feature branches (`feat/S1-005-auth-mfa`, `arch/phase0-blueprint`). ممنوع الـ push المباشر إلى `main` بعد بدء التنفيذ. كل PR يمر بـ CI (Pint/PHPStan/Pest + ESLint/TSC/Playwright). |
| **Project Owner (Eng. Mina)** | اعتماد القرارات الاستراتيجية (ADR Sign-off)، تحديد الأولويات التجارية، والموافقة على الانتقال بين المراحل (Stage Gates). |

---

## 6. Documentation Registry (14 Mandatory Documents)

جميع الوثائق المرجعية موجودة في `docs/his-enterprise/` ويجب تحديثها مع كل PR يغيّر معمارية أو مخطط بيانات أو قاعدة عمل:

1. `PROJECT_MASTER_PLAN.md` (هذا الملف)
2. `ARCHITECTURE.md` — المعمارية التفصيلية، الطبقات الأربع، هيكل المجلدات، العزل، والأحداث
3. `DOMAIN_MODEL.md` — خريطة الـ 30 Domain، الـ Aggregates، الأحداث، وخريطة الاعتمادية
4. `DATABASE_DESIGN.md` — الـ ERD الكامل، تعريفات الجداول والأعمدة والقيود والفهارس
5. `PERMISSIONS_MATRIX.md` — الـ 20 دوراً، الصلاحيات الـ 12، محرك النطاق (Scope Engine)، وBreak-Glass
6. `BUSINESS_WORKFLOWS.md` — رحلة المريض الكاملة، دورة الأسرة/الأدوية/المعمل/الأشعة/العمليات، والدورة المالية والمحاسبية
7. `API_SPECIFICATION.md` — معايير REST + OpenAPI 3.1، الإصدارات، الأخطاء، Idempotency، والـ Webhooks
8. `UI_DESIGN_SYSTEM.md` — نظام التصميم Enterprise، RTL/LTR، الألوان، المكونات، والشاشات الخمس المحورية
9. `SECURITY_POLICY.md` — MFA، التشفير، RLS، تخزين الملفات، Audit Trail، والامتثال القانوني المصري
10. `TESTING_STRATEGY.md` — هرم الاختبارات (Unit/Feature/Integration/RBAC/Tenant/Financial/Clinical/E2E/Load)
11. `DEPLOYMENT_GUIDE.md` — Docker Compose، بيئات On-Premise / Cloud / Hybrid، النسخ الاحتياطي وDR
12. `DECISIONS.md` — سجل القرارات المعمارية (ADRs)، سجل المخاطر (Risk Register)، والقرارات المفتوحة
13. `PHASE_1_IMPLEMENTATION_PLAN.md` — خطة Sprint 1 وSprint 2 التنفيذية القابلة للتشغيل المستقل (S1-001 إلى S1-014)
14. `IMPLEMENTATION_STATUS.md` & `CHANGELOG.md` — تتبع حالة التنفيذ وسجل التغييرات
