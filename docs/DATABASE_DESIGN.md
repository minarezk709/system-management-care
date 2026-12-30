# DATABASE_DESIGN — PostgreSQL 16 Enterprise Schema & ERD Blueprint

> **Engine:** PostgreSQL 16+ (Required Extensions: `pgcrypto`, `pg_trgm`, `btree_gist`)  
> **Tenancy Model:** Shared Database + `organization_id` / `hospital_id` Columns + PostgreSQL `FORCE ROW LEVEL SECURITY` (plus Single-Tenant Silo deployment compatibility)

---

## 1. Mandatory Database Engineering Conventions

1. **Dual Key Pattern:** كل جدول تشغيلي يملك:
   - `id BIGSERIAL PRIMARY KEY` (داخلي للـ Joins والفهارس).
   - `public_id UUID NOT NULL UNIQUE` (UUIDv7 خارجي لكل API).
2. **Tenant Columns & Composite Indexes:** كل جدول تابع لمستأجر يحمل `organization_id BIGINT NOT NULL REFERENCES organizations(id)` (وحيث ينطبق `hospital_id` و`branch_id`) وتبدأ فهارس البحث به: `INDEX (organization_id, hospital_id, ...)`.
3. **Monetary & Clinical Precision:**
   - المبالغ المالية: `NUMERIC(14, 4)` (أو `NUMERIC(16, 4)` لدفتر الأستاذ العام). **ممنوع `FLOAT` أو `DOUBLE PRECISION`**.
   - الجرعات والمخزون: `NUMERIC(12, 4)`.
4. **Timestamps:** جميع التواريخ `TIMESTAMPTZ NOT NULL DEFAULT NOW()` بـ UTC، ولا تُستخدم `TIMESTAMP WITHOUT TIME ZONE`.
5. **No Arbitrary JSON Replacement:** يُمنع استخدام `JSONB` كبديل عن الأعمدة والعلاقات العلائقية؛ يُسمح بـ `JSONB` فقط للبيانات الوصفية المرنة (مثل قوالب الفحص الديناميكية، إعدادات الـ Widget، أو Payload الـ Webhook/Outbox).
6. **Immutability & Soft Delete Policy:**
   - **No Soft Delete / No Hard Delete** على الجداول المعتمدة/القانونية: `audit_logs`, `phi_access_logs`, `clinical_notes` (بعد `signed`), `lab_results` (بعد `approved`), `invoices` (بعد `finalized`), `payments`, `journal_entries` (بعد `posted`), `stock_movements`, `controlled_drug_register`.
   - `deleted_at` (Soft Delete) مسموح فقط للبيانات التعريفية والـ Drafts (مثل `clinics`, `items`, `templates`, مسودات قبل التوقيع).

---

## 2. Core Multi-Tenancy, Identity & Audit ERD (Phase 1)

```mermaid
erDiagram
    organizations ||--o{ hospitals : owns
    hospitals ||--o{ branches : has
    branches ||--o{ departments : contains
    departments ||--o{ facilities : contains

    organizations ||--o{ users : employs
    organizations ||--o{ roles : defines
    roles ||--o{ role_permissions : grants
    permissions ||--o{ role_permissions : mapped_in
    users ||--o{ user_role_scopes : assigned
    roles ||--o{ user_role_scopes : bound_to

    users ||--o{ user_sessions : authenticates
    users ||--o{ audit_logs : triggers
    users ||--o{ phi_access_logs : views

    organizations {
        bigint id PK
        uuid public_id UK
        varchar code UK
        varchar name_ar
        varchar name_en
        varchar deployment_mode
        varchar default_currency
        varchar status
        timestamptz created_at
    }
    hospitals {
        bigint id PK
        uuid public_id UK
        bigint organization_id FK
        varchar code
        varchar name_ar
        varchar name_en
        varchar license_number
        varchar status
    }
    branches {
        bigint id PK
        uuid public_id UK
        bigint organization_id FK
        bigint hospital_id FK
        varchar code
        varchar name_ar
        varchar name_en
        varchar timezone
        varchar status
    }
    departments {
        bigint id PK
        uuid public_id UK
        bigint organization_id FK
        bigint branch_id FK
        varchar department_type
        varchar code
        varchar name_ar
        varchar name_en
        boolean is_clinical
    }
    users {
        bigint id PK
        uuid public_id UK
        bigint organization_id FK
        varchar email
        varchar phone
        varchar password_hash
        boolean mfa_enabled
        text mfa_secret_encrypted
        varchar locale
        varchar status
        timestamptz last_login_at
    }
    roles {
        bigint id PK
        bigint organization_id FK
        varchar slug
        varchar name_ar
        varchar name_en
        boolean is_system
    }
    permissions {
        bigint id PK
        varchar domain
        varchar resource
        varchar action
        varchar key UK
    }
    user_role_scopes {
        bigint id PK
        bigint organization_id FK
        bigint user_id FK
        bigint role_id FK
        bigint hospital_id FK
        bigint branch_id FK
        bigint department_id FK
        varchar data_scope_level
        jsonb extra_constraints
    }
```

---

## 3. Patient, OPD, EMR, IPD, ER & Orders ERD (Phases 2–3)

```mermaid
erDiagram
    patients ||--o{ patient_contacts : has
    patients ||--o{ patient_allergies : has
    patients ||--o{ patient_documents : owns
    patients ||--o{ patient_merge_records : tracks
    patients ||--o{ appointments : books
    patients ||--o{ encounters : undergoes

    encounters ||--o{ vital_signs : records
    encounters ||--o{ clinical_notes : documents
    clinical_notes ||--o{ clinical_amendments : amended_by
    encounters ||--o{ diagnoses : has
    encounters ||--o{ service_orders : generates
    service_orders ||--o{ service_order_items : contains

    encounters ||--o| admissions : admits_as
    admissions ||--o{ bed_movements : tracks
    wards ||--o{ rooms : has
    rooms ||--o{ beds : contains
    beds ||--o{ bed_movements : allocated_in

    admissions ||--o{ nursing_care_plans : has
    admissions ||--o{ medication_admin_records : tracks
    encounters ||--o| er_visits : emergency_detail
    encounters ||--o{ surgery_bookings : schedules

    patients {
        bigint id PK
        uuid public_id UK
        bigint organization_id FK
        varchar mrn UK
        varchar national_id
        varchar first_name_ar
        varchar full_name_ar
        varchar full_name_en
        date date_of_birth
        varchar gender
        varchar phone_primary
        varchar blood_group
        boolean is_anonymous
        varchar status
        bigint merged_into_patient_id FK
        timestamptz deceased_at
    }
    encounters {
        bigint id PK
        uuid public_id UK
        bigint organization_id FK
        bigint hospital_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint patient_id FK
        bigint attending_doctor_id FK
        varchar encounter_number UK
        varchar encounter_type
        varchar status
        timestamptz started_at
        timestamptz closed_at
        bigint closed_by_user_id FK
    }
    beds {
        bigint id PK
        bigint organization_id FK
        bigint room_id FK
        varchar bed_code
        varchar bed_type
        varchar status
        int version
    }
    bed_movements {
        bigint id PK
        bigint organization_id FK
        bigint admission_id FK
        bigint bed_id FK
        varchar movement_type
        timestamptz started_at
        timestamptz ended_at
        bigint moved_by_user_id FK
    }
```

---

## 4. Diagnostics (LIS / RIS / PACS) & Pharmacy ERD (Phases 4–5)

```mermaid
erDiagram
    service_order_items ||--o| samples : spawns_sample
    samples ||--o{ lab_results : produces
    lab_results ||--o{ lab_result_amendments : amended_by
    lab_test_catalog ||--o{ reference_ranges : defines

    service_order_items ||--o| imaging_orders : spawns_imaging
    imaging_orders ||--o{ dicom_studies : linked_to
    imaging_orders ||--o{ imaging_reports : reported_in

    encounters ||--o{ prescriptions : issues
    prescriptions ||--o{ prescription_items : lists
    drugs ||--o{ prescription_items : prescribed
    prescription_items ||--o{ dispensing_records : fulfilled_by
    drug_batches ||--o{ dispensing_records : deducted_from
    drugs ||--o{ drug_batches : stocked_in

    samples {
        bigint id PK
        bigint organization_id FK
        bigint order_item_id FK
        varchar barcode UK
        varchar specimen_type
        varchar status
        timestamptz collected_at
        bigint collected_by_user_id FK
    }
    lab_results {
        bigint id PK
        bigint organization_id FK
        bigint sample_id FK
        bigint test_id FK
        varchar result_value
        numeric numeric_value
        varchar unit
        varchar abnormal_flag
        boolean is_critical
        varchar status
        bigint entered_by_user_id FK
        bigint approved_by_user_id FK
        timestamptz critical_ack_at
        bigint critical_ack_by_user_id FK
    }
    drug_batches {
        bigint id PK
        bigint organization_id FK
        bigint warehouse_id FK
        bigint drug_id FK
        varchar batch_number
        date expiry_date
        numeric qty_on_hand
        numeric unit_cost
        int version
    }
```

---

## 5. Billing, Insurance & Double-Entry Accounting ERD (Phase 5)

```mermaid
erDiagram
    insurers ||--o{ insurance_policies : issues
    patients ||--o{ patient_insurance_enrollments : covered_by
    insurance_policies ||--o{ patient_insurance_enrollments : binds
    encounters ||--o{ billable_charges : accrues
    encounters ||--o{ invoices : billed_as
    invoices ||--o{ invoice_lines : itemized
    invoices ||--o{ payments : settled_by
    invoices ||--o{ credit_notes : adjusted_by
    invoices ||--o{ insurance_claims : claimed_in
    cashier_shifts ||--o{ payments : collects

    chart_of_accounts ||--o{ journal_lines : posted_to
    fiscal_periods ||--o{ journal_entries : groups
    journal_entries ||--o{ journal_lines : balances
    cost_centers ||--o{ journal_lines : tagged_with

    invoices {
        bigint id PK
        uuid public_id UK
        bigint organization_id FK
        bigint branch_id FK
        bigint patient_id FK
        bigint encounter_id FK
        varchar invoice_number UK
        varchar payer_type
        numeric gross_amount
        numeric discount_amount
        numeric tax_amount
        numeric net_amount
        numeric paid_amount
        varchar currency_code
        varchar status
        int version
        timestamptz finalized_at
    }
    payments {
        bigint id PK
        uuid public_id UK
        bigint organization_id FK
        bigint invoice_id FK
        bigint cashier_shift_id FK
        varchar idempotency_key UK
        varchar payment_method
        numeric amount
        varchar reference_number
        varchar status
        timestamptz paid_at
        bigint received_by_user_id FK
    }
    journal_entries {
        bigint id PK
        uuid public_id UK
        bigint organization_id FK
        bigint hospital_id FK
        bigint fiscal_period_id FK
        varchar entry_number UK
        varchar source_domain
        bigint source_id
        varchar status
        bigint reversed_entry_id FK
        timestamptz posted_at
        bigint posted_by_user_id FK
    }
    journal_lines {
        bigint id PK
        bigint journal_entry_id FK
        bigint account_id FK
        bigint cost_center_id FK
        bigint revenue_center_id FK
        numeric debit_amount
        numeric credit_amount
        varchar description
    }
```

---

## 6. Complete Core Table Registry (All 21 Database Domains)

| # | Database Domain | Mandatory Tables |
| :-: | :--- | :--- |
| 01 | **Core Tenancy** | `organizations`, `hospitals`, `branches`, `departments`, `facilities`, `tenant_settings` |
| 02 | **Identity & RBAC** | `users`, `roles`, `permissions`, `role_permissions`, `user_role_scopes`, `user_sessions`, `mfa_recovery_codes`, `break_glass_sessions` |
| 03 | **Patient & MPI** | `patients`, `patient_identifiers`, `patient_contacts`, `patient_allergies`, `patient_chronic_conditions`, `patient_documents`, `patient_merge_records`, `patient_death_records` |
| 04 | **OPD & Scheduling** | `clinics`, `doctor_schedules`, `schedule_exceptions`, `appointments`, `waitlist_entries`, `queues`, `queue_tickets` |
| 05 | **Clinical & EMR** | `encounters`, `vital_signs`, `clinical_notes`, `clinical_amendments`, `diagnoses`, `problem_list_items`, `discharge_summaries`, `clinical_templates`, `patient_consents` |
| 06 | **Orders (CPOE)** | `service_orders`, `service_order_items`, `order_status_history`, `order_sets` |
| 07 | **IPD & Beds** | `admission_requests`, `admissions`, `wards`, `rooms`, `beds`, `bed_movements`, `bed_cleaning_tasks`, `patient_leaves` |
| 08 | **ER & ICU** | `er_visits`, `triage_assessments`, `trauma_records`, `resuscitation_records`, `icu_admissions`, `ventilator_records`, `infusion_records`, `icu_clinical_scores` |
| 09 | **Nursing & MAR** | `nursing_assessments`, `nursing_care_plans`, `nursing_tasks`, `medication_admin_records`, `intake_output_records`, `wound_care_records`, `fall_risk_assessments`, `pressure_injury_assessments`, `shift_handovers` |
| 10 | **Surgery (OR)** | `operation_theatres`, `operation_requests`, `surgery_bookings`, `surgical_team_members`, `anesthesia_assessments`, `preop_checklists`, `who_safety_checklists`, `intraop_records`, `surgical_consumables`, `postop_recovery_records`, `operation_reports` |
| 11 | **Laboratory (LIS)** | `lab_tests`, `lab_profiles`, `lab_reference_ranges`, `samples`, `sample_rejections`, `lab_worklists`, `lab_results`, `lab_result_amendments`, `lab_qc_runs` |
| 12 | **Radiology (RIS/PACS)** | `imaging_catalog`, `imaging_orders`, `imaging_schedules`, `imaging_reports`, `imaging_report_addenda`, `dicom_studies` |
| 13 | **Pharmacy** | `drugs`, `drug_interactions`, `prescriptions`, `prescription_items`, `dispensing_records`, `pharmacy_returns`, `controlled_drug_register`, `drug_safety_overrides` |
| 14 | **Billing (RCM)** | `charge_master`, `price_lists`, `price_list_items`, `billable_charges`, `invoices`, `invoice_lines`, `payments`, `patient_deposits`, `discount_requests`, `refunds`, `credit_notes`, `cashier_shifts` |
| 15 | **Insurance** | `insurers`, `corporate_contracts`, `insurance_policies`, `coverage_rules`, `patient_insurance_enrollments`, `eligibility_checks`, `pre_authorizations`, `insurance_claims`, `claim_lines`, `claim_rejections`, `contract_settlements` |
| 16 | **Accounting (GL)** | `chart_of_accounts`, `cost_centers`, `revenue_centers`, `fiscal_years`, `fiscal_periods`, `journal_entries`, `journal_lines`, `account_mapping_rules`, `bank_accounts`, `bank_reconciliations` |
| 17 | **Inventory & Procurement** | `items`, `warehouses`, `store_locations`, `item_batches`, `stock_balances`, `stock_movements`, `stock_transfers`, `stock_adjustments`, `stocktake_sessions`, `department_requisitions`, `vendors`, `purchase_requests`, `rfqs`, `vendor_quotations`, `purchase_orders`, `goods_receipts`, `vendor_invoices`, `vendor_payments` |
| 18 | **HR & Payroll** | `employees`, `job_positions`, `employment_contracts`, `shifts`, `rosters`, `attendance_logs`, `leave_requests`, `overtime_records`, `employee_credentials`, `doctor_privileges`, `payroll_runs`, `payslips`, `employee_loans`, `payroll_cost_allocations` |
| 19 | **Support & Assets** | `ambulances`, `ambulance_dispatches`, `ambulance_trips`, `therapy_plans`, `therapy_sessions`, `diet_orders`, `meal_schedules`, `fixed_assets`, `biomedical_equipment`, `maintenance_work_orders`, `calibration_records` |
| 20 | **Quality & BI** | `incident_reports`, `root_cause_analyses`, `capa_actions`, `patient_complaints`, `infection_control_cases`, `clinical_audits`, `quality_indicators`, `report_definitions`, `scheduled_reports` |
| 21 | **Security, Docs & Interop** | `audit_logs`, `phi_access_logs`, `login_attempts`, `stored_documents`, `document_versions`, `document_access_logs`, `notifications`, `notification_deliveries`, `outbox_events`, `integration_logs`, `webhook_subscriptions`, `webhook_deliveries`, `external_code_mappings` |

---

## 7. Critical PostgreSQL Guards (RLS, Partial Unique Indexes, Triggers & Partitioning)

### A. Row-Level Security (RLS) Template (Applied to Every Tenant Table)
```sql
ALTER TABLE patients ENABLE ROW LEVEL SECURITY;
ALTER TABLE patients FORCE ROW LEVEL SECURITY;

CREATE POLICY tenant_isolation_patients ON patients
    USING (
        current_setting('app.bypass_rls', true) = 'on'
        OR organization_id = NULLIF(current_setting('app.current_organization_id', true), '')::BIGINT
    )
    WITH CHECK (
        current_setting('app.bypass_rls', true) = 'on'
        OR organization_id = NULLIF(current_setting('app.current_organization_id', true), '')::BIGINT
    );
```

### B. Zero Double-Allocation Partial Unique Index (Beds)
```sql
CREATE UNIQUE INDEX uq_bed_single_active_allocation
    ON bed_movements (bed_id)
    WHERE ended_at IS NULL AND movement_type IN ('reserved', 'occupied');
```

### C. Immutability Trigger (Signed Clinical Records & Posted Journals)
```sql
CREATE OR REPLACE FUNCTION prevent_mutation_of_finalized_record() RETURNS TRIGGER AS $$
BEGIN
    IF OLD.status IN ('signed', 'approved', 'finalized', 'posted') THEN
        RAISE EXCEPTION 'Immutable record (% id=%) cannot be modified or deleted; create an amendment, credit note, or reversal.', TG_TABLE_NAME, OLD.id;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
```

### D. Double-Entry Balance Constraint Trigger (`journal_entries`)
```sql
CREATE OR REPLACE FUNCTION verify_journal_entry_balanced() RETURNS TRIGGER AS $$
DECLARE
    v_debit  NUMERIC(16,4);
    v_credit NUMERIC(16,4);
BEGIN
    IF NEW.status = 'posted' THEN
        SELECT COALESCE(SUM(debit_amount), 0), COALESCE(SUM(credit_amount), 0)
        INTO v_debit, v_credit
        FROM journal_lines
        WHERE journal_entry_id = NEW.id;

        IF v_debit <= 0 OR v_debit <> v_credit THEN
            RAISE EXCEPTION 'Journal entry % is unbalanced (debit=% vs credit=%)', NEW.id, v_debit, v_credit;
        END IF;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
```

### E. Partitioning & Search Indexing Strategy
- **Monthly Range Partitioning (`PARTITION BY RANGE (created_at)`):** يُطبق على الجداول عالية النمو: `audit_logs`, `phi_access_logs`, `vital_signs`, `integration_logs`, `outbox_events`.
- **Trigram Fuzzy Search (`pg_trgm` GIN Index):** يُطبق على `patients(full_name_ar gin_trgm_ops, full_name_en gin_trgm_ops)` لسرعة البحث الفوري (`< 50ms`) وكشف تكرار المرضى.
