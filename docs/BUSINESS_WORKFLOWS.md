# BUSINESS_WORKFLOWS — Clinical, Operational & Financial End-to-End Lifecycles

> **Purpose:** تحديد دورات العمل الفعلية (State Machines & Invariants) بحيث يفهم النظام تشغيل المستشفى الحقيقي ولا يتحول إلى مجرد نماذج تخزين بيانات.

---

## 1. Master Patient Journey (End-to-End Clinical Lifecycle)

```mermaid
flowchart TD
    REG["1. Patient Registration\nDuplicate Check (Trigram/ID/Phone)\nGenerate Unique MRN + QR"]
    ARR{"2. Arrival Mode"}
    OPD_BOOK["OPD Appointment / Walk-in"]
    ER_INT["ER Intake\n(Supports Anonymous Patient)"]
    CHK["3. Reception Check-in\nVerify Identity & Insurance Eligibility\nIssue Queue Ticket"]
    TRI["4. Vitals & Triage\n(ESI 1-5, NEWS2, qSOFA, BE-FAST)"]
    DOC["5. Doctor Consultation\nReview Unified EMR\nSOAP Notes + ICD-10 Diagnoses"]
    DEC{"6. Clinical Disposition"}
    ORD["7a. Outpatient Orders (CPOE)\nLab / Radiology / Pharmacy / Procedures"]
    ADM["7b. Admission Request\nApproval + Bed Lock & Assignment"]
    OR_REQ["7c. Operation Request\nPre-Op + Anesthesia + WHO Checklist"]
    DIAG["8. Diagnostics & Pharmacy Execution\nLIS Barcode/Verify · RIS/PACS · Pharmacy FEFO/DDI"]
    WARD["9. Inpatient / ICU / Nursing Cycle\nCare Plans · 5-Rights MAR · Vitals · Rounds · I/O"]
    DIS_PLAN["10. Discharge Planning\nSigned Discharge Summary + Follow-up Meds"]
    BILL["11. Revenue Cycle (Decoupled via Events)\nCharge Capture -> Insurance Split -> Invoice -> Payment -> GL"]
    CLOSE["12. Encounter Closed\n(Immutable + Amendment-Only History)"]

    REG --> ARR
    ARR -->|Scheduled / Walk-in| OPD_BOOK --> CHK --> TRI --> DOC
    ARR -->|Emergency| ER_INT --> TRI
    DOC --> DEC
    DEC -->|Outpatient| ORD --> DIAG --> BILL --> CLOSE
    DEC -->|Admit to IPD/ICU| ADM --> WARD --> DIS_PLAN --> BILL --> CLOSE
    DEC -->|Surgery Required| OR_REQ --> WARD
    WARD -. "Orders / Meds" .-> DIAG
    WARD -. "Bed Days & Services" .-> BILL
```

---

## 2. Patient Registration, Duplicate Detection & Controlled Merge

1. **Duplicate Detection (Before Create):** قبل حفظ مريض جديد، يفحص النظام تلقائياً:
   - تطابق تام على `National ID / Passport` داخل الـ `Organization` ← **Hard Block** (يمنع التكرار تماماً).
   - تشابه مركّب (`pg_trgm` على الاسم العربي/الإنجليزي + تاريخ الميلاد + رقم الهاتف) بدرجة `>= 0.75` ← **Soft Warning** يعرض المرشحين المحتملين لموظف الاستقبال لتأكيد عدم التكرار.
2. **Anonymous ER Patient:** في الطوارئ، يُنشأ مريض مؤقت بحالة `is_anonymous = true` و`MRN` فعلي فوري (`ER-ANON-...`)، وبعد التعرف على هويته يتم ربطه أو دمجه عبر `ControlledPatientMerger`.
3. **Controlled Merge Workflow:**
   - يتطلب صلاحية `patient.merge` + اعتماد مشرف السجلات الطبية.
   - المريض المستهدف (`survivor_patient_id`) يحتفظ بكل الزيارات والنتائج والفواتير؛ المريض المدمج (`merged_patient_id`) **لا يُحذف** بل تتحول حالته إلى `merged` مع `merged_into_patient_id` وسجل كامل في `patient_merge_records` يسمح بالتتبع القانوني العكسي.

---

## 3. Bed Management State Machine (Zero Double-Allocation)

```mermaid
stateDiagram-v2
    [*] --> available
    available --> reserved: Reserve Bed (TTL or Admission Approval)
    available --> occupied: Direct Admit / ER Immediate Transfer
    available --> maintenance: Biomedical / Facility Ticket
    reserved --> occupied: Patient Arrives at Bed
    reserved --> available: Reservation Cancelled / Expired
    occupied --> dirty: Patient Discharged or Transferred Out
    dirty --> cleaning: Housekeeping Task Started
    cleaning --> available: Housekeeping Verified Ready
    dirty --> maintenance: Damage / Isolation Deep Clean
    maintenance --> dirty: Maintenance Completed (Requires Cleaning)
```

### Invariants:
- قيد قاعدة بيانات فريد جزئي (`Partial Unique Index`): لا يمكن وجود أكثر من تخصيص نشط (`reserved` أو `occupied`) لنفس `bed_id`.
- كل نقل سرير (`Bed Transfer`) ينشئ صفاً في `bed_movements` يغلق السرير القديم (`ended_at` + يحوله إلى `dirty` ويولّد مهمة نظافة) ويفتح السرير الجديد ذرياً داخل `DB::transaction()`.
- احتساب أيام الإقامة (`BedDayAccrued`) يعتمد حصراً على الطوابع الزمنية الفعلية في `bed_movements` وليس إدخالاً يدوياً.

---

## 4. Clinical Documentation & Amendment Workflow

```mermaid
stateDiagram-v2
    [*] --> draft: Clinician Opens Note
    draft --> in_review: Resident / Trainee Submits (Optional)
    draft --> signed: Author Digitally Signs (Authenticated User Only)
    in_review --> signed: Attending Physician Signs
    signed --> amended: Authorized Amendment Created (Appends Child Record)
    amended --> amended: Subsequent Amendment (Version N+1)
```

### Invariants:
- **No Proxy Signing:** الـ Backend يتحقق أن `signed_by_user_id === Auth::id()` ولا يقبل تمرير ID طبيب آخر في الـ Request.
- **No Silent Overwrite:** بمجرد وصول التقرير/الملاحظة لحالة `signed`، يُغلق المحتوى الأصلي للأبد بـ PostgreSQL Trigger. أي تصحيح يُضاف كـ `clinical_amendment` مرتبط بالـ `parent_id` مع سبب التعديل (`amendment_reason`) وتوقيت وتوقيع المعدّل.
- **Backdating Lock:** لا يُسمح بتغيير تاريخ الإجراء الطبي عن وقت الخادم إلا بصلاحية `emr.override_timestamp` مع تسجيل سبب إجباري في `audit_logs`.

---

## 5. Medication Safety, Pharmacy FEFO & Nursing MAR Workflow

```mermaid
sequenceDiagram
    actor Doctor
    participant CPOE as CPOE & Safety Engine
    participant Pharm as Pharmacy (FEFO & Stock)
    actor Pharmacist
    actor Nurse
    participant MAR as Nursing MAR

    Doctor->>CPOE: Create Prescription (Drug, Dose, Route, Freq, Duration)
    CPOE->>CPOE: Check Allergies + Cross-Sensitivity + DDI + Renal (CKD-EPI)
    alt Critical Interaction / Allergy / Missing eGFR (Fail-Closed)
        CPOE-->>Doctor: Hard-Stop Block
        Doctor->>CPOE: Change Drug OR Break-Glass Override (Reason + Role Check)
    end
    CPOE-->>Pharm: Domain Event: PrescriptionVerified
    Pharmacist->>Pharm: Verify & Select Batches (Auto FEFO - Earliest Expiry First)
    Pharm->>Pharm: Lock Batch Qty (FOR UPDATE), Reject Expired/Insufficient Stock
    Pharm-->>MAR: Domain Event: MedicationDispensed (Batch + Expiry + Schedule)
    Note over Nurse,MAR: Scheduled Dose Time -> Notification Alert
    Nurse->>MAR: Scan Patient Wristband QR + Drug Barcode (5 Rights Check)
    MAR->>MAR: Verify Right Patient, Drug, Dose, Route, Time
    Nurse->>MAR: Record Administered / Held / Refused (Timestamp + Nurse ID)
```

### Invariants:
- للأدوية المخدرة والمراقبة (`is_controlled = true`): يتطلب الصرف توقيعاً مزدوجاً (`Dual Witness Sign-off`) وقيداً إلزامياً في `controlled_drug_register` مع مطابقة الرصيد الفعلي عند كل حركة.
- الصرف الجزئي (`Partial Dispensing`) يبقي الكمية المتبقية بحالة `partially_dispensed` ويحفظ تتبع كل `Batch` صُرف للمريض.

---

## 6. Laboratory (LIS) & Critical Panic Value Workflow

```mermaid
stateDiagram-v2
    [*] --> ordered: Doctor Places Lab Order
    ordered --> sample_collected: Phlebotomist Collects + Prints Barcode
    sample_collected --> received_in_lab: Lab Accessioning Scan
    received_in_lab --> rejected: Hemolyzed / Wrong Tube (Triggers Recollect)
    received_in_lab --> in_progress: Assigned to Worklist / Analyzer
    in_progress --> result_entered: Lab Tech Enters / Analyzer Posts Result
    result_entered --> verified_approved: Lab Supervisor / Pathologist Approves (Must != Technician if Policy Enforced)
    verified_approved --> amended: Post-Approval Amendment (Full Audit Trail)
```

### Critical Value (Panic) Hard-Stop Protocol:
1. عند دخول نتيجة تتجاوز حدود الـ Panic (مثل `K+ > 6.5` أو `Troponin` مرتفع حرج أو `Glucose < 45`):
2. يطلق النظام فوراً حدث `CriticalLabResultDetected` عبر قناة `q:critical` ← إشعار فوري + نافذة `Hard-Stop Modal` للطبيب المعالج والتمريض المسؤول.
3. لا يُغلق التنبيه إلا بتوثيق **Read-Back Acknowledgement** (من استلم النتيجة، الوقت الدقيق، وإقرار القراءة العكسية).
4. إذا لم يُقرّ خلال **15 دقيقة** ← تصعيد آلي للمناوب / رئيس القسم (`EscalationTriggered`).

---

## 7. Operation Theatre (OR) Safety Gate Workflow

1. `OperationRequest` (من الجراح) → فحص التخدير (`AnesthesiaAssessment`) + إقرار الموافقة الجراحية (`SurgicalConsent` موقّع) + حجز غرفة العمليات والفريق والأجهزة.
2. **Pre-Op Gate:** لا يمكن نقل حالة العملية إلى `in_progress` قبل إتمام `PreOpChecklist` ومرحلة **WHO Sign-In** (التحقق من هوية المريض، موضع الجراحة، الصيام، الحساسية، وتوفر الدم).
3. **Intra-Op Gate:** توثيق **WHO Time-Out** قبل الشق الجراحي، تتبع الغرسات والمستهلكات (`ImplantConsumableUsage` بالرقم التسلسلي/الباركود وخصمها من مخزن العمليات وربطها بالفوترة)، وتوثيق **WHO Sign-Out** (عدّ الشاش والآلات قبل الإغلاق).
4. **Post-Op:** نقل للإفاقة (`PACU`) أو `ICU` + اعتماد `OperationReport` من الجراح.

---

## 8. Revenue Cycle, Insurance & Double-Entry Accounting Workflow

```mermaid
flowchart TB
    EVT["Clinical / Operational Events\n(OPD Consult, Lab Approved, Med Dispensed,\nBed Day Accrued, OR Consumables)"]
    CHG["1. Charge Capture Engine\nCreate BillableCharge\nResolve PriceList (Branch / Contract / Tier)"]
    INS{"2. Patient Has Active\nInsurance Policy?"}
    ELIG["3. Eligibility & Pre-Auth Check\nApply Coverage Rules:\nExclusions, Caps, Deductible, Co-Pay %"]
    SPLIT["4. Split Billing\nPatient Share Line + Payer Share Line"]
    INV["5. Invoice Issuance\nImmutable Numbering (INV-BR-YY-NNNNNN)"]
    PAY["6. Cashier Collection\nCash / Card / Bank / Deposit Allocation\nIdempotency-Key Enforced"]
    CLM["7. Insurance Claim Lifecycle\nGenerate Claim -> Submit -> Track ->\nRejection / Resubmission -> Settlement"]
    DISC["Discount / Refund / Cancellation\nApproval Workflow -> Credit Note\n(NEVER Silent Delete)"]
    CASH_CLS["8. Cashier Shift Closing\nExpected vs Counted Reconciliation\nVariance Requires Supervisor Sign-off"]
    GL["9. Automated Double-Entry GL Posting\nBalanced Journal Entries (Dr = Cr)\nCost Center & Revenue Center Tagging\nPosted Entries Immutable (Reversal Only)"]

    EVT --> CHG --> INS
    INS -->|Yes| ELIG --> SPLIT --> INV
    INS -->|Self-Pay| INV
    INV --> PAY --> CASH_CLS --> GL
    SPLIT --> CLM --> GL
    INV --> DISC --> GL
    INV --> GL
```

### أمثلة القيود المحاسبية الآلية (Automated Double-Entry Templates)
| الحدث المالي | الطرف المدين (Debit) | الطرف الدائن (Credit) | المركز |
| :--- | :--- | :--- | :--- |
| **إصدار فاتورة نقدي (1,000)** | `112001` ذمم مرضى (1,000) | `410100` إيرادات عيادات/معمل (1,000) | `RevenueCenter = Dept` |
| **إصدار فاتورة تأمين (80% شركة / 20% مريض)** | `112001` ذمم مرضى (200) + `112050` ذمم شركات تأمين (800) | `410100` إيرادات خدمات طبية (1,000) | `RevenueCenter = Dept` |
| **تحصيل دفعة بالخزينة (200)** | `111001` الخزينة الرئيسية / البنك (200) | `112001` ذمم مرضى (200) | `Branch` |
| **خصم معتمد / Credit Note (100)** | `490100` خصومات ومردودات طبية (100) | `112001` ذمم مرضى (100) | `RevenueCenter = Dept` |
| **صرف دواء للمريض (تكلفة 60)** | `510200` تكلفة الأدوية المنصرفة COGS (60) | `113010` مخزون الصيدلية (60) | `CostCenter = Pharmacy` |
| **استلام مشتريات بـ GRN (10,000)** | `113000` المخزون الرئيسي (10,000) | `211001` حسابات الموردين AP (10,000) | `Warehouse` |

### Financial Invariants (Non-Negotiable):
1. **Zero Duplicate Payment:** كل عملية تحصيل تحمل `Idempotency-Key` + قفل صف الفاتورة (`FOR UPDATE`) لمنع تجاوز `paid_amount > net_amount`.
2. **Zero Silent Deletion:** الفاتورة بحالة `finalized` أو `paid` لا يمكن حذفها أبداً؛ إلغاؤها ينتج `CreditNote` وقيداً محاسبياً عكسياً.
3. **Zero Unbalanced Journal:** PostgreSQL Deferred Constraint Trigger يتحقق قبل الـ Commit أن `SUM(debit) = SUM(credit)` وأن `period.status = 'open'`.
4. **Discount Threshold Matrix:** مثلاً خصم `<= 5%` مدير استقبال، `<= 15%` مدير فرع، `> 15%` مدير مستشفى — قابلة للضبط ديناميكياً في إعدادات كل مستشفى.
