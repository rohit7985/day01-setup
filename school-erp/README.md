# School ERP & HRMS — Multi-tenant SaaS for Indian Private Schools

**Status:** Phase 0 (research + planning) — **no application code yet** · **Last updated:** 2026-12-19
**Audience:** the project owner, future contributors, and AI agents working in this repo.

A production-oriented, multi-tenant School ERP & HRMS SaaS for Indian private schools (Classes 1–12),
starting with Mariahu, Jaunpur, Uttar Pradesh. Covers admissions, students, attendance, academics,
fees, **HRMS/payroll**, examinations, communication, and the parent/student portal — with Indian
regulatory realities (UDISE+ exports, DPDP-aware privacy, configurable statutory payroll rules)
designed in from day one.

---

## ⚠️ Phase 0 rules (read first)

1. **Do not write application code** (no `app/`, no migrations, no `package.json` deps) until the
   owner approves the planning documents.
2. **Do not push to remote, delete files, or rewrite history** without approval.
3. **Never claim tests passed unless they were actually executed.** (Currently: zero tests exist —
   Phase 0 contains no code.)
4. Every factual claim in `docs/` is tagged `VERIFIED / SECONDARY / VENDOR-CLAIM / ASSUMPTION`.
   No legal-compliance claims are made anywhere in this repository.

---

## Technology decisions (summary — full rationale in `docs/DECISIONS.md`)

| Layer | Choice | ADR |
|---|---|---|
| Backend | Laravel 13 (PHP 8.4+), modular monolith | 001, 003 |
| Auth / RBAC | Laravel Sanctum + spatie/laravel-permission (tenant-scoped) | 005, 006 |
| Database | MySQL 8.4 (InnoDB, `utf8mb4`), shared DB with `school_id` tenancy | 002 |
| Cache/queues | Redis + Horizon; scheduler for recurring jobs | 008 |
| Files | S3-compatible private storage, signed URLs | 009 |
| Payments | Razorpay — **webhook-only success confirmation**, idempotent | 007 |
| Frontend | React 19 + Vite + Tailwind 4 + shadcn/ui SPA; TanStack Query + RHF/Zod; Recharts | 004 |
| Docs | OpenAPI 3.1 generated (l5-swagger) | 005 |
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
└── docs/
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
    ├── DECISIONS.md               ADR-001…015 + open questions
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

## Development (Phase 1 onwards — not yet created)

The scaffolding (Docker Compose, `make` targets, CI) is specified in `docs/DEPLOYMENT_GUIDE.md`
§2–5 and will exist only after Phase 1 is approved. See `docs/DEVELOPMENT_ROADMAP.md` §2 for the
Phase 1 scope.

---

## Quality gates (will apply from Phase 1)

CI on every push/PR: lint → static analysis → typecheck → secret scan → dependency audit → Pest
(unit/feature/arch/**tenant isolation**) → SPA build → OpenAPI drift check → image scan.
A phase is "done" only when its automated tests pass, coverage thresholds are met, and no S1/S2
bugs remain (`docs/TESTING_STRATEGY.md` §5).

---

## Contributing & approval

Phase 0 is complete when the owner approves the documents in `docs/PROGRESS.md` §2. Until then,
changes to planning documents are expected (annotate or request edits); code changes are not.
