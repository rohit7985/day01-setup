# System Architecture — School ERP & HRMS

**Version:** 0.2 · Updated: 2026-12-23 · Status: **draft for review**
Related: `DECISIONS.md` (ADR-001…015 — this document *implements* those decisions), `DATABASE_DESIGN.md`, `SRS.md` §2.1, `SECURITY_POLICY.md`, `DEPLOYMENT_GUIDE.md`, `API_DOCUMENTATION.md`.

---

## 1. Architectural drivers (from ADRs)

| # | Driver | Decision |
|---|---|---|
| 1 | Small team, fast iteration, one deployment target | **Modular monolith** (ADR-001) |
| 2 | Many small tenants, strong isolation, cheap ops | **Shared DB + `school_id` scoping** (ADR-002) |
| 3 | Predictable stack, long support | Laravel 13 / PHP 8.4, MySQL 8.4, Redis (ADR-003) |
| 4 | Server-rendered would fight a rich SPA | React 19 SPA served separately (ADR-004) |
| 5 | Money must be provable | `DECIMAL(12,2)`, webhook-only success, immutable runs (ADR-007) |
| 6 | Statutory rules change | **Effective-dated, tenant-configurable rules — nothing hardcoded** |
| 7 | Background work (exports, payroll, notifications) | Redis queues + scheduler (ADR-008) |
| 8 | Files are private (DPDP) | S3-compatible private buckets + signed URLs (ADR-009) |
| 9 | No government API claims | Exports as spreadsheets/PDF the school submits (ADR-015) |

**Quality attribute scenarios (measured, not aspirational):** see NFR-1…12 in `PRODUCT_REQUIREMENTS.md` §4; each has a verification hook in `TESTING_STRATEGY.md`.

---

## 2. System context

```
                ┌──────────────────────────────┐
   Parents/     │   Browser SPA (React 19)     │      Staff (desktop/
   Students ───▶│   served by Nginx as static  │◀───── low-end Android)
                └──────────────┬───────────────┘
                               │ HTTPS / JSON  /api/v1
                ┌──────────────▼───────────────┐
                │   Laravel 13 modular monolith│
                │   (php-fpm behind Nginx)     │
                │   + queue worker + scheduler │
                └──┬───────┬────────┬─────────┘
                   │       │        │
             ┌─────▼─┐ ┌───▼──┐ ┌───▼──────────────────────────┐
             │MySQL  │ │Redis │ │ S3-compatible object store   │
             │ 8.4   │ │cache │ │ (documents, exports, photos) │
             │(primary│ │queue │ └──────────────────────────────┘
             │ data) │ └──────┘
             └───────┘
                   │
        ┌──────────▼───────────┐
        │ External: Razorpay   │  webhooks → /api/v1/webhooks/razorpay (signed, idempotent)
        │ Email / SMS / WhatsApp│  providers (sub-processors)
        │ Error tracking       │  scrubbed of PII
        └──────────────────────┘
```

Actors: **Platform super admin**, **school staff (admin/teacher/HR/accountant)**, **parents/students**, **our own ops (on-call)**.

---

## 3. Application structure — modular monolith (ADR-001)

```
app/
├── Domain/                     # business capability modules (one folder each)
│   ├── Tenancy/      (schools, branches, subscriptions, feature flags)
│   ├── Identity/     (users, memberships, auth, MFA, RBAC glue)
│   ├── Academics/    (sessions, classes, sections, subjects, promotion)
│   ├── Admissions/   (enquiries, applications, documents)
│   ├── Students/     (profiles, enrollments, guardians, TC)
│   ├── Attendance/   (daily/period marking, corrections, shifts)
│   ├── Leave/        (types, requests, approvals, ledger)
│   ├── Payroll/      (structures, rules, runs, payslips)
│   ├── Fees/         (structures, invoices, payments, refunds, receipts)
│   ├── Examinations/ (exams, marks, grading, report cards)      [Phase 5]
│   ├── Timetable/    (periods, slots, substitutions)            [Phase 5]
│   ├── Communication/(announcements, notifications, messages)  [Phase 6]
│   ├── Documents/    (templates, generation)                    [Phase 6]
│   ├── Transport/ Library/ Inventory/ FrontOffice/              [Phase 7]
│   └── Platform/     (audit, support tickets, export jobs, health)
│       └── each: Actions/  Queries/  Policies/  Events/  DTOs/  Jobs/
├── Http/
│   ├── Controllers/Api/v1/…   # thin: validate → call Action/Query → respond
│   ├── Requests/              # FormRequest validation (strict, typed)
│   ├── Resources/             # API Resources (shape of JSON)
│   └── Middleware/             # ResolveTenant, EnsurePermission, EnsureFeatureGate
├── Support/                   # money, dates, i18n helpers, redaction
└── Providers/
```

**Built so far:** `Tenancy`, `Identity`, `Platform`, `Academics`, `Students`, `Admissions`, `Attendance` (students only). Each later module is added in its phase.

**Module rules (enforced by architecture tests):**
1. Controllers contain **no** business logic and **no** queries beyond calling an Action/Query class.
2. State transitions happen only in Action classes (`WORKFLOWS.md`).
3. Cross-module reads go through the other module's Query/Action — no reaching into another module's internals (`ModuleDependencies` test).
4. Modules own their tables; a module may read another's table only through its public API. Shared kernels (Money, Audit, Tenancy) live in `Support/`.
5. One module = one migration prefix + one route folder + one permission group → keeps ADR-014 tier gating mechanical.

**Why not microservices (ADR-001):** one deployment, one transactional DB, no distributed-consistency problem for money, single team. Module boundaries are the *future* seams; extracting a service later is a decision with its own ADR, not a default.

---

## 4. Request lifecycle (authoritative sequence)

```
1  Client sends  POST /api/v1/fees/invoices  + Bearer token
2  Nginx        TLS, size limits, rate limit, security headers        (SEC-*)
3  Laravel      route → middleware stack:
3a   auth:sanctum            → identity, token validity, logout-all check
3b   tenant.resolve          → active school stored on the token, membership re-checked;
                             a client-sent school_id may only confirm it (ADR-002, 005)
3c   feature.gate            → subscription plan module flag (ADR-014)
3d   permission:*            → permission read from the database for this person in
                             this school (tenant-scoped roles, ADR-006)
3e   policy + FormRequest    → per-action policy, strict validation
4  Query       scoped by SchoolScope global scope (BelongsToSchool)
5  Action      domain logic / state transition / money math (DECIMAL)
6  audit_logs  append-only row for privileged/financial action (NFR-11)
7  Resource    stable JSON shape (API_DOCUMENTATION.md) → HTTP 2xx/4xx
8  Frontend    TanStack Query cache invalidation + RHF/Zod form errors
```

**Failure rules:** any missing context ⇒ deny (401/403/404); validation errors return RFC-7807-style problem details with field messages in the active locale; 5xx returns a correlation id only (no stack traces, `APP_DEBUG=false`).

**Background work:** `Job` payload always carries `school_id`; `handle()` re-establishes tenant context and re-checks bindings before touching data (ADR-002) — because a queued job runs outside the HTTP trust boundary.

---

## 5. Key subsystems

### 5.1 Tenancy & isolation (ADR-002) — the highest-risk subsystem
- `SchoolScope` global scope via `BelongsToSchool` on every tenant model; **missing scope = architecture test failure**.
- Tenant context is a request-scoped value object (membership id, school id, role set, plan flags), built once in `tenant.resolve`, readable by Actions/Queries/Jobs, **never** settable from request input.
- Cache keys `school:{id}:{namespace}`, storage keys `schools/{id}/…`, exports stamped with tenant metadata.
- Background: jobs rehydrate context; scheduled jobs iterate schools explicitly (one context per school, never "all rows").
- **Verification:** automated isolation suite over every route (`TESTING_STRATEGY.md` §3).

### 5.2 Identity & authorization (ADR-006, `USER_ROLES_PERMISSIONS.md`)
`auth:sanctum` → Spatie permissions (roles are tenant-scoped rows) → policies → query scopes → record-level rules (R-CT, R-PC, R-SELF, R-CONF, R-EXM, R-SUP). Deny-by-default; UI hiding is never the control.

### 5.3 Money & finance (ADR-007)
- `DECIMAL(12,2)` everywhere; no floats in code paths (`Money` value object, integer-paise internally, decimal at rest).
- Payment truth = **webhook only**: signature → timestamp tolerance → idempotent upsert on `gateway_payment_id` → allocations → receipt. Client callbacks only trigger a status *refresh*.
- Immutable after commit: `payroll_runs` locked post-approval; `payments` never edited (refunds are new rows); receipts cancelled, not deleted.
- Reconciliation job daily: gateway statement ↔ `payments` ↔ allocations; mismatches → report, never silent fixups.

### 5.4 Payroll engine (configurable rules, ADR-007 / `MARKET_RESEARCH.md` §4)
```
employee ──▶ salary structure (effective-dated)
                │
                ├─▶ components (earning/deduction, formula: fixed | % of base | computed)
                ├─▶ attendance/LWP input (days worked)
                └─▶ payroll_rules (effective-dated: EPF, ESI, PT, bonus, gratuity, …)
                            │
                            ▼
        run(period) = deterministic compute ──▶ payroll_items.computation{base, rate, days, formula_version}
                            │
                            ▼  preview → approve (immutable) → pay → lock
```
Rules are **data**: seeded defaults (e.g. EPF 12%/8.33%/0.5%, ESI 3.25%/0.75% — sources in `REGULATORY_RAW.md` §D) that a school/admin can override with effective dates. **No statutory number appears as a literal in a calculation.** Historical runs re-derive from their own snapshot (auditability).

### 5.5 Notifications (multi-channel)
Template (en+hi) → audience resolved **server-side** from scopes → channel adapters (in-app always; email/SMS/WhatsApp when configured) → per-recipient delivery rows → retries/backoff → per-tenant cost counters + caps. PII minimised in bodies; no PII in URLs.

### 5.6 Documents & files (ADR-009, DomPDF, Laravel Excel)
Private bucket by default; signed URLs short-lived and policy-checked; uploads allowlisted (extension + MIME + magic bytes); templates are code-owned (no user Blade injection); generated PDFs/XLSX are jobs with tenant stamps; exports are permission-gated and audited. **Today** student, attendance and report exports are built inside the request; the student import runs as a job (ADR-017).

### 5.7 Audit & observability
- `audit_logs` append-only (actor, school, IP, entity, before/after diff), indexed `(school_id, created_at, entity_type, entity_id)`; **no update/delete API** (arch test).
- Structured logs with a **redaction layer** (canary test proves no PII).
- Metrics: request latency p50/p95, queue depth/lag, failed jobs, webhook failures, 4xx/5xx rates, export durations; health endpoint + `system_health_checks` table for scheduled probes (DB, Redis, storage, queue).
- Error tracking with scrubbing; correlation id on every 5xx.

### 5.8 Internationalisation, time, currency (ADR-010)
`en` + `hi` message catalogs (100% MVP strings, NFR-7); locale per user with school default; all instants stored UTC, displayed `Asia/Kolkata`; all money INR; date pickers and formats follow locale; missing translation = S3 bug.

---

## 6. Frontend architecture (ADR-004)

```
src/
├── app/            router (react-router-dom 7), providers, error boundaries
├── features/       one folder per domain module (mirrors app/Domain)
│   └── <feature>/  api.ts (TanStack Query hooks) · components/ · pages/ · schemas.ts (Zod)
├── shared/         ui/ (shadcn/ui), lib/ (auth, tenant context, http client), i18n/, hooks/
└── styles/         Tailwind 4 tokens (brand colours from tenant settings)
```

- **Data:** TanStack Query for server state (keyed `['school', id, …]`), RHF + Zod for forms, optimistic updates only where safe (never for money).
- **Auth:** token stored in memory + refresh/session strategy per `SECURITY_POLICY.md` §2; role/permission checks are *convenience* mirrors of server rules (SEC-Z-6).
- **Tenant:** school context resolved from the authenticated session, not from a URL the user can edit.
- **Performance:** route-level code splitting, list payloads ≤ 50 KB, first meaningful content < 3 s on 3G (NFR-3), Lighthouse budgets in CI.
- **Accessibility:** WCAG 2.2 AA (NFR-6) — keyboard navigability and focus management tested in E2E.
- **i18n:** no hardcoded user-facing strings (lint rule); `en`/`hi` catalogs generated from source.

---

## 7. Data & integration view

| Integration | Direction | Mechanism | Failure handling |
|---|---|---|---|
| Razorpay orders/payments | out | HTTPS API (server-side secret) | Order remains `pending`; retry; no local success claim |
| Razorpay webhooks | in | Signed POST, timestamp tolerance, idempotency key | Reject bad signature; replay window; dead-letter + alert |
| Email | out | Provider API/SMTP | Retry/backoff; bounce recorded; template errors block send |
| SMS / WhatsApp | out | Provider API | Same; per-tenant caps (`WORKFLOWS` W10) |
| Storage | both | S3-compatible SDK | Retries; signed URL expiry; no public ACLs |
| UDISE+/CBSE | out (manual) | CSV/XLSX/PDF the school uploads/submits (**no government API claim**, ADR-015) | Validation report before download |
| Error tracking | out | SDK with scrubbing | Scrub failure = release blocker |

**Data ownership:** MySQL is the single source of truth; Redis is cache+queues only (never authoritative); object storage holds files only; the SPA holds no authoritative state.

---

## 8. Deployment view (summary — detail in `DEPLOYMENT_GUIDE.md`)

| Environment | Composition |
|---|---|
| Local (dev) | Docker Compose: nginx, php-fpm app, queue worker, scheduler, mysql 8.4, redis, minio |
| CI | GitHub Actions: lint → typecheck → Pest (incl. isolation suite) → build SPA → image build → Trivy/gitleaks |
| Staging | Same images as prod, masked data, DAST smoke target |
| Production | Same images + prod env: nginx (TLS, rate limits), app (horizontal), workers, mysql (backups + PITR where available), redis, S3 bucket; nightly encrypted dumps; RPO ≤ 24 h / RTO ≤ 4 h |

Scaling: stateless php-fpm behind nginx (add replicas), workers scaled per queue, MySQL vertical-first with read replica as a *future* option, Redis per-purpose separation (cache vs queue).

---

## 9. Cross-cutting concerns checklist

| Concern | Approach | Doc |
|---|---|---|
| Security | OWASP ASVS L1, deny-by-default, MFA for platform admin | `SECURITY_POLICY.md` |
| Privacy | inventory, consent, retention/erasure, no Aadhaar/biometrics | `PRIVACY_REQUIREMENTS.md` |
| Tenancy | server-derived context + global scope + isolation suite | ADR-002, `TESTING_STRATEGY.md` §3 |
| Money | decimal, webhook-only, immutable, reconciled | ADR-007 |
| Configurability | effective-dated rules; no hardcoded statutory values | ADR-007, `REGULATORY_RAW.md` |
| Availability | 99.5% (NFR-1), health checks, backups, runbooks | `DEPLOYMENT_GUIDE.md` |
| Performance | p95 < 500 ms lists, pagination, eager loading, budgets in CI | NFR-2, `TESTING_STRATEGY.md` §7 |
| i18n | en+hi catalogs, Asia/Kolkata, INR | ADR-010 |
| Extensibility | module folders + feature flags → new phases plug in | ADR-014 |

---

## 10. Architecture decision record index
See `DECISIONS.md`: ADR-001 monolith · 002 tenancy · 003 Laravel/PHP · 004 React SPA · 005 API/Sanctum · 006 RBAC · 007 money · 008 queues · 009 files · 010 i18n · 011 security · 012 testing · 013 deployment · 014 tiers · 015 no gov-API claims · 016 academic structure · 017 students, admissions, attendance. **This document must be updated in the same PR as any ADR status change.**
