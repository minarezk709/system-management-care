# DECISIONS — Architecture Decision Records (ADRs), Risk Register & Open Decisions

> **Rule:** لا يتم اختراع قواعد طبية أو مالية ناقصة. أي قرار غير محسوم يُسجّل هنا صراحةً كـ `OPEN DECISION` ليتم اعتماده قبل التنفيذ.

---

## 1. Strategic Configuration Decisions (Requires Sign-Off)

| # | Decision Area | Options | Recommended Baseline | Status |
| :---: | :--- | :--- | :--- | :---: |
| **CFG-01** | **Deployment Mode** | On-Premise / Cloud / Hybrid | **Hybrid** (On-Premise Docker/K3s Ready + Cloud Multi-Tenant Ready) | **Approved (2026-12-30)** |
| **CFG-02** | **Customer Scope** | Single Hospital / Multi-Hospital & Multi-Branch | **Multi-Hospital / Multi-Branch** (Commercial SaaS + Silo support) | **Approved (2026-12-30)** |
| **CFG-03** | **Financial Scope** | Billing Only / Full Accounting + Billing + GL | **Full Accounting + Billing + General Ledger** | **Approved (2026-12-30)** |
| **CFG-04** | **Clinical Scope** | Basic Medical Records / Full EMR | **Full EMR** (SOAP, Problem List, Allergies, Amendments, CDSS) | **Approved (2026-12-30)** |
| **CFG-05** | **Repository Strategy** | Separate commercial repository | **`minarezk709/system-management-care`** (independent from `shifa-ai-hospital` and `ai-council`) | **Approved (2026-12-30)** |
| **CFG-06** | **Currency & MRN Scope** | Default currency + MRN scope | Default **`EGP`** with Multi-Currency (`SAR`, `AED`, `USD`) + Organization-wide unique **`MRN`** | **Approved (2026-12-30)** |

---

## 2. Architecture Decision Records (ADRs)

### ADR-001: Modular Monolith + DDD Over Day-1 Microservices
- **Status:** Proposed (Aligned with Master Blueprint)
- **Context:** نظام المستشفيات يحتوي 30 نطاقاً مترابطاً بشدة بمعاملات مالية وطبية (`ACID Transactions`). بدء المشروع بـ Microservices سيضاعف تكلفة التشغيل، ويجعل `Distributed Transactions` (مثل صرف دواء + خصم مخزون + قيد محاسبي) كابوساً تشغيلياً، خصوصاً في بيئات On-Premise.
- **Decision:** بناء **Modular Monolith** بـ Laravel 12 مع حدود صارمة تُفرض آلياً بـ `Deptrac` و`Pest Architecture Tests` + `Transactional Outbox`.
- **Consequences:** سرعة تطوير عالية، معاملات PostgreSQL ذرية (Atomic)، سهولة النشر On-Premise، وإمكانية استخراج أي وحدة لاحقاً (مثل `PACS` أو `BI` أو `Integration Engine`) كخدمة مستقلة بدون إعادة كتابة الـ Domain Logic.

### ADR-002: PostgreSQL Row-Level Security (RLS) + Application Scopes for Multi-Tenancy
- **Status:** Proposed
- **Context:** تسريب سجل مريض واحد بين مستشفيين يمثل كارثة قانونية وطبية وتجارية.
- **Decision:** تطبيق عزل مزدوج: Application Global Scopes (`BelongsToTenant`) + PostgreSQL `FORCE ROW LEVEL SECURITY` مضبوط بـ `set_config('app.current_organization_id', ..., true)` داخل Transaction/Request middleware، مع التحقق من ذلك في اختبارات آلية إلزامية في كل PR.
- **Consequences:** حماية على مستوى محرك قاعدة البيانات حتى ضد الاستعلامات الخام وأخطاء المطورين.

### ADR-003: Internal `BIGSERIAL` PK + External `UUIDv7` Public Identifier
- **Status:** Proposed
- **Context:** مفاتيح `BIGINT` أسرع وأصغر بكثير في الـ Foreign Keys والـ Indexes لقاعدة بيانات ضخمة (ملايين القيود والتحاليل)، بينما كشف أرقام متسلسلة في API يعرض النظام لـ IDOR/Enumeration.
- **Decision:** استخدام `id BIGSERIAL PRIMARY KEY` داخلياً و`public_id UUID UNIQUE` (UUIDv7) كمعرّف خارجي في كل API ورابط.

### ADR-004: Strict Immutability for Signed Clinical Records & Posted Financial Entries
- **Status:** Proposed
- **Context:** المتطلبات الطبية (GAHAR / Medicolegal) والمحاسبية تمنع الحذف الصامت أو التعديل الخفي بعد الاعتماد.
- **Decision:**
  - السجل الطبي الموقّع (`status = signed`) محمي بـ PostgreSQL Trigger يمنع تعديل محتواه؛ أي تعديل ينشئ سجل `clinical_amendments` مرتبط بالنسخة الأصلية مع السبب والتوقيع والوقت.
  - القيد المحاسبي المرحّل (`status = posted`) والفاتورة المعتمدة لا يُحذفان ولا يُعدّلان؛ التصحيح يتم عبر `credit_notes` أو `reversing_journal_entry_id`.

### ADR-005: Deterministic-First Clinical Decision Support (CDSS)
- **Status:** Proposed
- **Context:** الاعتماد على LLM في قرارات الجرعات أو فرز الطوارئ يشكل خطراً طبياً (Hallucination).
- **Decision:** نقل المحركات الحتمية التي تم التحقق منها سابقاً في `shifa-ai-hospital` (`NEWS2 Scale 1/2`, `ESI 1-5`, `qSOFA`, `BE-FAST`, `CKD-EPI 2021`, `Cockcroft-Gault`, `DDI/Allergy Fail-Closed`, `Lab Critical Ranges`) إلى Domain Services حتمية في PHP مع Golden Unit Tests، مع حصر أي AI Copilot في التلخيص والمساعدة غير الملزمة بعلامة واضحة (`AI-Assisted Draft — Requires Clinician Sign-off`).

### ADR-006: Decoupled Clinical Operations → Billing → Accounting Pipeline
- **Status:** Proposed
- **Context:** ربط شاشة الطبيب مباشرة بالفاتورة والقيد المحاسبي يؤدي لتعقيد وتشابك كارثي عند الإلغاء أو التغطية التأمينية.
- **Decision:** خط أنابيب ثلاثي مفصول بالأحداث:
  1. **Clinical Event** (مثلاً `LabOrderConfirmed`, `MedicationDispensed`, `BedDayAccrued`) ← ينتج `BillableCharge` في `Billing`.
  2. **Billing & Insurance** يطبق `PriceList` و`InsurancePolicy` (Pre-Auth / Co-pay / Deductible) ← يصدر `Invoice` و`Payment`.
  3. **Accounting Engine** يستمع لـ `InvoiceFinalized` و`PaymentReceived` و`RefundIssued` ← يولّد `JournalEntry` متوازناً آلياً حسب `AccountMappingRules`.

### ADR-007: Dynamic Scope-Based RBAC (Not Hardcoded Roles)
- **Status:** Proposed
- **Context:** تختلف الهياكل الإدارية بين مستشفى صغير ومجموعة مستشفيات كبرى.
- **Decision:** بناء Permission Engine مخصص في `Identity` Module (بناءً على نموذج `Role → Permission → ScopeConstraint`) يدعم الأفعال الـ 12 والنطاقات (Organization / Hospital / Branch / Department / Ward / Assigned Patient / Document State) مع Cache في Redis وإبطال فوري عند التعديل.

### ADR-008: Private Object Storage & Zero Public Medical URLs
- **Status:** Proposed
- **Context:** ملفات الأشعة والتحاليل وبطاقات الهوية والموافقات تحتوي PHI شديدة الحساسية.
- **Decision:** تخزين كافة الملفات في Bucket خاص (MinIO On-Premise أو S3/GCS مشفر SSE-KMS)؛ الوصول يتم حصراً عبر Backend Proxy أو Short-Lived Pre-Signed URLs (TTL ≤ 60 ثانية) بعد فحص الصلاحية وتسجيل `document_access_logs`.

### ADR-009: Independent HR Module with External Integration Mode
- **Status:** Proposed
- **Context:** بعض المستشفيات لديها نظام HR/ERP خارجي وبعضها يريد HR مدمجاً.
- **Decision:** بناء وحدة `HR & Payroll` بواجهة `WorkforceProviderContract` تتيح وضعين في إعدادات المؤسسة: `native` (تشغيل الوحدة المدمجة بالكامل) أو `external_sync` (مزامنة الموظفين وصلاحيات الأطباء والورديات عبر API/Webhooks مع نظام HR خارجي).

### ADR-010: Tailwind CSS + Strict Enterprise Clinical Design Tokens
- **Status:** Proposed
- **Context:** الـ Master Blueprint يشترط `React + TypeScript + Tailwind CSS + Reusable Enterprise Component Library` مع دعم كامل لـ Arabic RTL وEnglish LTR وLight/Dark Mode.
- **Decision:** استخدام Tailwind CSS v4 (مع Logical Properties فقط: `ms-*`, `me-*`, `ps-*`, `pe-*`, `start-*`, `end-*`, `text-start`) فوق Design Tokens موحدة ومكونات مؤسسية قابلة لإعادة الاستخدام (Radix UI / Headless primitives + Custom Clinical Components).

---

## 3. Risk Register

| Risk ID | Risk Description | Severity | Likelihood | Mitigation Strategy |
| :---: | :--- | :---: | :---: | :--- |
| **RSK-01** | **Cross-Tenant Data Leakage** بين مستشفيين على نفس قاعدة البيانات | Critical | Medium | تفعيل PostgreSQL `FORCE RLS` + Application Scopes + Automated Cross-Tenant Fuzz Tests في CI قبل كل Merge. |
| **RSK-02** | **Bed Double Allocation / Inventory Overselling** بسبب طلبات متزامنة | Critical | High | `SELECT ... FOR UPDATE` + PostgreSQL Exclusion/Partial Unique Index (`UNIQUE (bed_id) WHERE status IN ('reserved','occupied')`) + Optimistic Locking. |
| **RSK-03** | **Financial Imbalance / Duplicate Billing** عند انقطاع الشبكة أو إعادة المحاولة | Critical | Medium | `Idempotency-Key` إلزامي + `CHECK (total_debit = total_credit)` Trigger في PostgreSQL + مطابقة يومية آلية. |
| **RSK-04** | **Clinical Harm from Missed Critical Lab/Rad Result or DDI** | Critical | Medium | Fail-Closed DDI/Allergy checks + Hard-Stop Critical Result Acknowledgement Workflow + Escalation Timer (15m → 30m → Dept Head). |
| **RSK-05** | **Scope Creep ("Building All 30 Modules at Once")** | High | High | الالتزام الصارم بـ Phased Roadmap + Definition of Done + منع بدء المرحلة التالية قبل إغلاق Exit Gate الحالية. |
| **RSK-06** | **Hardware Integration Friction** (أجهزة المعمل Analyzers وPACS وباركود) | High | High | عزل التكامل في `Interoperability` Module مع Adapters معيارية (`HL7 v2 MLLP`, `ASTM`, `DICOMweb`, `Orthanc`) وMock Simulators للاختبار المبكر. |
| **RSK-07** | **Regulatory & Legal Non-Compliance (Egypt)** (قانون حماية البيانات الشخصية رقم 151 لسنة 2020، معايير GAHAR، متطلبات التأمين الصحي الشامل UHI، الفاتورة الإلكترونية ETA) | High | Medium | تصميم Privacy-by-Design وConsent Management وImmutable Audit وE-Invoice Adapter Hooks، مع مراجعة قانونية رسمية قبل التشغيل التجاري وعدم افتراض أي اعتماد حكومي تلقائي. |
| **RSK-08** | **UI Complexity & Clinician Burnout** (شاشات مزدحمة وبطيئة للطبيب والتمريض) | Medium | High | اختصارات لوحة مفاتيح، قوالب طبية جاهزة، `< 3 clicks` للإجراءات المتكررة، واختبار سرعة الاستجابة (`P95 < 250ms`). |
| **RSK-09** | **VM Host Missing `pdo_pgsql` / `redis` Extensions** | Low | Certain | استخدام Docker Compose كبيئة التطوير القياسية (أو تثبيت `php8.3-pgsql php8.3-redis postgresql redis-server` عند الحاجة). |

---

## 4. Open Business Decisions (To Be Resolved During Phase 0–1)

1. **التقويم والعملات والضرائب:** هل العملة الافتراضية `EGP` مع دعم متعدد العملات (`SAR`, `AED`, `USD`)؟ وهل توجد ضريبة قيمة مضافة (`VAT`) على الخدمات غير الطبية/التجميلية فقط أم معفاة؟
2. **صيغة الرقم الطبي (`MRN`):** هل يُولد `MRN` عالمياً على مستوى المجموعة الطبية (`ORG-YY-NNNNNN`) لتوحيد ملف المريض بين الفروع، أم على مستوى كل مستشفى؟ *(التوصية: موحّد على مستوى `Organization` لدعم تنقل المريض بين الفروع).*
3. **الفاتورة الإلكترونية المصرية (ETA E-Invoicing):** هل مطلوب إدراج Adapter للفاتورة الإلكترونية في Phase 5 أم Phase 7؟
4. **سياسة الأرشفة والاحتفاظ بالسجلات (Retention Policy):** عدد السنوات الإلزامية للاحتفاظ بالسجلات الطبية (مثلاً 10 سنوات للبالغين وحتّى سن 21+ للأطفال) والمالية (5–10 سنوات) حسب اللوائح المحلية لكل دولة مستهدفة.
5. **المستودع التنفيذي (`CFG-05`):** هل ننشئ مستودع GitHub جديد باسم `minarezk709/shifa-his-enterprise` لبدء Sprint 1 نظيفاً مع إبقاء `minarezk709/shifa-ai-hospital` شغالاً كـ Live Prototype؟
