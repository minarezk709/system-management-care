# System Management Care — Enterprise HIS / HMIS

Commercial, multi-hospital, multi-branch Hospital Information Management System built as a **Modular Monolith + Domain-Driven Design (DDD)** platform.

## Strategic Product Baseline (Approved)
- **Deployment Mode:** Hybrid (On-Premise Docker/K3s + Cloud Multi-Tenant SaaS)
- **Tenant Scope:** Multi-Hospital / Multi-Branch (`Organization → Hospital → Branch → Department → Facility`)
- **Financial Engine:** Full Accounting + Billing + Insurance + General Ledger (Double-Entry)
- **Clinical Engine:** Full EMR (SOAP, ICD-10, Amendments, CPOE, IPD/ER/ICU/OR, LIS/RIS/PACS, Pharmacy)
- **Default Currency & MRN:** `EGP` with multi-currency (`SAR`, `AED`, `USD`) and Organization-wide `MRN`

## Technology Stack
- **Backend:** Laravel 12 (PHP 8.3+, Modular Monolith + DDD, 4-layer architecture)
- **Database:** PostgreSQL 16 (`FORCE ROW LEVEL SECURITY`, `pgcrypto`, `pg_trgm`, `btree_gist`)
- **Cache & Queues:** Redis 7 + Laravel Queues
- **Object Storage:** Private S3-Compatible Storage (MinIO on-premise / S3 / GCS)
- **Frontend:** React 19 + TypeScript (Strict) + Tailwind CSS v4 (Arabic RTL & English LTR, Dark/Light)
- **Testing & Quality:** Pest PHP, PHPStan (Level 8), Deptrac, Laravel Pint, Vitest, Playwright, GitHub Actions CI

## Documentation (`docs/`)
See [`docs/PROJECT_MASTER_PLAN.md`](docs/PROJECT_MASTER_PLAN.md), [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md), [`docs/DATABASE_DESIGN.md`](docs/DATABASE_DESIGN.md), [`docs/PERMISSIONS_MATRIX.md`](docs/PERMISSIONS_MATRIX.md), [`docs/BUSINESS_WORKFLOWS.md`](docs/BUSINESS_WORKFLOWS.md), and [`docs/PHASE_1_IMPLEMENTATION_PLAN.md`](docs/PHASE_1_IMPLEMENTATION_PLAN.md).

## Quickstart
```bash
make up          # Start PostgreSQL 16, Redis 7, MinIO, Mailpit
make migrate     # Run migrations, RLS policies, and synthetic baseline seeders
make test        # Run Backend Pest tests, PHPStan, and Architecture checks
make test-fe     # Run Frontend typecheck, build, and Vitest checks
```
