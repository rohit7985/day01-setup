# School ERP & HRMS — Multi-tenant SaaS for Indian Private Schools

**Status:** Phase 1 (foundation) approved; Phase 2 built, waiting for approval · **Last updated:** 2026-12-23
**Audience:** the project owner, future contributors, and AI agents working in this repo.

A production-oriented, multi-tenant School ERP & HRMS SaaS for Indian private schools (Classes 1–12),
starting with Mariahu, Jaunpur, Uttar Pradesh. Covers admissions, students, attendance, academics,
fees, **HRMS/payroll**, examinations, communication, and the parent/student portal — with Indian
regulatory realities (UDISE+ exports, DPDP-aware privacy, configurable statutory payroll rules)
designed in from day one.

---

## What works today

- **Schools:** sign-in with optional two-step verification, password reset, people and invitations, roles,
  school profile, logo, settings, branches, subscription, support requests and an activity log.
- **Academic setup:** years, classes, sections, subjects, streams, holidays and who teaches what.
- **Students:** a register with guardians, siblings, consent, photo and papers; Excel import with a check of
  every row first; leaving and returning; moving a class into the next year with its history kept.
- **Admissions:** enquiry, application, papers, approval and a place in a class.
- **Attendance:** one mark a day per student, a cut-off, corrections decided by a second person, a month report.
- **Reports:** class strength, admission and withdrawal registers, Excel downloads and printing.
- **Platform team:** onboarding a school, plans, subscriptions, suspend and resume, tickets, time-limited
  read-only support access and system health.
- **Everywhere:** each school sees only its own data; English and Hindi; light and dark; phone and desktop.

Fees, payroll, leave, exams, parent sign-in and the other modules are **not built yet**; they arrive from Phase 3
(`docs/DEVELOPMENT_ROADMAP.md`). What was tested and what was not: `docs/PROGRESS.md` §1.

---

## Run it

### Without Docker

Needs PHP 8.4+, Composer, Node 22+ and MySQL 8.4. Redis is optional. The commands run from `school-erp/`.

```bash
# First time only: create a MySQL database and user, then
cd backend && composer install && cp .env.example .env && php artisan key:generate
#   put the database name, user and password in backend/.env
php artisan migrate --seed && cd ..
cd frontend && npm ci && cd ..

# Every time, in two terminals
make dev-api        # API on http://localhost:8000
make dev-web        # app on http://localhost:5180
```

Emails, such as invitations and password resets, are written to `backend/storage/logs/mail.log`. Emails and
the Excel student import are queued, so run `make dev-queue` in a third terminal to have them processed.

### With Docker

```bash
cp .env.example .env     # fill in every empty value; the file says how to generate them
make up && make seed     # app on http://localhost:8080, emails on http://localhost:8025
```

CI builds these images on every push and signs in through Nginx. They have not been built on the development machine.

### Demo accounts

Fictional people, created only when `APP_ENV` is `local` or `testing`. The password is `Chalk-Board-2026`.

| Sign in as | Email |
|---|---|
| Owner of Sunrise Public School | `owner@sunrise.test` |
| Owner of Green Valley Vidya Mandir | `owner@greenvalley.test` |
| Someone who belongs to both schools | `shared@demo.test` |
| Other roles, at either school | `admin@…`, `principal@…`, `hr@…`, `accounts@…`, `teacher@…`, `parent@…` |
| Platform team | `admin@platform.test` (has to set up two-step verification first) |

### Test it

```bash
make test                                    # backend and web app
make lint                                    # code style and static analysis
E2E_DB_DATABASE=school_erp_test make e2e     # browser journeys; wipes that test database
```

---

## Technology decisions (summary — full rationale in `docs/DECISIONS.md`)

| Layer | Choice | ADR |
|---|---|---|
| Backend | Laravel 13 (PHP 8.4+), modular monolith | 001, 003 |
| Auth / RBAC | Laravel Sanctum + spatie/laravel-permission (tenant-scoped, checked against the database) | 005, 006 |
| Database | MySQL 8.4 (InnoDB, `utf8mb4`), shared DB with `school_id` tenancy | 002 |
| Cache/queues | Redis + Horizon; scheduler for recurring jobs | 008 |
| Files | S3-compatible private storage, signed URLs | 009 |
| Payments | Razorpay — **webhook-only success confirmation**, idempotent | 007 |
| Frontend | React 19 + Vite + Tailwind 4 + Radix SPA; TanStack Query + RHF/Zod; Recharts | 004 |
| Docs | OpenAPI 3.1 generated from the code (dedoc/scramble) | 005 |
| PDF/Excel | DomPDF, Laravel Excel | — |
| i18n / locale | English + Hindi, `Asia/Kolkata`, INR | 010 |
| Security | OWASP ASVS L1, DPDP-aware privacy-by-design | 011 |
| Testing | Pest 5 (unit/feature/arch + tenant-isolation suite), Playwright E2E | 012 |
| Delivery | Docker Compose, Nginx, GitHub Actions, separate environments | 013 |
| Tiers | Starter / Professional / Enterprise with server-side feature gates | 014 |
| Gov integrations | **Exports only** — no government-portal API claims | 015 |

**Non-negotiables:** money is `DECIMAL(12,2)`; no silent financial deletions; no hardcoded
statutory rates (effective-dated, tenant-configurable rules); server-derived tenant context that is
never trusted from the client; no Aadhaar/biometric collection.

---

## Repository layout

```
school-erp/
├── README.md                 ← this file
├── AGENTS.md                 ← working agreement for AI/human contributors
├── Makefile                  ← every common command
├── backend/                  Laravel API: app/Domain (one folder per module), app/Http, tests
├── frontend/                 React app: src/{app,features,shared}, e2e
├── docker/, docker-compose*.yml
└── docs/                     (CI: ../.github/workflows/school-erp-ci.yml)
    ├── openapi.json               generated API contract
    ├── PRODUCT_REQUIREMENTS.md    FR/NFR spec, personas, tiers, non-goals
    ├── SRS.md                     software requirements specification + traceability
    ├── MARKET_RESEARCH.md         competitors, pricing, beachhead analysis (tagged claims)
    ├── SYSTEM_ARCHITECTURE.md     how the system is put together (implements the ADRs)
    ├── DATABASE_DESIGN.md         conventions, ~110 tables, state machines, unique keys
    ├── DATA_DICTIONARY.md         column-level dictionary (syncs with migrations)
    ├── ER_DIAGRAM.md              Mermaid ER diagrams per domain
    ├── API_DOCUMENTATION.md       REST conventions, endpoints, webhook contract
    ├── USER_ROLES_PERMISSIONS.md  17 roles, permission catalogue, record-level rules
    ├── USER_STORIES.md            45 stories with acceptance criteria + FR traceability
    ├── WORKFLOWS.md               W1–W12 authoritative business flows
    ├── UI_UX_GUIDELINES.md        design principles, IA, accessibility, i18n
    ├── SECURITY_POLICY.md         OWASP-based controls (SEC register)
    ├── PRIVACY_REQUIREMENTS.md    DPDP-aware requirements (PRV register)
    ├── TESTING_STRATEGY.md        test pyramid, isolation suite, CI gates, severity
    ├── DEPLOYMENT_GUIDE.md        environments, release, DR runbooks, monitoring
    ├── DEVELOPMENT_ROADMAP.md     Phases 0–9 with exit criteria + risk register
    ├── DECISIONS.md               ADR-001…017 + open questions
    ├── PROGRESS.md                live status, research log, next actions
    └── research/
        ├── COMPETITORS_RAW.md     9 competitors, 24 sources, fetched 2026-12-18
        ├── REGULATORY_RAW.md      DPDP/UDISE/CBSE/payroll evidence, fetched 2026-12-18/19
        └── _parts/DPDP.md         DPDP Act + Rules with gazette citations
```

**Read in this order:** `PRODUCT_REQUIREMENTS` → `DECISIONS` → `SYSTEM_ARCHITECTURE` →
`DATABASE_DESIGN`/`DATA_DICTIONARY` → your area of work (`WORKFLOWS`, `USER_STORIES`,
`SECURITY_POLICY`, `PRIVACY_REQUIREMENTS`, `TESTING_STRATEGY`).

---

## Domain snapshot

- **Tenancy:** one shared database; every tenant row carries `school_id`; tenant context is derived
  server-side from the membership in session and re-checked in jobs; an automated isolation suite
  runs on every PR.
- **Money:** invoices → payments → allocations → immutable receipts; success only from a verified,
  idempotent gateway webhook; refunds are new rows, never edits or deletes.
- **Payroll:** effective-dated salary structures and **configurable statutory rules** (EPF/EPS/EDLI,
  ESI, professional tax, bonus, gratuity — seeded from sourced research, overridable per school),
  runs go draft → preview → approve (immutable) → pay → lock.
- **Compliance posture:** UDISE+ DCF-format exports generated from data schools already enter;
  DPDP-aware consent/retention/erasure tooling with schools as Data Fiduciaries and the platform as
  processor; **no** claim of legal compliance, **no** government API integration.

---

## Quality gates

CI on every push/PR: lint → static analysis → typecheck → secret scan → dependency audit → Pest
(unit/feature/arch/**tenant isolation**) → SPA build → OpenAPI drift check → image scan.
A phase is "done" only when its automated tests pass, coverage thresholds are met, and no S1/S2
bugs remain (`docs/TESTING_STRATEGY.md` §5).

---

## Contributing & approval

Read `AGENTS.md` first. Work goes phase by phase: the next phase starts only when the owner approves the
current one. Nothing is pushed, deployed or deleted without approval.
