# DEPLOYMENT_GUIDE — Dev Environment, Docker Topology & Hybrid Operations

> **Deployment Baseline:** Dockerized Modular Monolith · Compatible with **On-Premise**, **Cloud**, and **Hybrid** deployments

---

## 1. Local & CI Development Environment (Docker Compose)

بناءً على فحص بيئة العمل (VM تحوي `PHP 8.3.6`, `Composer 2.11.2`, `Node 22.23`, `Docker 29.10`, `Docker Compose v5.8`, بينما لا توجد إضافات `pdo_pgsql`/`redis` مثبّتة على الـ Host)، فإن **Docker Compose** هو البيئة القياسية الموحدة لضمان التطابق الكامل مع الإنتاج:

| Service | Image | Purpose | Internal Port |
| :--- | :--- | :--- | :---: |
| `app` | Custom `php:8.3-fpm-alpine` (`pdo_pgsql`, `pgsql`, `redis`, `intl`, `bcmath`, `pcntl`, `opcache`, `gd`, `zip`) | Laravel 12 API | `9000` |
| `nginx` | `nginx:1.27-alpine` | Reverse Proxy, TLS, Static SPA, Security Headers | `80 / 443` |
| `worker` | Same `app` image (`php artisan horizon`) | Queues (`critical`, `clinical`, `finance`, `integration`, `reports`) + `OutboxRelay` | — |
| `scheduler` | Same `app` image (`php artisan schedule:work`) | Cron (Bed Day Accrual, Expiry Alerts, Scheduled Reports) | — |
| `reverb` | Same `app` image (`php artisan reverb:start`) | Realtime WebSockets (Queues, Beds, Critical Alerts) | `8080` |
| `postgres` | `postgres:16-alpine` (`pgcrypto`, `pg_trgm`, `btree_gist`) | Primary Relational DB with RLS | `5432` |
| `redis` | `redis:7-alpine` (AOF enabled) | Cache, Sessions, Rate Limiting, Queues, Locks | `6379` |
| `minio` | `minio/minio:latest` | Private S3-Compatible Object Storage (Local / On-Prem) | `9000 / 9001` |
| `frontend` | `node:22-alpine` (Vite dev server in dev / static build in prod) | React + TypeScript + Tailwind SPA | `5173` |
| `mailpit` | `axllent/mailpit` (Dev Only) | Local SMTP email testing | `1025 / 8025` |
| `orthanc` | `orthancteam/orthanc` (Phase 4 Optional Profile) | Local DICOM / PACS Testing Server | `4242 / 8042` |

### Developer Quickstart Commands (`Makefile` — Created in Sprint 1 `S1-001`)
```bash
make up          # Boot all containers (postgres, redis, minio, app, nginx, worker, frontend)
make migrate     # Run Laravel migrations + PostgreSQL RLS setup + baseline role seeders
make test        # Run PHPStan + Deptrac + Pest (Unit, Feature, Tenant Isolation, RBAC)
make test-fe     # Run ESLint + tsc --noEmit + Vitest + Playwright E2E
make shell       # Open shell inside PHP 8.3 container
```

---

## 2. Production Deployment Topologies (On-Premise / Cloud / Hybrid)

### Profile A — On-Premise Hospital Server
- خادم رئيسي + خادم احتياطي (Active-Standby) داخل غرفة السيرفرات بالمستشفى على Linux (Ubuntu 24.04 LTS) مع Docker Compose أو K3s.
- قواعد البيانات وMinIO وOrthanc PACS تعمل محلياً بالكامل داخل VLAN طبية معزولة.
- نسخ احتياطي مشفّر (`pgBackRest`) كل ساعة (WAL Archiving) إلى NAS محلي + نسخة مشفّرة يومية Off-site.

### Profile B — Cloud Multi-Hospital SaaS
- Managed Kubernetes / Container Service (Cloud Run / GKE / EKS) مع Auto-Scaling لـ API والـ Workers.
- Managed PostgreSQL 16 (Multi-AZ HA + Read Replica لتقارير BI الثقيلة).
- Managed Redis + Private S3/GCS Bucket مع KMS + WAF + Cloudflare/Cloud Armor.

### Profile C — Hybrid (Recommended Commercial Flagship)
- **Hospital Edge Node (On-Premise):** يشغّل كل العمليات الحرجة داخل المستشفى (`ER`, `IPD`, `OR`, `LIS`, `RIS/PACS`, `Pharmacy`, `Cashier`) مع صفر اعتماد على الإنترنت لاستمرار الرعاية الطبية.
- **Central Cloud Hub:** يستقبل عبر قناة مشفّرة (mTLS / WireGuard + Outbox Sync) الملخصات التشغيلية والمالية لتشغيل **Group Executive BI** و**Patient Portal** و**Centralized Insurance Claims**.

---

## 3. Backup, Restore & Disaster Recovery Targets

| Metric | Clinical & Financial DB | Documents & DICOM | Verification Cadence |
| :--- | :--- | :--- | :--- |
| **RPO (Max Data Loss)** | `<= 5 minutes` (Continuous WAL Archiving) | `<= 15 minutes` (Object Replication) | Automated monitoring alert on WAL lag |
| **RTO (Max Downtime)** | `<= 30 minutes` (Automated failover / restore) | `<= 60 minutes` | Monthly automated restore drill to isolated staging container |

---

## 4. CI/CD Pipeline Blueprint (GitHub Actions — Built in `S1-014`)

1. **On Every Pull Request (`ci.yml`):**
   - `gitleaks` Secret Scan.
   - Backend: `composer validate` → `pint --test` → `phpstan` (Level 8) → `deptrac` → `pest` against real `postgres:16` + `redis:7` service containers (including RLS Tenant Isolation tests).
   - Frontend: `npm ci` → `eslint` → `tsc --noEmit` → `vitest` → `vite build`.
   - E2E Smoke: `playwright` against booted Docker Compose stack.
2. **On Release Tag (`release.yml`):**
   - Build immutable signed Docker images (`backend`, `frontend`) → push to registry → run Zero-Downtime migration safety check (block destructive `DROP COLUMN/TABLE` without explicit approved migration tag).
