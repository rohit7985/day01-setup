# API Documentation — School ERP & HRMS (`/api/v1`)

**Version:** 0.1 (Phase 0 draft) · Date: 2026-12-19 · Status: **draft for review**
Related: `DECISIONS.md` (ADR-005 REST + Sanctum, ADR-002 tenancy, ADR-007 money), `SYSTEM_ARCHITECTURE.md` §4–5, `USER_ROLES_PERMISSIONS.md` §8 (enforcement chain), `SECURITY_POLICY.md` §5.

> **Source of truth:** the OpenAPI 3.1 document generated from code (l5-swagger) — this file is the
> human-readable companion. CI fails if an endpoint exists without a spec entry (SEC/API US-EN-3).
> All paths are relative to the base URL `https://<host>/api/v1`.

---

## 1. Conventions

| Topic | Rule |
|---|---|
| Auth | `Authorization: Bearer <sanctum-token>`; no cookies for API calls |
| Content type | `application/json; charset=utf-8` (except file upload `multipart/form-data`) |
| Tenancy | **Never send `school_id` to prove tenancy.** The active tenant comes from your token's membership context. A `school_id` field, where present, is a *selector* that must match an active membership, else `403` |
| IDs | Resource ids are integers in paths; business numbers (`invoice_number`, `receipt_number`) in payloads |
| Dates | ISO-8601 date `YYYY-MM-DD`; instants ISO-8601 UTC with `Z`; display timezone `Asia/Kolkata` |
| Money | **Strings with 2 decimals** in JSON (`"1234.50"`), currency `INR` — never floats |
| Pagination | Cursor/offset `?page=1&per_page=50` (max 100); response `meta: {current_page, per_page, total, last_page}`; **server-side filtering/sorting only** (`?sort=-created_at&filter[status]=active`) |
| Idempotency | Mutating endpoints accept `Idempotency-Key` header (24 h dedupe window) for POSTs that create money-side effects |
| Versioning | Breaking change ⇒ `/api/v2`; additive fields are non-breaking |
| Locale | `Accept-Language: en \| hi` (defaults to user profile locale); error messages localised |
| Rate limits | `X-RateLimit-Limit / -Remaining / -Reset`; `429` with `Retry-After` |

### Response envelope (success)
```json
{ "data": { … }, "meta": { … }, "links": { … } }
```
Single resources return the object in `data`. Collections return `data: []` + `meta`.

### Errors (RFC 7807-style `application/problem+json`)
```json
{
  "type": "https://host/api/v1/errors/validation",
  "title": "Validation failed",
  "status": 422,
  "detail": "The given data was invalid.",
  "instance": "/api/v1/fees/invoices",
  "errors": { "due_date": ["The due date must be in the future."] },
  "correlation_id": "3f6c…"
}
```
| HTTP | `type` suffix | When |
|---|---|---|
| 400 | `bad-request` | Malformed payload |
| 401 | `unauthenticated` | Missing/expired/revoked token |
| 403 | `forbidden` | Authenticated but not permitted (includes cross-tenant selector, feature gate off, plan limit) |
| 404 | `not-found` | Not found **or** outside your tenant scope (no existence leak) |
| 409 | `conflict` | State conflict (e.g. run already approved, duplicate receipt) |
| 422 | `validation` | Field validation; `errors` map per field, localised |
| 429 | `rate-limit` | Throttled |
| 500 | `server-error` | `detail` = generic; only `correlation_id` is safe to show |

### Feature & plan gates
Endpoints from a module not enabled for the school's plan return `403 type=feature-not-enabled` with `detail` naming the required tier (ADR-014). Limits (students/staff/branches) return `403 type=plan-limit-exceeded` with `detail` naming the limit.

---

## 2. Authentication

| Method | Path | Body | Notes |
|---|---|---|---|
| POST | `/auth/login` | `{email, password, mfa_code?}` | 401 on bad credentials (identical for unknown email); backoff per SEC-A-2 |
| POST | `/auth/logout` | — | revokes current token |
| POST | `/auth/logout-all` | — | revokes all tokens (also on password change) |
| POST | `/auth/password/forgot` | `{email}` | always `202` (no enumeration) |
| POST | `/auth/password/reset` | `{token, password}` | single-use |
| POST | `/auth/mfa/setup` | — | returns otpauth URI + QR; platform admin must complete |
| POST | `/auth/mfa/enable` | `{code}` | |
| GET | `/auth/me` | — | user, memberships `[{school_id, school_name, roles, permissions}]`, active tenant, plan flags |
| POST | `/auth/switch-tenant` | `{school_id}` | validates active membership (ADR-002) |
| GET/POST/DELETE | `/auth/tokens` | `{name}` | token management (device list) |

**First login (invited user):** `POST /auth/accept-invite {token, password}` → sets password, activates membership.

---

## 3. Endpoints by module

Legend: `看查看` = read · `✏` = create · `✎` = update · `🗑` = delete/void. All rows require the tenant-scoped permission named in brackets. Phase in parentheses.

### 3.1 Tenancy & platform admin — MVP
```
GET    /platform/dashboard                          [platform.dashboard]      (FR-ADM-1)
GET    /platform/schools?filter[status]             [platform.schools.view]
POST   /platform/schools                            [platform.schools.create]  → creates tenant + owner invite
POST   /platform/schools/{id}/suspend               [platform.schools.suspend] {reason}  (W11)
POST   /platform/schools/{id}/resume                [platform.schools.resume]
GET    /platform/plans                              [platform.plans.view]
PUT    /platform/plans/{id}                         [platform.plans.update]
GET    /platform/subscriptions                      [platform.subscriptions.view]
POST   /platform/support-access-grants              [platform.support.grant]  {school_id, justification, ttl_minutes}
GET    /platform/audit-logs                         [platform.audit.view]
GET    /platform/health                             (public, minimal)
```

### 3.2 School settings & academics — MVP
```
GET/PUT  /school/profile                            [school.view / school.update]          (FR-SCH-1)
GET/PUT  /school/settings                           [school.settings.view / .update]       (FR-TEN-4)
GET/POST /sessions                                  [academics.session.view / .manage]     (FR-ACA-1)
POST     /sessions/{id}/close                       [academics.session.manage]
GET/POST /classes, /sections, /subjects             [academics.manage]
POST     /sections/{id}/assign-class-teacher        [academics.manage]
GET/POST /teacher-assignments                       [academics.manage]
POST     /promotions/preview  ·  /promotions/commit [academics.promote]                    (W2, FR-ACA-4)
GET/POST /holidays                                  [academics.manage]
```

### 3.3 Admissions & students — MVP
```
GET/POST /admissions/enquiries                      [admissions.enquiry.view / .create]    (W3)
PATCH    /admissions/enquiries/{id}                 [admissions.enquiry.update]
GET/POST /admissions/applications                   [admissions.application.view / .create]
POST     /admissions/applications/{id}/transition   {to, reason?}  [admissions.application.transition]
POST     /admissions/applications/{id}/documents    [admissions.application.update] (multipart)
POST     /admissions/import                         [admissions.import]  → job → /jobs/{id} (US-OA-3)
GET/POST /students                                  [students.view / students.create]      (FR-STU-1)
GET      /students/{id}                             [students.view]  (profile + links)
PATCH    /students/{id}                             [students.update]
POST     /students/{id}/transfer-credentials        [students.tc]     → documents/{id}     (W9, US-OA-4)
GET      /students/{id}/history                     [students.view]  (attendance/fees/exam summary)
GET/POST /guardians, /students/{id}/guardians       [students.manage]
```

### 3.4 Attendance & leave — MVP
```
GET/POST /attendance?date=&section_id=              [attendance.mark]        (W4, US-TC-1)
POST     /attendance/bulk                           {date, section_id, status, student_ids}
POST     /attendance/corrections                    [attendance.request-correction]
POST     /attendance/corrections/{id}/decision      {decision, reason} [attendance.approve-correction]
GET      /attendance/report?from=&to=&section_id=   [attendance.report]      (+ .export)
GET/POST /employee-attendance                       [attendance.employee.manage]           (FR-ATT-4)
GET/POST /leave/types                               [leave.type.view / .manage]            (W5)
POST     /leave/requests                            [leave.apply]            (self)
GET      /leave/requests?filter[status]             [leave.view]
POST     /leave/requests/{id}/decision              {decision, remarks} [leave.approve]
POST     /leave/requests/{id}/cancel                [leave.cancel]
GET      /leave/ledger?employee_id=                 [leave.view]
```

### 3.5 Payroll — MVP (ADR-007)
```
GET/POST /payroll/components                        [payroll.component.view / .manage]
GET/POST /payroll/structures                        [payroll.structure.view / .manage]
PUT      /payroll/employees/{id}/structure          [payroll.assign]         (effective-dated)
GET/POST /payroll/rules?code=&effective_on=         [payroll.rules.view / .manage]   (W6 — configurable, never hardcoded)
POST     /payroll/runs                              {year, month}            [payroll.run]
GET      /payroll/runs/{id}                         [payroll.view]           (status + totals + exceptions)
POST     /payroll/runs/{id}/preview                 [payroll.run]            → computes items + computation snapshots
POST     /payroll/runs/{id}/approve                 [payroll.approve]        (preparer ≠ approver enforced)
POST     /payroll/runs/{id}/pay                     {mode, reference} [payroll.pay]
POST     /payroll/runs/{id}/lock                    [payroll.lock]
GET      /payroll/runs/{id}/payslips                [payroll.view]
GET      /payslips/{id}/download                    [payslip.download]       (PDF, audit-logged)
GET      /employees/{id}/payslips                   [self or payroll.view]
```

### 3.6 Fees & finance — MVP (money truth = webhook, ADR-007)
```
GET/POST /fees/types, /fees/structures               [fees.structure.view / .manage]   (W7)
POST     /fees/structures/{id}/assign               [fees.assign]
GET/POST /fees/concessions                          [fees.concession.view / .approve]
POST     /fees/invoices/generate                    {structure_id, period} [fees.invoice.generate]
GET      /fees/invoices?filter[status]=&filter[due_before]=  [fees.view]
POST     /fees/invoices/{id}/void                   {reason} [fees.invoice.void]        (void, never delete)
GET      /fees/invoices/{id}
POST     /fees/payments/offline                     {invoice_ids, amount, mode, reference} [fees.payment.record]
POST     /fees/payments/{id}/verify                 [fees.payment.verify]    (second approver, W7.6)
POST     /fees/payments/{id}/refund                 {amount, reason} [fees.refund]
GET      /fees/receipts/{id}/download               [fees.receipt.view]
POST     /fees/receipts/{id}/cancel                 {reason} [fees.receipt.cancel]
POST     /payments/orders                           {invoice_ids} → {order_id, amount, key}  (Razorpay order; client checkout)
POST     /payments/webhooks/razorpay                ← signed webhook (no auth; signature-verified, idempotent)
GET      /finance/reconciliation?date=              [finance.reconcile.view]
GET/POST /finance/income-categories, /expense-categories, /bank-accounts, /budgets   [finance.manage]  (Phase 4)
```

### 3.7 Examinations & timetable — Phase 5
```
GET/POST /examinations, /examinations/{id}/subjects  [exam.manage]
POST     /examinations/{id}/publish-schedule        [exam.manage]
GET/POST /marks?examination_id=&subject_id=         [marks.enter / marks.view]
POST     /marks/submit                              [marks.submit]
POST     /examinations/{id}/approve | /publish      [exam.approve / exam.publish]
POST     /marks/{id}/correction                     {reason, new_value} [exam.correct]   (W8)
GET      /report-cards?examination_id=              [reportcard.view]
GET      /report-cards/{id}/download                [reportcard.download]
GET/POST /timetables, /timetables/{id}/slots        [timetable.manage]
POST     /substitutions                             [timetable.substitute]
```

### 3.8 Communication, documents, portals — Phase 6
```
GET/POST /announcements                             [communication.announce]
GET/POST /notifications (inbox)                     [self]
POST     /conversations, /conversations/{id}/messages  [communication.thread]
GET/POST /document-templates                        [documents.template.manage]
POST     /documents/generate                        {template_code, entity_type, entity_id} [documents.generate]
GET      /documents/{id}/download                   [documents.download]
GET      /portal/children                           (guardian)  — R-PC scoped
GET      /portal/children/{id}/summary              (guardian/student) — R-SELF read-only
POST     /portal/consent                            {student_id, action: grant|withdraw}   (PRV-3)
POST     /portal/data-request                       {type: access|correction|erasure}      (PRV-4)
```

### 3.9 Cross-cutting
```
GET    /jobs/{id}                    [owner]  async job status (exports, imports, payroll preview)
GET    /exports/{id}/download        [*.export]  short-lived signed URL (PRV-8)
GET    /audit-logs?entity_type=&entity_id=   [audit.view]
GET    /openapi.json, /docs          (spec + Swagger UI; token required in prod)
```

---

## 4. Webhook contract (Razorpay → us) — ADR-007

**Endpoint:** `POST /api/v1/payments/webhooks/razorpay`

| Step | Requirement |
|---|---|
| 1 Signature | Verify `x-razorpay-signature` (HMAC-SHA256 of raw body with webhook secret) using **constant-time** comparison. Invalid → `401`, no processing |
| 2 Timestamp/replay | Reject events outside the tolerance window (default ±5 min) |
| 3 Parse | Read `event`, `payload.payment.entity` |
| 4 Idempotency | Upsert by `payments(school_id, gateway_payment_id)` — **duplicate delivery is a no-op** (`200` with `duplicate: true`) |
| 5 Transition | `pending → success` / `failed`; write allocations; issue receipt; all in **one DB transaction** |
| 6 Side effects | Notifications, cache invalidation dispatched **after** commit (queued) |
| 7 Response | Always `200` for handled/duplicate; `400` for unverifiable signature; failures go to a retry queue with alerting |
| 8 Evidence | Store redacted raw payload (`raw_webhook`) + signature for audit |

**Client callback (`/payments/callback`) is display-only:** it polls `GET /payments/{id}` for status and **never** writes money state. Refund webhooks follow the same 1–7 pattern against `refunds(gateway_refund_id)`.

---

## 5. Representative payloads

**Create an offline payment**
```http
POST /api/v1/fees/payments/offline
Idempotency-Key: 9f2c…
{ "invoice_ids": [1042], "amount": "3500.00", "mode": "cash",
  "reference": "CASH-2026-0412", "paid_at": "2026-12-19T10:15:00+05:30" }
→ 201 { "data": { "id": 88, "payment_number": "RCPT-2026-000912",
        "status": "pending_verification", "invoice_status": "partially_paid" } }
```

**Payroll preview (excerpt)**
```http
POST /api/v1/payroll/runs/55/preview
→ 200 { "data": { "id": 55, "status": "previewed",
        "totals": { "gross": "1284500.00", "deductions": "186320.50", "net": "1098179.50" },
        "exceptions": [ { "employee_id": 12, "code": "BANK_DETAILS_MISSING" } ],
        "items": [ { "employee_id": 7, "component_code": "epf_employee",
                     "amount": "1800.00",
                     "computation": { "base": "15000.00", "rate": "12.00",
                                      "formula_version": "v1", "rule_codes": ["epf_employee_rate@2026-04-01"] } } ] } }
```

**Cross-tenant attempt**
```http
GET /api/v1/students/9876     (token belongs to school 1; student 9876 belongs to school 2)
→ 404 { "type": "…/errors/not-found", "title": "Not found" }     // never 200, never another tenant's data
```

---

## 6. Rate limits, caching & performance

| Surface | Limit |
|---|---|
| Login / password / OTP | 5/min per IP, 5/15 min per account → `429` |
| Writes | 120/min per token |
| Expensive reports/exports | 10/min per token; run as jobs above 10k rows |
| Lists | default 50, max 100 per page; `ETag`/`Cache-Control: private, max-age=15` on reference-data GETs |
| Targets | p95 < 500 ms for ≤100-row lists (NFR-2); payloads ≤ 50 KB for common lists (PRD §8) |

---

## 7. Generation & drift control

1. Attributes/annotations on controllers + FormRequest → l5-swagger generates `openapi.yaml`.
2. CI: regenerate spec → `git diff --exit-code` on the committed spec (drift = failure) and validate with an OpenAPI linter.
3. E2E contract check: a subset of Playwright tests asserts response shapes against the spec.
4. Every endpoint documents: permission required, plan tier, idempotency behaviour, and its FR id — enforced by a custom lint rule in review.
