# CHANGELOG — System Management Care (Enterprise HIS / HMIS)

All notable architectural, schema, and functional changes to this project will be documented in this file.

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
