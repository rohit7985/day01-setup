# Architectural Decisions (ADR Log)

Project: School ERP & HRMS — Multi-tenant SaaS for Indian private schools (Classes 1–12)
Status: Phase 0 (Planning) — awaiting approval before implementation
Last updated: 2026-12-18

This file is the **anchor document** for all other planning documents. Every significant technical
choice is recorded here as an Architecture Decision Record (ADR). Future AI coding sessions must
read this file first and must not contradict an accepted decision without adding a new ADR that
supersedes it.

---

## ADR-001: Modular monolith (not microservices)

**Status:** Accepted
**Context:** Small team, early product, need fast iteration and simple operations for a
subscription SaaS with limited technical resources on the customer side.
**Decision:** Single Laravel application organised into business-domain modules
(`app/Domain/<Domain>/`; path fixed 2026-12-23, earlier drafts said `app/Modules/`), with domain logic in Services/Actions, thin controllers, and
event-driven background processing via Laravel Queues.
**Consequences:** Simple deployment and debugging; module boundaries enforced by convention and
architectural tests; may split out a service later (e.g., AI) only when justified.

## ADR-002: Shared-database multi-tenancy with `school_id` scoping

**Status:** Accepted
**Context:** Thousands of small schools, each with hundreds to a few thousand students. Per-schema
or per-instance tenancy would be operationally heavy and costly at this scale.
**Decision:**
- Single database, every tenant-owned table carries a non-null `school_id` FK.
- Tenant scope is resolved server-side from the **authenticated user's membership**, never from a
  client-supplied tenant id alone. A `school_id` in a request is accepted only after verifying the
  user's membership for that school.
- Global scopes (`SchoolScope`) applied via a `BelongsToSchool` trait; enforced centrally so
  forgotten scoping fails loudly in tests.
- Composite unique constraints are tenant-scoped (e.g., `unique(['school_id', 'admission_number'])`).
- Cache keys, queue payloads, file-storage paths (`schools/{id}/...`), exports and reports are all
  tenant-prefixed.
**Consequences:** Simple schema and migrations; cross-tenant leakage is the top risk class —
mitigated by automated tenant-isolation tests (see TESTING_STRATEGY.md).
**Rejected alternatives:** Schema-per-tenant (heavy migrations/ops), DB-per-tenant (backup/ops
complexity, cost) — revisit only if a large enterprise customer requires hard isolation.

## ADR-003: Laravel 13 + PHP 8.4 baseline

**Status:** Accepted · **Revised 2026-12-20** (supersedes the original Laravel 12 pin; owner-approved
during the Phase 0 → Phase 1 gate, before any application code existed)

**Context (verified via Packagist, 2026-12-18 and re-verified 2026-12-20):** the original spec
required Laravel 12. Laravel 13 is current (v13.48.0) and Laravel 12 is in security-fix-only phase
(EOL ~Feb 2027). Because zero code existed at the decision point, switching majors was near-zero
cost versus a mid-project migration. Companion packages verified compatible with **both** majors:

| Package | Verified version (2026-12-18 / 12-20) | Constraint |
|---|---|---|
| laravel/framework | v13.48.0 (Laravel 13 line) | php ^8.3 |
| laravel/sanctum | v4.5.0 | illuminate ^12.0\|^13.0 |
| laravel/horizon | v5.52.0 | illuminate ^12.0\|^13.0 |
| spatie/laravel-permission | v8.6.5 | illuminate ^12.0\|^13.0, php ^8.3 |
| maatwebsite/excel (Laravel Excel) | v4.0.8 | illuminate ^12.0 \|\| ^13.0, php ^8.3 |
| dompdf/dompdf | v3.1.6 | php ^7.1\|^8.0 |
| darkaonline/l5-swagger (OpenAPI) | v12.0.1 | laravel ^12.1\|\|^13.0 — **not used**, replaced by dedoc/scramble (ADR-005) |
| razorpay/razorpay | v2.9.4 | php >=7.3 (framework-agnostic) |
| pestphp/pest | v5.4.0 | **php ^8.4** (Pest 4.x needed if PHP 8.3 is used) |

**Decision:** Use **Laravel 13**. Pin **PHP 8.4** in Docker/CI so Pest 5 and current tooling work;
local host PHP 8.5 is acceptable for development. Commit `composer.lock`.
**Consequences:** the planned "Laravel 12 → 13 upgrade" task is void (done at birth). The rule
stands for future majors: **never silently mix majors** — a new ADR is required for any framework
major bump, with the same compatibility table re-verified.

## ADR-004: Frontend — React 19 + Vite + Tailwind 4 + shadcn/ui, SPA served separately

**Status:** Accepted
**Context (verified 2026-12-18 via npm):** react 19.3.1, vite 8.4.4, tailwindcss 4.3.5,
react-router-dom 7.18.8, @tanstack/react-query 5.108.8, react-hook-form 7.93.0, zod 4.6.7,
recharts 3.11.3, typescript 7.1.2, shadcn CLI 4.24.1.
**Decision:** TypeScript SPA under `frontend/`, built by Vite, served by Nginx (or Vite dev
server in development) and talking to `/api/v1`. Data fetching exclusively through TanStack Query;
forms via React Hook Form + Zod (verify `@hookform/resolvers` version supports zod v4 at install
time — if not, pin zod v3 for the resolver and note it here).
**Consequences:** API-first design keeps door open for future mobile app; no SSR complexity.
**Recorded at scaffold (2026-12-23):** TypeScript is pinned to the 6.0 line, not 7.1, until the lint
tooling supports 7. `@hookform/resolvers` 7 works with zod 4. Components are written on Radix
primitives with Tailwind tokens; the shadcn CLI is not used. Mukta is self-hosted for Latin and Devanagari.

## ADR-005: REST API versioned at `/api/v1`, Sanctum token auth

**Status:** Accepted
**Decision:** Sanctum personal access tokens everywhere, valid 12 hours. All routes under `/api/v1`.
**Decided at scaffold (2026-12-23):**
- API clients send `Authorization: Bearer`. The web app sends `X-Client: web` and gets the same token
  in an HttpOnly, Secure, SameSite=Strict cookie (`erp_token`, path `/api`), so scripts can never read
  it. The cookie is honoured on writes only together with that header, which another site cannot send.
- The active school is stored **on the token**. Switching school is a server action; a `school_id` sent
  by a client can only confirm it, and a mismatch is refused.
- The OpenAPI file is generated from the code by `dedoc/scramble` (`php artisan openapi:export`), not
  by l5-swagger annotations, so it cannot drift from the validation rules. It is committed and diffed in CI.
**Consequences:** Versioned contract supports mobile apps and integrations later.

## ADR-006: RBAC via Spatie laravel-permission + tenant-scoped roles + policies

**Status:** Accepted
**Decision:** Roles are **per school** (role rows carry `school_id`; platform-level roles carry
`school_id = NULL`). Permissions are platform-defined strings (`student.view`, `payroll.run`, …),
assignable to school-defined roles. Laravel Policies handle record-level checks
(class-teacher scoping, parent-child scoping). Module feature flags come from the subscription.
**Consequences:** Every permission check must consider (1) platform role, (2) school role,
(3) record ownership/scope, (4) subscription feature gate.
**Amended 2026-12-23:** permission checks query the database for this person in the active school and do
**not** use Spatie's shared permission cache. A browser test showed that a request racing a commit could
refill that day-long cache with old rows, which left the owner of a new school without access. The cost is
one indexed query per check.

## ADR-007: Money as `DECIMAL(12,2)`; deterministic, auditable finance

**Status:** Accepted
**Decision:** All monetary columns are `DECIMAL(12,2)` (INR). No floats. Completed financial
transactions are never deleted — reversals/adjustments create linked entries. Payment gateway
success is confirmed **only** by server-to-server webhook with signature verification and
idempotency keyed on gateway payment/order ids. Payroll and fee calculations live in pure,
unit-tested Service/Action classes with effective-dated rule tables (no hardcoded statutory rates).
**Consequences:** Slightly more schema (ledger/reversal tables); required for auditability.

## ADR-008: Queues, scheduler, background work

**Status:** Accepted
**Decision:** Redis queue + Laravel Horizon; notifications, report generation, Excel imports,
webhook processing are queued. Scheduler runs daily jobs (leave accrual, fee reminders,
subscription expiry, attendance percentage recomputation). Jobs carry `school_id` explicitly and
re-derive tenant context inside the job.
**Consequences:** Slow-network-friendly UX: heavy work is async with polling/status endpoints.
**Recorded 2026-12-23:** the Redis client is `predis` (no PHP extension needed). Without Redis, local
development uses the database queue and cache.

## ADR-009: Documents/files on S3-compatible storage, private by default

**Status:** Accepted
**Decision:** Student/employee documents, ID cards, payslips and certificates stored on an
S3-compatible disk (MinIO in dev, any S3 API in prod) under `schools/{school_id}/...` with
private ACL; access via short-lived signed URLs authorized by policy checks. PDFs via DomPDF,
Excel via Laravel Excel.

## ADR-010: i18n English/Hindi, timezone Asia/Kolkata, currency INR

**Status:** Accepted
**Decision:** Frontend locale switching (en/hi) with JSON dictionaries; backend date/number
formatting per locale; all timestamps stored UTC, displayed in Asia/Kolkata; academic session
defaults to April–March, fully configurable.

## ADR-011: Security baseline (OWASP + DPDP-aware)

**Status:** Accepted
**Decision:** See SECURITY_POLICY.md and PRIVACY_REQUIREMENTS.md for the full control set.
Summary: hashed passwords (bcrypt/argon), password reset + email verification, mandatory MFA for
platform admins, rate limiting on auth and sensitive endpoints, strict CORS, validated file
uploads (mime/size), encrypted columns for the most sensitive fields (bank details), full audit
log of privileged actions, secrets via env only, HTTPS-only in production, automated tenant
isolation tests. No Aadhaar/biometrics collected by default.
**Consequences:** Technical controls are necessary but **not sufficient** for legal compliance —
items requiring counsel are listed in PRIVACY_REQUIREMENTS.md.

## ADR-012: Testing stack — Pest (backend) + Playwright (E2E)

**Status:** Accepted
**Decision:** Pest 5 (PHP ≥8.4) for unit/feature/integration tests; Playwright for E2E against
the real stack (two demo schools seeded to prove tenant isolation). CI runs lint, typecheck,
tests, and builds on every push/PR via GitHub Actions.
**Consequences:** Docker services (MySQL 8.4, Redis) required in CI.

## ADR-013: Deployment — Docker Compose, Nginx, separate environments

**Status:** Accepted
**Decision:** Containers for app (php-fpm), queue worker, scheduler, nginx, mysql 8.4, redis,
minio in dev; production uses the same images with different env files. Backups: nightly encrypted
DB dumps + S3 object versioning; restoration procedure documented. No destructive commands against
production without explicit approval.
**Consequences:** See DEPLOYMENT_GUIDE.md.

## ADR-014: Module roadmap alignment with subscription tiers

**Status:** Accepted
**Decision:** Starter = Students/Admissions/Attendance/Fees/Basic reports; Professional = + HRMS,
Payroll, Exams, Parent portal, Timetable, Communication; Enterprise = + Multi-branch, Transport,
Library, Inventory, Advanced reports, custom integrations. Feature access enforced server-side via
subscription feature flags (never only in the UI).
**Consequences:** Subscription module and feature gate middleware ship in Phase 1 so later
modules plug in.

## ADR-015: No government-portal integration claims

**Status:** Accepted
**Decision:** UDISE+/CBSE-related exports are produced as configurable spreadsheets/PDFs that the
school submits by official channels. No claim of direct government API integration unless an
authorized, verified API exists at that time.

## ADR-016: Academic structure

**Status:** Accepted (Phase 2, 2026-12-23)
**Decision:**
- A year moves `draft → current → closed`. Starting one closes the running one for good. A generated
  unique column lets the database itself refuse two current years. Years may not overlap.
- Classes and sections belong to a year, so last year's structure cannot change under its students.
  Subjects and streams belong to the school and are reused every year.
- Teachers are linked by user account, because staff records arrive only in Phase 3. The class teacher
  is an assignment without a subject; there is no second copy on the section. Ended assignments stay.
- A holiday is a range of days. The type `working_day` opens a day that is normally off.
**Consequences:** Someone needs an account in the school before they can be assigned. Phase 3 links
staff records to the same accounts. Correcting a closed year needs a new, audited path if schools ask.

## ADR-017: Students, admissions and daily attendance

**Status:** Accepted (Phase 2, 2026-12-23)
**Decision:**
- **Only the data in use.** No Aadhaar, caste category, disability, income or occupation columns exist. The
  UDISE+ fields of `REGULATORY_RAW.md` §B arrive with the export that needs them (Phase 4), after the
  privacy inventory is extended.
- **Consent** is one row per student and purpose, with the notice version, who agreed and who recorded it.
  Taking it back closes the row; it is never deleted. One open row per purpose is a database rule.
- **The relation** (father, mother…) belongs to the link between student and guardian, because one person can
  be the mother of one child and the guardian of another. Same name and phone means the same guardian.
- **History.** A year is one enrolment row. Moving up adds a row that points at the old one; the old row is
  not changed. A closed year refuses changes.
- **Row access.** A person whose permission comes only from a teacher role sees the sections they teach in
  the running year. Only the class teacher marks attendance. Roles such as librarian see
  name, class, number and the main guardian's name and phone, not the full record.
- **Admission** goes from approval straight to enrolment. The `fee_pending` step joins with fees in Phase 3.
  Assessment is a school setting, off by default. Enquiries are closed, not deleted.
- **Attendance** is one row per student and day. Whether a day is locked is worked out from the date and the
  school's cut-off, so there is no lock to forget. After it, a change is a request that a different person
  decides. Percentages follow two school settings (late, leave).
- **Import** checks the whole file first and shows every fault with its row. After a person
  confirms, a background job admits the rows without faults, all of them or none; faulty rows are left out. The file is deleted afterwards.
- **Exports** are Excel files built during the request. The month report prints through the browser.
**Consequences:** `export_jobs` waits until an export is too slow for a request. Period-wise attendance waits for
the timetable (Phase 5); absence messages and parent or student accounts wait for Phase 6. School-defined
admission form fields are not built. Uploaded files are checked by content but not scanned for viruses.

---

## Open questions / assumptions to validate (tracked in PROGRESS.md)

1. Razorpay merchant account and API credentials availability for the target market (schools in
   Mariahu, Jaunpur) — assume available; verify during Phase 4.
2. WhatsApp Business API cost/consent model for small schools — assume opt-in template messages;
   validate pricing in Phase 6.
3. Exact DPDP Act phased commencement dates and education-specific exemptions — see
   docs/PRIVACY_REQUIREMENTS.md (requires legal validation).
4. UP-specific payroll rules (Professional Tax applicability in Uttar Pradesh) — see
   docs/REGULATORY research; requires CA validation before payroll Phase 3.
5. Pricing of competitor products — see docs/MARKET_RESEARCH.md; commercial pricing to be set
   after research is reviewed.
6. **Resolved 2026-12-23 (PROGRESS Q9):** `users.email` is unique across the platform. One person has one
   account and may belong to several schools through `school_memberships`.
