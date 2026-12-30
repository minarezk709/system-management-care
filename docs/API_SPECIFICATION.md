# API_SPECIFICATION — REST + OpenAPI 3.1, Realtime & Interoperability Standards

> **Base Path:** `/api/v1` (URI Versioning) · **Spec Format:** OpenAPI 3.1 auto-generated & validated in CI (`scramble` / `l5-swagger` + TypeScript client codegen for React)

---

## 1. Universal Request & Response Contracts

### Required Headers
- `Authorization: Bearer <token>` (أو Sanctum Stateful Session Cookie مع `X-XSRF-TOKEN`)
- `Accept: application/json`
- `Accept-Language: ar` أو `en`
- `X-Hospital-Id: <uuid>` و`X-Branch-Id: <uuid>` (تحدد سياق العمل الحالي بعد التحقق من `user_role_scopes`)
- `Idempotency-Key: <uuid>` (إلزامي على جميع عمليات الدفع، إصدار الفواتير، صرف الدواء، وحجز السرير)
- `X-Request-Id: <uuid>` (للتتبع الموزّع بين Nginx والـ Logs والـ Audit)

### Standard Success Envelope
```json
{
  "data": { "id": "0194b8c0-...", "...": "..." },
  "meta": {
    "request_id": "req_0194b8c0",
    "timestamp": "2026-12-30T10:15:00Z",
    "pagination": {
      "current_page": 1,
      "per_page": 25,
      "total": 142,
      "last_page": 6
    }
  }
}
```

### Standard Error Envelope (RFC 9457 Problem Details)
```json
{
  "type": "https://docs.shifa-his.local/errors/clinical-hard-stop",
  "title": "Critical Drug Interaction Detected",
  "status": 422,
  "code": "PHARM_DDI_CRITICAL",
  "detail": "Major bleeding interaction between Warfarin and Aspirin requires Break-Glass override.",
  "request_id": "req_0194b8c0",
  "errors": {
    "items.0.drug_id": ["Major interaction with active Warfarin therapy."]
  }
}
```

### Filtering, Sorting & Searching Conventions
- `?filter[status]=occupied&filter[ward_id]=<uuid>&filter[date_from]=2026-12-01`
- `?search=أحمد` (Trigram indexed search)
- `?sort=-created_at,mrn`
- `?per_page=25` (الحد الأقصى الصارم `100` لحماية الذاكرة)

---

## 2. Core API Endpoints Map (By Phase)

### Phase 1 — Core Platform (`/api/v1`)
| Method | Endpoint | Purpose | Required Permission |
| :--- | :--- | :--- | :--- |
| `POST` | `/auth/login`, `/auth/mfa/verify`, `/auth/logout` | المصادقة والتحقق الثنائي وإلغاء الجلسة | Public / Authenticated |
| `GET` | `/auth/me`, `/auth/sessions`, `DELETE /auth/sessions/{id}` | بيانات المستخدم والنطاقات وإدارة الجلسات | Authenticated |
| `CRUD` | `/organizations`, `/hospitals`, `/branches`, `/departments`, `/facilities` | إدارة الهيكل التنظيمي متعدد المستشفيات | `tenancy.*.view/create/edit` |
| `CRUD` | `/users`, `/roles`, `/permissions`, `/users/{id}/scopes` | إدارة المستخدمين والأدوار ونطاقات الصلاحيات | `identity.*.view/create/edit` |
| `POST` | `/security/break-glass` | تفعيل وصول طارئ مؤقت موثق لملف مريض | `identity.break_glass.override` |
| `GET` | `/audit-logs`, `/phi-access-logs` | استعراض سجلات التدقيق (Read-Only + Export) | `audit.logs.view/export` |
| `POST/GET` | `/documents`, `/documents/{id}/download-url` | رفع المستندات الخاصة وإصدار رابط موقّع (TTL ≤ 60s) | `documents.file.create/view` |
| `GET/PATCH` | `/notifications`, `/notifications/{id}/read`, `/notification-templates` | مركز الإشعارات وإعدادات القوالب | Authenticated / `notifications.*` |

### Phases 2–7 — Clinical, Diagnostic, Financial & Operational Surface (Summary)
- **Patient & MPI:** `/patients`, `/patients/duplicate-check`, `/patients/merge`, `/patients/{id}/timeline`, `/patients/{id}/qr-token`
- **OPD & EMR:** `/clinics`, `/appointments`, `/queues/{id}/tickets`, `/encounters`, `/encounters/{id}/vitals`, `/encounters/{id}/notes`, `/clinical-notes/{id}/sign`, `/clinical-notes/{id}/amendments`, `/encounters/{id}/diagnoses`, `/encounters/{id}/orders`
- **IPD, ER, Nursing, ICU, OR:** `/admissions`, `/wards/{id}/beds`, `/beds/{id}/reserve`, `/beds/{id}/transfer`, `/beds/{id}/mark-clean`, `/er/visits`, `/er/triage/evaluate`, `/nursing/mar`, `/nursing/handovers`, `/icu/monitoring`, `/or/bookings`, `/or/bookings/{id}/who-checklist`
- **LIS, RIS, PACS, Pharmacy:** `/lis/samples`, `/lis/results`, `/lis/results/{id}/approve`, `/lis/results/{id}/acknowledge-critical`, `/ris/orders`, `/ris/reports/{id}/approve`, `/pacs/studies/{id}/viewer-session`, `/pharmacy/prescriptions/{id}/safety-check`, `/pharmacy/dispense`, `/pharmacy/controlled-register`
- **Billing, Insurance, GL:** `/billing/charge-master`, `/billing/price-lists`, `/billing/invoices`, `/billing/invoices/{id}/finalize`, `/billing/payments`, `/billing/credit-notes`, `/billing/cashier-shifts/{id}/close`, `/insurance/eligibility`, `/insurance/pre-auth`, `/insurance/claims`, `/accounting/coa`, `/accounting/journal-entries`, `/accounting/journal-entries/{id}/reverse`, `/accounting/reports/{trial-balance|income-statement|balance-sheet}`
- **Ops, Quality, BI, Interop:** `/inventory/items`, `/inventory/movements`, `/procurement/purchase-orders`, `/procurement/grns`, `/hr/employees`, `/payroll/runs`, `/quality/incidents`, `/reports/definitions`, `/reports/run`, `/portal/*`, `/fhir/r4/*`, `/webhooks/subscriptions`

---

## 3. Realtime WebSockets & Outbound Webhooks

- **Private Tenant Channels (Laravel Reverb):**
  - `private-tenant.{orgId}.branch.{branchId}.queues` — تحديث لحظي لشاشات الطوابير والانتظار.
  - `private-tenant.{orgId}.ward.{wardId}.beds` — تحديث حالة الأسرة (`occupied/dirty/available`).
  - `private-tenant.{orgId}.user.{userId}.alerts` — تنبيهات النتائج الحرجة ومواعيد MAR وتنبيهات الدواء.
- **Outbound Webhooks:** توقيع `HMAC-SHA256` في الترويسة `X-Shifa-Signature` مع Timestamp لمنع Replay Attack، و3–5 محاولات إعادة إرسال بـ Exponential Backoff قبل النقل إلى `DLQ`.
