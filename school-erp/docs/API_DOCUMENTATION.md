# API Documentation — School ERP & HRMS (`/api/v1`)

**Version:** 0.2 · Updated: 2026-12-23 · Status: §1–3.1, 3.9, 6, 7 describe the running Phase 1 API; the other modules are the plan
Related: `DECISIONS.md` (ADR-005 REST + Sanctum, ADR-002 tenancy, ADR-007 money), `SYSTEM_ARCHITECTURE.md` §4–5, `USER_ROLES_PERMISSIONS.md` §8 (enforcement chain), `SECURITY_POLICY.md` §5.

> **Source of truth:** the OpenAPI 3.1 document generated from code (`docs/openapi.json`, dedoc/scramble) — this file is the
> human-readable companion. CI fails if an endpoint exists without a spec entry (SEC/API US-EN-3).
> All paths are relative to the base URL `https://<host>/api/v1`.

---

## 1. Conventions

| Topic | Rule |
|---|---|
| Auth | API clients: `Authorization: Bearer <token>`. Web app: header `X-Client: web` and an HttpOnly cookie the server sets (ADR-005). Tokens last 12 hours |
| Content type | `application/json; charset=utf-8` (except file upload `multipart/form-data`) |
| Tenancy | **Never send `school_id` to prove tenancy.** The active school is stored with your token and changes only through `POST /auth/switch-tenant`. A `school_id` you send can only confirm it; anything else is `403 tenant-mismatch` |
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
  "code": "validation",
  "title": "Validation failed",
  "status": 422,
  "detail": "The given data was invalid.",
  "instance": "/api/v1/fees/invoices",
  "errors": { "due_date": ["The due date must be in the future."] },
  "correlation_id": "3f6c…"
}
```
`code` is stable and safe to branch on; `title` and `detail` are translated.

| HTTP | `code` | When |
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
Endpoints from a module not enabled for the school's plan return `403 feature-not-enabled` (ADR-014). Limits return `403 plan-limit-exceeded`. Branches and students are counted today; staff join in Phase 3. After a subscription expires, reads work and writes are refused.

---

## 2. Authentication

| Method | Path | Body | Notes |
|---|---|---|---|
| POST | `/auth/login` | `{email, password, mfa_code?, recovery_code?, device_name?}` | the same 401 for an unknown email and a wrong password; `mfa-required` asks for a code |
| POST | `/auth/logout`, `/auth/logout-all` | — | ends this session / every session |
| GET | `/auth/me` | — | person, schools they belong to, active school with permissions and plan |
| POST | `/auth/switch-tenant` | `{school_id}` | needs an active membership (ADR-002) |
| PATCH | `/auth/profile` | `{name?, phone?, locale?}` | |
| POST | `/auth/password/forgot` | `{email}` | always `202` |
| POST | `/auth/password/reset` | `{email, token, password}` | single use; ends every session |
| POST | `/auth/password/change` | `{current_password, password}` | ends the other sessions |
| POST | `/auth/invitations/preview`, `/auth/accept-invite` | `{token, …}` | join a school; links last 7 days and work once |
| POST | `/auth/mfa/setup`, `/enable`, `/disable`, `/recovery-codes` | password or code | platform administrators must enrol before anything else opens |
| GET, DELETE | `/auth/tokens`, `/auth/tokens/{session}` | — | signed-in devices |

---

## 3. Endpoints by module

Legend: `看查看` = read · `✏` = create · `✎` = update · `🗑` = delete/void. All rows require the tenant-scoped permission named in brackets. Phase in parentheses.

### 3.1 Tenancy & platform admin — MVP
```
GET    /platform/dashboard                          [platform.dashboard]
GET    /platform/schools                            [platform.schools.view]       ?search, status, sort, page
POST   /platform/schools                            [platform.schools.create]     school + trial + default roles + owner invitation (W1)
GET    /platform/schools/{id}                       [platform.schools.view]
POST   /platform/schools/{id}/suspend               [platform.schools.suspend]    {reason}; ends every session in that school (W11)
POST   /platform/schools/{id}/resume                [platform.schools.resume]
POST   /platform/schools/{id}/owner-invitation/resend [platform.schools.create]
PUT    /platform/schools/{id}/subscription          [platform.subscriptions.update]
GET    /platform/subscriptions                      [platform.subscriptions.view]
GET    /platform/plans                              [platform.plans.view]
PUT    /platform/plans/{id}                         [platform.plans.update]
GET/POST /platform/support-access-grants            [platform.support.grant]
POST   /platform/support-access-grants/{id}/activate · DELETE …/{id}   [platform.support.grant]
GET    /platform/tickets · PATCH /platform/tickets/{id}   [platform.tickets.view / .update]
GET    /platform/audit-logs                         [platform.audit.view]
GET    /platform/health                             [platform.health.view]   service detail
GET    /health                                      (public)                 up or down only
```

### 3.2 School setup and access — running since Phase 1
```
GET    /dashboard                                   counts limited to what the person may see
GET/PUT  /school/profile                            [school.view / school.update]          (FR-SCH-1)
PUT    /school/branding · POST /school/logo         [school.branding.update]               (FR-TEN-2)
GET    /school/logo                                 any member
GET/PUT  /school/settings                           [school.settings.view / .update]       (FR-TEN-4)
GET    /school/setup · POST /school/setup/complete  [school.update]                        (W1)
GET/POST /branches · PATCH /branches/{id}           [branch.view / .create / .update]      (FR-TEN-3)
GET    /members · PUT /members/{id}/roles, /status  [member.view / member.manage]
GET/POST /invitations · POST /{id}/resend · DELETE /{id}   [member.view / member.manage]
GET    /roles, /permissions · POST/PATCH/DELETE /roles     [role.view / role.manage]
GET    /roles/assignable                            [member.manage]   only roles this person may give
GET    /subscription                                [subscription.view]
GET/POST /support-tickets                           [support_ticket.view / .create]
GET    /audit-logs                                  [audit.view]
```

### 3.2b Academic setup — running since Phase 2 (FR-ACA-*)
Reading needs `academic_structure.view`; the permission shown is for writing.
```
GET/POST /academic-sessions · PATCH /{id}           [academic_session.manage]   POST copy_from copies classes, sections, subjects
POST     /academic-sessions/{id}/activate           [academic_session.manage]   closes the running year for good
GET/POST /classes · GET/PATCH/DELETE /{id}          [class.manage]              ?filter[session]=, default the running year
PUT      /classes/{id}/subjects                     [subject.manage]            replaces the whole list
POST     /classes/{id}/sections · PATCH/DELETE /sections/{id}   [section.manage]
PUT      /sections/{id}/class-teacher               [class_teacher.assign]      user_id null = nobody
POST     /sections/{id}/teachers · DELETE /teacher-assignments/{id}   [subject_teacher.assign]
GET      /teachers                                  people who may be assigned
GET/POST /subjects, /streams, /holidays · PATCH/DELETE /{id}   [subject.manage / stream.manage / holiday_calendar.manage]
```
```
GET      /promotions?class_id=&to_session_id=      [promotion.run]   who is waiting, with a proposal for each (W2, FR-ACA-4)
POST     /promotions                                [promotion.run]   writes the next year's enrolments, all or none
POST     /sections/{id}/roll-numbers                [roll_number.assign]
```
Exact parameters and bodies are in `openapi.json`.

### 3.3 Admissions & students — running since Phase 2
Teachers receive only the students of their own sections (R-CT). Another school's id is always `404`.
```
GET/POST /enquiries · PATCH /{id}                   [enquiry.view / .create]                (W3)
POST     /enquiries/{id}/application                [enquiry.convert]       opens an application from it
GET/POST /applications                              [application.view / .create]
GET/PATCH /applications/{id}                        [application.view / .update]   `next` lists the steps open now
POST     /applications/{id}/submit, /withdraw       [application.update]
POST     /applications/{id}/verify, /assess         [admission_document.verify]
POST     /applications/{id}/approve, /reject        [application.approve / .reject]   a rejection needs a reason
POST     /applications/{id}/enrol                   [admission.enroll]      creates the student (FR-ADM2-4)
POST     /applications/{id}/documents · GET/DELETE …/{doc}   [application.update; reading: application.view]
PATCH    /applications/{id}/documents/{doc}         [admission_document.verify]
GET      /document-requirements                     [application.view]      changes: [school.settings.update]
GET/POST /students · GET/PATCH /students/{id}       [student.view / .create / .update]      (FR-STU-1)
GET      /students/export                           [student.export]        Excel
GET      /students/import/template                  [admission.bulk_import]
POST     /students/import · GET …/{id} · POST …/{id}/confirm   [admission.bulk_import]   check, then admit in the background
PUT      /students/{id}/place                       [student.transfer]      another section or roll number
POST     /students/{id}/leave, /return              [student.deactivate]    (W9, without the certificate)
POST     /students/{id}/guardians · PATCH/DELETE …/{guardian}  [student.update]
PUT      /students/{id}/guardians/{guardian}        [student.sibling_link]  link a known guardian
PUT      /students/{id}/consents                    [student.update]
GET/POST/DELETE /students/{id}/photo                [student.view; changes: student.update]
GET/POST /students/{id}/documents · GET/PATCH/DELETE /student-documents/{id}   [student.document.upload]
GET      /reports/strength                          [report.view_basic]     …/export needs [report.export]
GET      /reports/register?filter[kind]=admitted|left   [admission_register.view]   …/export needs [report.export] as well
```

### 3.4 Attendance — running since Phase 2
```
GET      /attendance?section_id=&date=              [attendance.view]         one section on one day, with its state (W4)
PUT      /attendance                                [attendance.mark]         class teacher or office; whole list or a part
GET      /attendance/overview?date=                 [attendance.view]         every section the person may see
GET      /attendance/month?section_id=&month=       [attendance.view]         …/export needs [attendance.export]
GET/POST /attendance/corrections                    [attendance.view / .correct]
PUT      /attendance/corrections/{id}               [attendance.correct.approve]   not by the person who asked
GET      /students/{id}/attendance                  [attendance.view]
```

### 3.4b Employee attendance & leave — Phase 3
```
GET/POST /employee-attendance                       [employee_attendance.view / .mark]      (FR-ATT-4)
GET/POST /leave/types                               [leave.type.manage]                     (W5)
POST     /leave/requests                            [leave.request.self]
GET      /leave/requests?filter[status]             [leave.view_all]
POST     /leave/requests/{id}/decision              {decision, remarks} [leave.approve / .reject]
POST     /leave/requests/{id}/cancel                [leave.request.self]
GET      /leave/ledger?employee_id=                 [leave.view_all]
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
GET    /docs/api                     (development only)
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
| Failed sign-ins | 5 per minute per address and 5 per 15 minutes per account → `429` with `Retry-After` |
| All sign-in, reset and invitation requests | 60 per minute per address (`AUTH_REQUESTS_PER_MINUTE`), since a whole school often shares one |
| Password reset emails | 5 per minute per address, 3 per 15 minutes per email |
| Reads / writes | 300 / 120 per minute per person |
| Expensive reports/exports | 10/min per token; run as jobs above 10k rows |
| Lists | default 50, max 100 per page; `ETag`/`Cache-Control: private, max-age=15` on reference-data GETs |
| Targets | p95 < 500 ms for ≤100-row lists (NFR-2); payloads ≤ 50 KB for common lists (PRD §8) |

---

## 7. Generation & drift control

1. `php artisan openapi:export` reads routes, form requests and resources and writes `docs/openapi.json`. It needs a migrated database.
2. CI regenerates the file and runs `git diff --exit-code`; any difference fails the build.
3. Each operation carries `x-permission` and, for plan modules, `x-feature`, taken from the route's own middleware.
4. In development the same document is browsable at `/docs/api`. It is closed in production.
