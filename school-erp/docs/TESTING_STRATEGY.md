# Testing Strategy — School ERP & HRMS

Project: School ERP & HRMS (multi-tenant SaaS)
Status: in use since Phase 1; suites for later modules are planned
Last updated: 2026-12-23
Anchors: docs/DECISIONS.md (ADR-002, ADR-007, ADR-008, ADR-012), docs/PRODUCT_REQUIREMENTS.md (FR/NFR IDs)

This document defines how the project proves correctness before every phase is called "done".
Cross-tenant data leakage is the top risk class (ADR-002); tenant isolation therefore gets its
own dedicated suite, run in every CI job that runs tests.

---

## 1. Test pyramid and gates

```
        /  E2E (Playwright)  \         few, slow, critical journeys only
       /  Integration (Pest)  \       module ↔ DB ↔ queue ↔ storage
      /   Feature/API (Pest)   \     HTTP behaviour, authz, validation
     /      Unit (Pest)         \    pure Services/Actions, money math
    --------------------------------------------------------------
    Gates on every PR: Pint (lint) • TypeScript typecheck • ESLint • Pest • Vitest
```

| Layer | Tool | Scope | Typical runtime |
|---|---|---|---|
| Lint | Laravel Pint (`vendor/bin/pint --test`), ESLint | style/format | < 30 s |
| Typecheck | `tsc --noEmit` (frontend), PHPStan (backend, level TBD — Open question) | static types | < 60 s |
| Unit | Pest 5 (`tests/Unit/`) | pure calculation/rule classes, no HTTP | < 30 s |
| Feature/API | Pest 5 (`tests/Feature/`) | HTTP requests via `$this->postJson()`, authz, validation, queues with fakes | < 2 min |
| Integration | Pest 5 (`tests/Integration/`) | DB migrations + real Redis + MinIO disk + Horizon-queued jobs | < 3 min |
| E2E | Playwright (TypeScript, `frontend/e2e/`) | full journeys against the Dockerised stack | < 10 min |
| Performance | k6 | NFR-2/NFR-4 targets | nightly, not per-PR |

**Stack (ADR-003, ADR-012):** Pest v5.4.x (requires **PHP ^8.4** — Docker/CI images pin PHP 8.4;
`composer.json` requires `pestphp/pest ^5`), Laravel testing helpers
(`RefreshDatabase`, `Queue::fake()`, `Storage::fake()`, `Mail::fake()`, `Notification::fake()`,
`Http::fake()`), Playwright for E2E with TypeScript against the real Docker Compose stack
(MySQL 8.4 + Redis + Nginx + php-fpm). `composer.lock` is committed; CI installs with
`composer install --prefer-dist --no-progress`.

---

## 2. Required coverage areas mapped to FR IDs

Every row must have automated tests. "Layer" indicates the minimum layer where the behaviour is proven.

| # | Coverage area | FR / ADR refs | Required tests (minimum) | Layer |
|---|---|---|---|---|
| 1 | Authentication | FR-AUTH-1..3 | login success/failure, bcrypt hash not plaintext, reset token single-use + expiry, email verification, logout-all revokes tokens, last-login recorded | Feature |
| 2 | RBAC / authorization | FR-AUTH-4, FR-AUTH-5, ADR-006, FR-TEN-5 | permission strings deny by default; platform role vs school role; class-teacher record scoping; parent sees only own children; subscription feature flag blocks module server-side (403), not just in UI | Feature |
| 3 | **Tenant isolation** | FR-TEN-7, ADR-002 | see §3 — dedicated suite | Feature + Integration + E2E |
| 4 | Student admission lifecycle | FR-ADM2-1..5 | Enquiry → Application → Doc Verification → Assessment → Approval → Fee Collection → Enrollment happy path; reject with reason; invalid state transitions blocked; admission number unique per school only | Feature |
| 5 | Promotion | FR-ACA-4, FR-STU-3 | promote class/section, historical records preserved (old rows unchanged), academic history query returns prior session data | Feature |
| 6 | Attendance incl. percentage excluding non-working days | FR-ATT-1..4 | status set (Present/Absent/Late/Half-day/Approved leave/Holiday); correction approval workflow; percentage formula excludes holidays + weekly offs per school policy (FR-ATT-2) — golden values; employee check-in/out summaries feed payroll | Unit + Feature |
| 7 | Leave overlap/balance rules | FR-LV-1..3 | overlapping request rejected; balance never goes negative; holiday-aware day count; accrual/carry-forward per config; multi-level approval path | Unit + Feature |
| 8 | Payroll calculations (golden values) | FR-PAY-1..4, ADR-007 | deterministic fixtures: attendance-based earning, EPF/ESI/TDS/PT/LWP/advance/loan deductions, arrears, effective-dated revision applied by date, full & final settlement — exact `DECIMAL(12,2)` string equality against golden outputs; **no hardcoded statutory rates** (rules read from effective-dated tables) | Unit |
| 9 | Fee calculations | FR-FEE-1, FR-FEE-2 | class-wise and student-specific structures, installments, due dates, late-fee rules, discounts/sibling concessions/scholarships — golden values | Unit + Feature |
| 10 | Partial payments | FR-FEE-3 | partial + advance payments reduce outstanding correctly; receipts numbered sequentially per school; balance never negative; reminders read outstanding | Feature |
| 11 | Duplicate payment prevention | FR-FEE-5, ADR-007 | same webhook delivered twice (and 5×) → exactly one receipt/payment row; frontend "success" without webhook creates **no** payment (never trust frontend-only success) | Feature |
| 12 | Webhook signature verification + idempotency | FR-FEE-5, ADR-007 | invalid signature → 401/reject and no state change; valid signature processed once, idempotent on gateway payment/order ids; raw-body HMAC verified before JSON decode | Feature |
| 13 | Refunds | FR-FEE-4, ADR-007 | refund creates linked reversal/adjustment entry; original transaction never deleted or mutated; audit row written | Feature |
| 14 | Exam marks validation | FR-EXM-1, FR-EXM-2 | marks within max, theory/practical/internal split enforced, bulk import validation errors reported per row, board-configurable grading (no single hardcoded scheme) | Feature |
| 15 | Result publication immutability | FR-EXM-3 | Draft → Submitted → Approved → Published transitions enforced; PUT/POST on published result rejected; only approved correction path mutates, with audit trail | Feature |
| 16 | Document permissions | FR-DOC-1..2, FR-PRT-2, ADR-009 | only authorized roles issue/see documents; signed URLs short-lived and policy-checked before issue; another tenant's object key → denied | Feature + Integration |
| 17 | Excel import/export | FR-ADM2-5, FR-ATT-3, FR-EXM-2, FR-RPT-3 | bulk admission import (valid + row-error cases), attendance/marks export columns, tenant-prefixed export files, server-side pagination in exports | Feature |

Additional required suites: architectural boundary tests enforcing `app/Domain/<Domain>/` separation
(ADR-001); OpenAPI spec diff (ADR-005 — spec committed, CI fails on unexplained breaking change);
subscription expiry → read-only/export grace period with **no automatic deletion** (FR-TEN-6).

---

## 3. Tenant isolation suite (top risk class)

Runs as `backend/tests/Feature/Tenancy/TenantIsolationTest.php`, the tenancy rules in `backend/tests/Feature/Architecture/`,
and `frontend/e2e/isolation.spec.ts`. The suite walks the route list, so a new route with an id is covered automatically.

**Fixtures:** one seeder (`database/seeders/DemoSchoolsSeeder.php`) creates exactly two demo schools —
**"Sunrise Public School"** and **"Green Valley Vidya Mandir"** — with deliberately *overlapping*
business data: same admission number (`2026-0001`), same student name, same class/section, same fee
structure codes. This makes any missing `school_id` filter fail loudly (duplicate/global matches).
Every isolation test uses these two schools and nothing else invented ad hoc.

Attack vectors that must each have at least one test (per ADR-002 and FR-TEN-7):

| Vector | Test |
|---|---|
| Direct object ID tampering / IDOR | user of school A requests school B's student/fee/payroll/exam id → **404** (see §4 status-code convention) |
| Client-supplied `school_id` | request body/query carries school B's id while authenticated to school A → membership check rejects; server scope wins |
| Global scope forgotten | `Student::withoutGlobalScope(...)`-style leak simulated via raw query path → architectural test fails if a model in a tenant table lacks `BelongsToSchool` |
| Background jobs | job enqueued with tampered `school_id` payload → job re-derives tenant context and either operates on the correct tenant or fails; never processes another tenant's rows |
| File/object URLs | object stored under `schools/{school_id}/...` (ADR-009); school A's signed URL for school B's key → 403 after expiry/without policy check; key guessing rejected |
| Cache keys | cache written for school A then read in school B's request context → miss (keys tenant-prefixed, e.g. `school:{id}:...`) |
| Exports/reports | export job from school A contains only school A rows (assert row set), file lands under school A's storage prefix |
| Composite unique keys | both schools can hold `admission_number = 2026-0001`; same admission number twice *within* one school → DB rejection |

---

## 4. Testing conventions

- **Fictional seed data only.** No real student, parent, employee or school data anywhere — seeds,
  factories, fixtures, E2E data. Two demo schools (Sunrise Public School, Green Valley Vidya Mandir)
  are used for **every** isolation test.
- **Factories** for all tenant-owned models (`database/factories/`), with `school_id` required in
  factory state; a `forSchool($school)` helper is the only sanctioned way to set tenancy.
- **Database per test:** every HTTP/DB test uses `RefreshDatabase`; migrations run once per test
  process, each test runs in its own transaction and rolls back. Integration tests that need real
  Redis use `Queue`/`Cache` against a dedicated Redis DB index flushed per test (never the dev DB).
- **Status-code convention:** cross-tenant record access → **404** (do not disclose existence of
  another tenant's resource); same-tenant but insufficient permission → **403**; validation → 422;
  unauthenticated → 401. Every feature test asserts one of these explicitly.
- **No real external calls.** `Mail::fake()`, `Notification::fake()`, `Http::fake()` for SMS/WhatsApp
  providers, `Storage::fake('s3')` for MinIO, `Queue::fake()` except in integration tests that
  intentionally run a worker. Payments are tested only against **recorded webhook fixtures**
  (`tests/Fixtures/razorpay/*.json` with pre-computed signatures); no live Razorpay API calls, ever.
- **Time and money:** freeze time (`$this->travelTo()`) in attendance/leave/payroll tests; money is
  compared as exact `DECIMAL(12,2)` values (string/`bcmath` compare), never floats (ADR-007).
- **Timezone:** tests assert UTC storage and Asia/Kolkata display boundaries (ADR-010).

### Test naming and organization

- Directories: `tests/Unit/<Domain>/`, `tests/Feature/<Domain>/`, `tests/Integration/<Domain>/`,
  `tests/Fixtures/`, `frontend/e2e/`.
- Pest style: behaviour-driven `it(...)`/`test(...)` strings that read as rules, e.g.
  `it('returns 404 when a school A user requests a school B student by id', ...)`.
  File names match the subject: `StudentAdmissionTest.php`, `PayrollCalculationTest.php`,
  `WebhookIdempotencyTest.php`.
- One behaviour per test; arrange-act-assert with `// arrange/act/assert` comments in long tests.
- Shared setup via Pest `beforeEach` or traits (`tests/Concerns/CreatesDemoSchools.php`).

### Minimum coverage expectations (enforced via Pest coverage + `--min` thresholds)

| Area | Minimum |
|---|---|
| Global (`app/`) line coverage | ≥ 80 % |
| Money-calculation Services/Actions (payroll, fees, late fees, refunds) | ≥ 95 % line, all branches on rounding/edge paths |
| Policies, middleware, `SchoolScope`/`BelongsToSchool` | ≥ 90 % |
| Controllers (thin, ADR-001) | ≥ 70 % |
| Frontend components (Vitest + Testing Library) | ≥ 70 % on shared UI and money/date formatting |
| E2E critical journeys (login, admission, attendance, fee payment+webhook, result publication) | 100 % of journeys in §5 |

**Open question:** whether branch coverage is enforced separately in CI or only line coverage is
gated (PHP coverage tooling config lives in `phpunit.xml`).

---

## 5. Definition of Done — what must pass before a phase is "done"

A phase (or feature slice) is done only when **all** are true:

1. CI green on the merge commit: `lint`, `typecheck`, `test-backend`, `test-frontend`, `openapi`,
   `build` (see §6).
2. Coverage thresholds in §4 met; coverage report artifact uploaded.
3. Tenant isolation suite fully green (no skipped tests).
4. Playwright smoke suite green against the Dockerised stack; full E2E suite green for the phase's
   new journeys (trace artifacts attached to the CI run).
5. No open bugs of severity S1 or S2 (§8); S3s have owner + target phase.
6. New endpoints documented in the OpenAPI spec and diff-reviewed (ADR-005).
7. FR IDs listed in the PR for the slice have tests mapped to them (PR template checklist).
8. Security-relevant changes (auth, tenancy, money, uploads) have review by a second person and
   pass `security-audit` job (composer/npm audit) with no new high/critical advisories.

---

## 6. CI pipeline (GitHub Actions)

**Built:** one workflow, `.github/workflows/school-erp-ci.yml`, with the jobs `backend-static`, `backend-tests`,
`frontend`, `e2e`, `images` and `gitleaks`. It has **not run yet**, because nothing has been pushed. Nightly and
deploy workflows come later; the tables below remain the target.

**Run locally** (from `school-erp/`):

| What | Command |
|---|---|
| Everything quick | `make test` · `make lint` |
| Redis tests | `REDIS_INTEGRATION=1 php artisan test --testsuite=Integration` with a throwaway Redis |
| Browser journeys | `E2E_DB_DATABASE=school_erp_test make e2e` — this **wipes** the named database, and refuses any name without `e2e` or `test` in it |

The browser run signs in with the demo accounts and scans every page for accessibility in English on a desktop
and in Hindi on a dark phone screen. A "no access" page fails the scan, so a page cannot pass unseen.

### `ci.yml` jobs (run on every push and PR)

| Job | Steps | Services / caching | Artifacts |
|---|---|---|---|
| `lint` | `vendor/bin/pint --test` | cache: composer (`actions/cache` on `vendor` keyed by `composer.lock`) | pint diff on failure |
| `typecheck` | `npm ci` → `npm run typecheck` (`tsc --noEmit`), `npm run lint` (ESLint) | cache: npm (`actions/setup-node` with `cache: npm`) | eslint output |
| `test-backend` | `composer install` → `cp .env.example .env` → `php artisan key:generate` → `php artisan test --coverage` | services: **mysql:8.4** (health-cmd `mysqladmin ping`), **redis** (image tag pinned in `docker-compose.yml` — Open question: exact Redis major), env `DB_*` pointing at service containers | Pest JUnit XML + clover coverage |
| `test-frontend` | `npm ci` → `npm run test` (Vitest + Testing Library) | npm cache | coverage report |
| `openapi` | `php artisan openapi:export` → `git diff --exit-code` on committed spec, or diff vs base branch | — | spec diff |
| `build` | `npm run build` (Vite) + Docker build of app image (`docker buildx build`, layer cache via GHA cache) | — | image tarball (or pushed to GHCR with `sha-` tag) |
| `e2e` | `docker compose up -d` (seed demo schools) → `npx playwright test` → `docker compose logs` on failure | depends on `build`; Playwright browser install cached by version | traces/videos on failure, retained 14 days |
| `security-audit` | `composer audit --format=json` (fail on advisories ≥ high), `npm audit --audit-level=high`, gitleaks secret scan | — | audit JSON |

### Deploy jobs

- `deploy-staging`: on push to `main`, after all above; GitHub Environment `staging`
  (environment-scoped secrets); runs `php artisan migrate --force` then `docker compose up -d`.
- `deploy-production`: GitHub Environment `production` with **required reviewers (manual approval
  gate)**; same steps, plus backup check and post-deploy health probe of `/api/v1/health`.
- `nightly` (schedule): k6 performance run + weekly dependency audit (§7, SECURITY_POLICY.md §7).

All jobs use PHP 8.4 (matching ADR-003) and Node LTS pinned via `.nvmrc`/`engines`.

---

## 7. Performance / load testing

- **Tool:** k6 (scripts in `perf/`: `perf/scenarios/*.js`), run against the **staging** Dockerised
  stack with production-like seed volume: one school at NFR-5 scale (5,000 students / 300 staff)
  plus multiple tenants to exercise `SchoolScope` under load.
- **Targets (from PRD §4):**
  - NFR-2: p95 < 500 ms for list endpoints returning ≤ 100 rows (server-side paginated).
  - NFR-4: 200 concurrent users per instance (ramp-up scenario `constant-vus: 200`, and a
    `ramping-arrival-rate` scenario for burst).
  - NFR-3 sanity check: frontend build budget — common list payloads ≤ 50 KB (PRD §8 risk note).
- **Endpoints covered:** login, student list, attendance list/mark, fee outstanding list, payroll
  run preview, exam marks list, dashboard aggregates (FR-RPT-1).
- **Thresholds in script (`options.thresholds`):** `http_req_duration{scenario:list:p(95)} < 500ms`,
  `http_req_failed < 0.01` for authenticated flows. Failing thresholds fail the job.
- **Recording:** k6 `--summary-export` JSON + Grafana/JUnit output uploaded as CI artifacts
  (retention 90 days) and a human-readable summary appended to `docs/perf/` by the nightly job
  (baseline stored on first run; regressions > 10 % vs baseline are flagged in the PR comment).
- **Open question:** exact staging host sizing needed to make NFR-4 measurements meaningful, and
  whether a separate load-test dataset seeder (`database/seeders/LoadTestSeeder.php`) is needed.

---

## 8. Bug severity definitions

| Severity | Definition | Example | Fix SLA |
|---|---|---|---|
| **S1 — Critical** | Data leak across tenants, money incorrect/lost, security breach, system down, data loss | school A user reads school B payroll; duplicate fee receipt; RPO/RTO breach | Immediate; blocks release |
| **S2 — High** | Core flow broken with no workaround; significant money/attendance/leave incorrect for a tenant; authz hole within a tenant | leave balance goes negative; webhook accepted without signature check; promotion loses history | Before next release; blocks phase "done" |
| **S3 — Medium** | Feature partially broken with workaround; incorrect non-critical report; validation gap with recoverable impact | export column missing; wrong percentage when holiday calendar misconfigured | Scheduled into current/next phase |
| **S4 — Low** | Cosmetic, wording, minor UX, i18n string gap (non-Hindi MVP string counts as S3 per NFR-7) | button alignment; typo | Backlog, batched |

**Definition of done for testing (project-wide):** every FR in the phase has automated tests at the
§2 layer; CI green (§5.1); coverage met; isolation suite green; E2E green; no open S1/S2; performance
baseline not regressed (§7); bug fixes ship with a regression test; and this document is updated if
a new risk class appears.
