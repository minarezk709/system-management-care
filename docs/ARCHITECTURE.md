# ARCHITECTURE — Shifa Enterprise HIS / HMIS

> **Architectural Style:** Modular Monolith + Domain-Driven Design (DDD) + Clean/Hexagonal Layering  
> **Runtime:** Laravel 12 (PHP 8.3+) · PostgreSQL 16 · Redis 7 · React 19 + TypeScript + Tailwind CSS · S3-Compatible Object Storage (MinIO / AWS S3 / GCS) · Docker

---

## 1. High-Level System Architecture

```mermaid
flowchart TB
    subgraph CLIENTS["Presentation Channels"]
        WEB["Hospital Staff SPA\n(React + TS + Tailwind RTL/LTR)"]
        PORTAL["Patient Portal & Mobile Web\n(React + PWA)"]
        EXT_SYS["External Systems\n(Analyzers, PACS, Payers, Gateways)"]
    end

    subgraph EDGE["Edge & Transport Layer"]
        NGINX["Reverse Proxy / TLS 1.3\nRate Limiting + WAF Rules"]
        WS["Realtime Server\n(Laravel Reverb / WebSockets)"]
    end

    subgraph APP["Laravel 12 Modular Monolith"]
        GW["API v1 Router\nAuth / MFA / Tenant Middleware"]
        SHARED["Shared Kernel\n(ValueObjects, Outbox, Audit, Money, IDs)"]
        subgraph MODULES["30 Strict Bounded Context Modules"]
            M_CORE["Core: Tenancy, Identity, Audit, Docs, Notify"]
            M_CLIN["Clinical: Patient, OPD, EMR, CPOE, IPD, ER, Nursing, ICU, OR"]
            M_DIAG["Diagnostics & Meds: LIS, RIS, PACS, Pharmacy"]
            M_FIN["Revenue & Finance: Billing, Insurance, Accounting GL"]
            M_OPS["Operations: Inventory, Procurement, HR, Payroll, Support, Assets"]
            M_GOV["Governance: Quality, BI/Reports, Portal, Integration"]
        end
        BUS["In-Process Domain Event Bus\n+ Transactional Outbox"]
    end

    subgraph INFRA["Data & Async Infrastructure"]
        PG[("PostgreSQL 16\nRLS + Partitioned Logs")]
        REDIS[("Redis 7\nCache, Sessions, Locks, Queues")]
        WORKERS["Laravel Queue Workers\n(Horizon: critical, clinical, billing, integration, default)"]
        S3[("Private Object Storage\n(MinIO On-Prem / S3 Cloud)")]
        PACS_SRV["Orthanc / External PACS\n(DICOMweb / C-STORE)"]
    end

    WEB --> NGINX
    PORTAL --> NGINX
    EXT_SYS --> NGINX
    WEB <--> WS
    NGINX --> GW
    GW --> SHARED
    GW --> MODULES
    MODULES --> BUS
    BUS --> PG
    MODULES --> PG
    MODULES --> REDIS
    MODULES --> S3
    WORKERS --> REDIS
    WORKERS --> PG
    WORKERS --> WS
    WORKERS --> EXT_SYS
    M_DIAG <--> PACS_SRV
```

---

## 2. Four-Layer Clean Architecture Inside Every Module

كل Module من الـ 30 وحدة يلتزم بفصل صارم إلى 4 طبقات؛ **ممنوع** استدعاء طبقة عليا من طبقة دنيا، و**ممنوع** وضع Business Logic في Controllers أو FormRequests أو Eloquent Models.

```mermaid
flowchart TB
    P["1. Presentation Layer\nControllers, FormRequests, API Resources, Routes, Policies"]
    A["2. Application Layer\nActions / Command Handlers, Query Services, DTOs, Transaction Boundaries"]
    D["3. Domain Layer\nEntities / Aggregates, Value Objects, Domain Services, Domain Events, State Machines, Repository Interfaces"]
    I["4. Infrastructure Layer\nEloquent Models, Migrations, Repository Implementations, External Gateways, Listeners, Jobs"]

    P --> A
    A --> D
    I --> D
    A -. "via Interfaces" .-> I
```

### القواعد الإجبارية للطبقات (Enforced via PHPStan / Deptrac in CI)
1. **Controllers are thin (< 25 lines per action):** تستقبل `FormRequest` (Validation + Authorization)، تحوّله إلى `DTO`، تستدعي `Action` أو `Query`، وترجع `JsonResource`.
2. **One Use Case = One Action Class:** مثال: `AdmitPatientAction`, `DispenseMedicationAction`, `PostJournalEntryAction`. كل Action يفتح `DB::transaction()` للعمليات الحرجة، يطلق `Domain Events` بعد نجاح الـ Commit (أو عبر `Outbox` داخل نفس الـ Transaction).
3. **Cross-Module Isolation Rules:**
   - **ممنوع** أن يستورد Module أ نموذج Eloquent Model من Module ب مباشرة (`use App\Modules\Billing\Infrastructure\Models\Invoice` داخل `EMR` ← مرفوض في CI).
   - **القراءة بين الوحدات:** تتم فقط عبر واجهات عامة (`Contracts/Queries`, مثل `PatientLookupContract::findSummaryById()`).
   - **الكتابة / التأثير الجانبي بين الوحدات:** تتم عبر `Domain Events` (مثل `LabOrderCreated` → يستمع له `Billing` لإنشاء `PendingCharge` و`LIS` لإنشاء `SampleRequest`).
4. **No Giant Models:** الـ Eloquent Models تعيش في `Infrastructure/Models` ومسؤوليتها فقط الـ Mapping والعلاقات والـ Scopes، بينما القواعد الطبية والمالية تعيش في `Domain/Services` و`Application/Actions`.

---

## 3. Multi-Tenancy & Data Isolation Architecture

النظام يدعم التسلسل الهرمي المؤسسي الكامل:
`Organization` (المجموعة الطبية / العميل) → `Hospital` (المستشفى) → `Branch` (الفرع) → `Department` (القسم) → `Facility / Unit` (وحدة/عنبر/عيادة/غرفة).

### استراتيجية العزل الدفاعي متعدد الطبقات (Defense-in-Depth Isolation)
1. **Layer 1 — Tenant Resolution Middleware:** يحدد `TenantContext` (`organization_id`, `hospital_id`, `branch_id`) من JWT/Session Claims الموقّعة + رأس السياق `X-Hospital-Id` و`X-Branch-Id` بعد التحقق من انتماء المستخدم لها في `user_scopes`.
2. **Layer 2 — Application Global Scope:** كل جدول تشغيلي يحمل `organization_id` و`hospital_id` ويطبق `BelongsToTenant` Trait مع Global Scope إلزامي يمنع أي استعلام غير مقيّد بالتينانت.
3. **Layer 3 — PostgreSQL Row-Level Security (RLS):**
   - في بداية كل Request وQueue Job، يقوم اتصال PostgreSQL بتنفيذ:
     ```sql
     SELECT set_config('app.current_organization_id', $orgId, true);
     SELECT set_config('app.current_hospital_id', $hospitalId, true);
     SELECT set_config('app.bypass_rls', 'off', true);
     ```
   - كل جدول يحتوي بيانات مرضى أو ماليات يطبق `ENABLE ROW LEVEL SECURITY` و`FORCE ROW LEVEL SECURITY` بسياسة تمنع قراءة أو كتابة أي صف لا يطابق `current_setting('app.current_organization_id')`.
   - حتى لو أخطأ مطور ونسي Scope في استعلام SQL خام (`DB::select`), **PostgreSQL نفسه يرفض تسريب البيانات**.
4. **Layer 4 — Dedicated Deployment Option (Single-Tenant Silo):** للعملاء الكبار أو المستشفيات On-Premise، نفس الكود يعمل دون تعديل بقاعدة بيانات منفصلة لكل عميل مع `organization` واحدة أو متعددة.

---

## 4. Transactional Outbox & Domain Events Pattern

لضمان عدم ضياع أي فاتورة أو إشعار حرج أو رسالة `HL7/FHIR` إذا تعطل Redis أو الشبكة:
1. داخل نفس `DB::transaction()` الخاصة بالعملية الطبية/المالية، يتم إدراج الحدث في جدول `outbox_events` (`id`, `organization_id`, `event_type`, `aggregate_type`, `aggregate_id`, `payload`, `occurred_at`, `published_at`).
2. يقوم `OutboxRelayWorker` بقراءة الأحداث غير المنشورة بـ `FOR UPDATE SKIP LOCKED` ودفعها إلى قنوات Laravel Queues (Redis) المصنّفة بالأولوية:
   - `q:critical` — تنبيهات النتائج الحرجة للمعمل والأشعة، حالات الطوارئ، وتنبيهات الدواء (`< 1s SLA`).
   - `q:clinical` — إنشاء العينات، إشعارات التمريض، تحديث الطوابير.
   - `q:finance` — إنشاء المطالبات المالية (`Charge Capture`)، ترحيل قيود اليومية.
   - `q:integration` — رسائل `HL7 v2`, `FHIR R4`, `DICOM`, `SMS/WhatsApp`, `Webhooks` مع Exponential Backoff وDead Letter Queue (`DLQ`).
   - `q:reports` — توليد تقارير BI وملفات PDF/Excel الثقيلة.

---

## 5. Hybrid Deployment Architecture (On-Premise / Cloud / Hybrid)

| نمط التشغيل | البنية المستهدفة | حالات الاستخدام |
| :--- | :--- | :--- |
| **On-Premise** | Docker Compose / K3s على سيرفر محلي داخل المستشفى (PostgreSQL + Redis + MinIO + Orthanc PACS + Laravel + Nginx) | مستشفيات تطلب بقاء بيانات المرضى محلياً 100% أو ذات اتصال إنترنت غير مستقر. |
| **Cloud SaaS** | Kubernetes / Managed Containers + Managed PostgreSQL + Managed Redis + S3 + CDN | مجموعات طبية متعددة الفروع تريد إدارة مركزية وتحديثات فورية. |
| **Hybrid** | On-Premise Edge Node للعمليات الحرجة داخل المستشفى (ER/IPD/OR/PACS) + مزامنة آمنة مشفرة (Outbox Sync / API) مع Central Cloud Portal (BI المركزي + Patient Portal + Group Billing) | مستشفيات كبرى تريد صفر توقف عند انقطاع الإنترنت مع بوابة مريض وتقارير مركزية على السحابة. |

---

## 6. Initial Project Folder Structure (Laravel 12 Modular Monolith + React TS)

```text
shifa-his-enterprise/
├── backend/                                 # Laravel 12 API & Modular Monolith
│   ├── app/
│   │   ├── Shared/                          # Shared Kernel (Zero Business Domain Coupling)
│   │   │   ├── Domain/
│   │   │   │   ├── ValueObjects/            # Money, TenantId, Mrn, DateRange, PhoneNumber
│   │   │   │   ├── Events/                  # DomainEvent interface, OutboxPayload
│   │   │   │   └── Exceptions/              # DomainException, ConcurrencyException, PolicyViolation
│   │   │   ├── Infrastructure/
│   │   │   │   ├── Tenancy/                 # TenantContext, SetPostgresRlsMiddleware, BelongsToTenant
│   │   │   │   ├── Outbox/                  # OutboxEvent model, OutboxRelayCommand
│   │   │   │   └── Persistence/             # BaseRepository, OptimisticLockingTrait
│   │   │   └── Presentation/
│   │   │       └── Http/                    # ApiResponse envelope, PaginationResource
│   │   └── Modules/                         # 30 Strict Bounded Context Modules
│   │       ├── Tenancy/                     # Phase 1
│   │       │   ├── Domain/                  # Entities, Events, Contracts
│   │       │   ├── Application/             # Actions, DTOs, Queries
│   │       │   ├── Infrastructure/          # Models, Migrations, Repositories, Seeders
│   │       │   ├── Presentation/            # Controllers, Requests, Resources, Routes, Policies
│   │       │   └── Tests/                   # Unit, Feature, Isolation tests
│   │       ├── Identity/                    # Phase 1 (Auth, MFA, Dynamic RBAC, Scopes)
│   │       ├── Audit/                       # Phase 1 (Immutable Audit + Access Logs)
│   │       ├── Documents/                   # Phase 1 (Private S3 + Signed URLs + Antivirus hook)
│   │       ├── Notifications/               # Phase 1 (In-App, Email, SMS, WhatsApp, Push)
│   │       ├── Patient/                     # Phase 2 (MPI, MRN, Duplicate Detection, Merge)
│   │       ├── Opd/                         # Phase 2 (Clinics, Appointments, Queues)
│   │       ├── Emr/                         # Phase 2 (Encounters, Notes, ICD-10, Amendments)
│   │       ├── Orders/                      # Phase 2 (CPOE Unified Order Lifecycle)
│   │       ├── Ipd/                         # Phase 3 (Admissions, Wards, Rooms, Beds)
│   │       ├── Emergency/                   # Phase 3 (ER Intake, ESI/NEWS2, Trauma)
│   │       ├── Nursing/                     # Phase 3 (MAR, Care Plans, Vitals, Handover)
│   │       ├── Icu/                         # Phase 3 (Ventilator, Infusions, ICU Charts)
│   │       ├── Surgery/                     # Phase 3 (OR Schedule, Anesthesia, WHO Checklist)
│   │       ├── Laboratory/                  # Phase 4 (LIS, Samples, Analyzers, Verification)
│   │       ├── Radiology/                   # Phase 4 (RIS, Worklist, Structured Reports)
│   │       ├── Pacs/                        # Phase 4 (DICOMweb, Orthanc Connector)
│   │       ├── Pharmacy/                    # Phase 5 (Drug Master, DDI/Allergy, FEFO, Dispensing)
│   │       ├── Billing/                     # Phase 5 (Charge Master, Price Lists, Invoices, Cashier)
│   │       ├── Insurance/                   # Phase 5 (Payers, Policies, Pre-Auth, Claims)
│   │       ├── Accounting/                  # Phase 5 (COA, GL, Journal Entries, AR/AP, Closing)
│   │       ├── Inventory/                   # Phase 6 (Items, Warehouses, Batches, Transfers)
│   │       ├── Procurement/                 # Phase 6 (Vendors, RFQ, PO, GRN)
│   │       ├── Hr/                          # Phase 6 (Employees, Rosters, Attendance, Credentials)
│   │       ├── Payroll/                     # Phase 6 (Payroll Engine, Cost Allocation)
│   │       ├── SupportClinical/             # Phase 6 (Ambulance, Rehab/Physio, Dietary)
│   │       ├── Assets/                      # Phase 6 (Biomedical Equipment, PM/CM, Calibration)
│   │       ├── Quality/                     # Phase 7 (Incidents, RCA, CAPA, Infection Control)
│   │       ├── Reporting/                   # Phase 7 (Dynamic Report Engine, BI Dashboards)
│   │       └── Interoperability/            # Phase 7 (Patient Portal, HL7 v2, FHIR R4, Webhooks)
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   │   ├── migrations/                      # Core shared migrations (outbox, failed_jobs, sessions)
│   │   └── seeders/                         # System baseline roles/permissions + synthetic dev seeder
│   ├── routes/
│   │   └── api_v1.php                       # Registers module route files under /api/v1
│   ├── tests/
│   │   ├── Architecture/                    # Pest Arch tests (enforcing module boundaries)
│   │   └── Integration/                     # Cross-module end-to-end tests
│   ├── composer.json
│   ├── phpstan.neon                         # Level 8 static analysis
│   └── deptrac.yaml                         # Domain boundary enforcement
├── frontend/                                # React + TypeScript + Tailwind CSS Enterprise SPA
│   ├── src/
│   │   ├── app/                             # Router, Providers (Auth, Tenant, Theme, i18n, Query)
│   │   ├── shared/
│   │   │   ├── api/                         # Typed Axios/Fetch client + OpenAPI generated types
│   │   │   ├── components/                  # Enterprise UI Kit (DataTable, Drawer, Modal, Form, Badge)
│   │   │   ├── hooks/                       # usePermission, useTenantScope, useKeyboardShortcuts
│   │   │   ├── i18n/                        # ar.json (RTL) + en.json (LTR) + BiDi utilities
│   │   │   └── tokens/                      # Tailwind CSS theme tokens (Light/Dark + Clinical Severity)
│   │   ├── layouts/                         # EnterpriseShell (Dynamic RBAC Sidebar, Topbar, Global Search)
│   │   └── modules/                         # Mirrors backend modules (lazy-loaded routes)
│   │       ├── auth/
│   │       ├── admin/
│   │       ├── dashboard/
│   │       ├── patients/
│   │       ├── reception/
│   │       ├── doctor-workspace/
│   │       ├── nursing-workspace/
│   │       ├── opd/ ipd/ er/ or/ icu/
│   │       ├── lis/ ris/ pharmacy/
│   │       ├── billing/ insurance/ accounting/
│   │       ├── inventory/ procurement/ hr/ payroll/
│   │       ├── quality/ reports/ portal/
│   ├── e2e/                                 # Playwright end-to-end hospital scenarios
│   ├── package.json
│   └── tailwind.config.ts
├── docker/
│   ├── php/Dockerfile                       # PHP 8.3-FPM + pdo_pgsql + redis + intl + bcmath + opcache
│   ├── nginx/default.conf                   # TLS, gzip, SPA fallback, security headers
│   ├── postgres/init.sql                    # Extensions (pgcrypto, pg_trgm, btree_gist) + app role
│   └── minio/                               # Private bucket bootstrap
├── docs/                                    # The 14 Mandatory Architecture & Engineering Docs
├── .github/workflows/                       # CI (PHPStan, Deptrac, Pest, ESLint, TSC, Playwright)
├── docker-compose.yml                       # Local & On-Premise full stack
└── Makefile                                 # Developer shortcuts (make up, make test, make lint)
```

---

## 7. Cross-Cutting Technical Standards

- **Public vs Internal IDs:** كل جدول يستخدم `id BIGSERIAL PRIMARY KEY` للفهارس والربط السريع داخلياً + `public_id UUID UNIQUE NOT NULL` (UUIDv7 مرتب زمنياً) للتعامل عبر الـ API وروابط الواجهة لمنع Enumeration Attacks.
- **Optimistic Concurrency Control:** السجلات الحساسة (حجز الأسرة، الفواتير، المخزون، تقييمات التمريض) تستخدم عمود `version INTEGER DEFAULT 1` أو قفل صف `SELECT ... FOR UPDATE` لمنع Race Conditions.
- **Money Representation:** استخدام Value Object `Money(amount_minor / numeric(14,4), currency_code)` دائماً؛ **ممنوع منعاً باتاً** استخدام `float` أو `double` في أي عملية حسابية مالية أو دوائية.
- **Timezones:** تخزين كافة التواريخ بـ `TIMESTAMPTZ` (UTC) في PostgreSQL، مع حفظ `timezone` لكل `Branch` (افتراضياً `Africa/Cairo`) والتحويل في طبقة العرض والتقارير.
- **Idempotency:** جميع نقاط النهاية الحساسة (الدفعات المالية، صرف الدواء، إنشاء الفاتورة، استقبال Webhook/HL7) تدعم `Idempotency-Key` لتفادي التكرار عند انقطاع الشبكة.
