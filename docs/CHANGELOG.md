# CHANGELOG — System Management Care (Enterprise HIS / HMIS)

All notable architectural, schema, and functional changes to this project will be documented in this file.

## [0.4.0-phase3] — 2026-12-30

### Added (Phase 3 — Clinical Operations: IPD/Beds, ER Triage, Nursing/MAR, ICU & OR)
- **Domain 10 (`Ipd`):** Wards, Rooms, Beds, Admissions, Bed Movements with PostgreSQL Partial Unique Index `uq_bed_single_active_allocation` preventing bed double-allocation, strict Bed State Machine (`available → occupied → dirty → cleaning → available`), atomic Bed Transfers, and actual Length-of-Stay discharge.
- **Domain 11 (`Emergency`):** Deterministic `ClinicalTriageEngine` (RCP `NEWS2` Scale 1 & Scale 2 COPD, `qSOFA` Sepsis-3, `BE-FAST` Stroke, `ACS`, `ESI 1–5`) + Anonymous ER patient provisioning + critical Outbox alerts.
- **Domain 12 (`Nursing`):** Hard-enforced `5-Rights MAR` verification (Patient, Drug, Dose, Route, Time), Morse Fall Risk, Braden Pressure Injury, Fluid Balance I/O, and SBAR shift handover.
- **Domain 13 (`Icu`):** Ventilator settings, infusions, GCS/SOFA monitoring, and automated critical threshold alerts.
- **Domain 14 (`Surgery / OR`):** Operating theatre scheduling with hard-enforced `WHO Surgical Safety Checklist` gates (Pre-Op Anesthesia/Consent/Sign-In + Intra/Post-Op Time-Out/Sign-Out) and implant/consumable Outbox cost capture.
- **Frontend Workspaces:** Added `EmergencyPage` (`/er`), `IpdWardPage` (`/ipd`), and `OperationTheatrePage` (`/or`) into `EnterpriseShell` with Arabic RTL / English LTR support.

## [0.3.0-phase2] — 2026-12-30

### Added (Phase 1 Sprint 2 Completion + Phase 2: Patient MPI, OPD, EMR & CPOE)
- **Sprint 2 Core Services (`S2-001`..`S2-005`):**
  - `AtomicSequenceGenerator` with PostgreSQL `SELECT ... FOR UPDATE` for gapless per-Organization `MRN`, `ENC`, `ORD`, `INV`, and `CLM` codes.
  - `Documents` module: private file uploads with real MIME validation, SHA-256 checksums, versioning, `document_access_logs`, and 60-second temporary signed download URLs (zero public medical URLs).
  - `Notifications` module: multi-channel notification store (`notifications_center`) with unread count & read tracking.
  - Health probes: `/api/v1/health/live` and `/api/v1/health/ready`.
- **Phase 2 Clinical Modules (All protected by PostgreSQL 16 `FORCE ROW LEVEL SECURITY`):**
  - `Patient` (MPI): Organization-wide `MRN`, QR Patient ID, `pg_trgm` fuzzy + exact `national_id` duplicate detection (409 hard-block), Controlled Non-Destructive Patient Merge (`patient_merge_records`), Contacts, Allergies, and 360° Patient Profile with immutable `phi_access_logs`.
  - `Opd`: Clinics, Scheduled & Walk-in Appointments, Check-in, sequential per-clinic Queue Tickets, and Call-Next workflow.
  - `Emr`: Encounters, Vitals, SOAP Clinical Notes, No-Proxy Digital Signing, PostgreSQL `trg_immutable_clinical_notes` Trigger blocking post-signature overwrite/delete, versioned `clinical_amendments`, ICD-10 Diagnoses, and Visit Close publishing `emr.encounter.closed` to `outbox_events`.
  - `Orders` (CPOE): Unified Lab/Radiology/Pharmacy/Procedure orders publishing `orders.service_order.placed` to `outbox_events` (decoupled from Billing).
- **Frontend Flagship Clinical Workspaces:**
  - `ReceptionPage` (`/reception`), Unified 360° `PatientsPage` (`/patients`), and `DoctorWorkspacePage` (`/doctor`) wired into the dynamic RBAC `EnterpriseShell` with Arabic RTL / English LTR support.

## [0.2.0-sprint1] — 2026-12-30

### Added (Phase 1 — Sprint 1: Core Platform Foundation `S1-001`..`S1-014`)
- Created commercial repository `minarezk709/system-management-care` with Docker Compose stack (`PostgreSQL 16`, `Redis 7`, `MinIO`, `Mailpit`, `PHP 8.3-FPM`, `Nginx`) and `Makefile`.
- Built **Laravel 12 Modular Monolith + DDD** foundation (`app/Shared` with `Money` bcmath VO, `TenantContext`, `BelongsToTenant`, `HasPublicUuid` UUIDv7, `OutboxEvent`, RFC 9457 `ApiResponse`).
- Implemented PostgreSQL 16 `FORCE ROW LEVEL SECURITY` policies across tenant tables with dedicated `his_app` (`NOBYPASSRLS`) role.
- Implemented **`Audit` Module**: immutable SHA-256 canonical hash-chained `audit_logs` & `phi_access_logs`, PostgreSQL append-only mutation triggers, secret redaction, and `/api/v1/audit-logs/verify`.
- Implemented **`Tenancy` Module**: `Organization → Hospital → Branch → Department → Facility` hierarchy with transactional `OutboxEvent` and audit logging.
- Implemented **`Identity` Module**: Sanctum auth, brute-force lockout, pure PHP RFC 6238 TOTP MFA, 20 commercial HIS roles seeder, dynamic scope-aware `PermissionEvaluator` (hospital/branch/department scopes + Auditor read-only guard + Super Admin zero-PHI default), and synthetic dual-hospital seeder.
- Built **React 19 + TypeScript + Tailwind CSS v4** Enterprise SPA with Arabic RTL / English LTR, Light/Dark themes, `<Bdi>` BiDi isolation, dynamic RBAC sidebar, and 7 Sprint 1 screens.
- Added **Pest** (Unit, Architecture Boundary, Multi-Tenant RLS Isolation, RBAC, MFA, Audit Immutability), **Larastan/PHPStan**, **Laravel Pint**, **Vitest**, and **GitHub Actions CI** (`.github/workflows/ci.yml`).

## [0.1.0-phase0] — 2026-12-30

### Added (Phase 0 — Product Discovery & Architecture Baseline)
- Authored complete 15-document Enterprise HIS documentation suite under `docs/`.
- Recorded approved strategic configuration (`Hybrid` + `Multi-Hospital / Multi-Branch` + `Full Accounting & GL` + `Full EMR` + `EGP` multi-currency + Org-wide `MRN`).
