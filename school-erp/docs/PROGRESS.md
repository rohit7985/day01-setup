# Progress — School ERP & HRMS (Phase 0 log)

**Last updated:** 2026-12-19 · **Current phase:** 0 (Research & Planning) · **Status:** awaiting owner approval before Phase 1
Related: `DEVELOPMENT_ROADMAP.md` (plan), `DECISIONS.md` (ADRs + open questions), `docs/MARKET_RESEARCH.md`, `docs/research/*` (evidence).

---

## 1. Where we are

```
Phase 0  ██████████████████████████   APPROVED by owner 2026-12-20 ✅
Phase 1  ██████░░░░░░░░░░░░░░░░░░░░  Foundation — in progress (backend skeleton created)
```

**Rule in force:** Phase 0 was approved on 2026-12-20; Phase 1 (Foundation) is now open per
`DEVELOPMENT_ROADMAP.md` §2. Remote pushes and file deletions still require approval.

---

## 2. Deliverable checklist (21)

| # | Deliverable | Status | Notes |
|---|---|---|---|
| 1 | `README.md` | ✅ drafted | project overview + doc map |
| 2 | `AGENTS.md` | ✅ drafted | working agreement for AI/human contributors |
| 3 | `docs/MARKET_RESEARCH.md` | ✅ drafted | synthesises 3 research inputs; all claims tagged |
| 4 | `docs/PRODUCT_REQUIREMENTS.md` | ✅ done | FR-ID requirements, NFRs, tiers, phases |
| 5 | `docs/SRS.md` | ✅ done | 596 lines; verification notation + traceability |
| 6 | `docs/SYSTEM_ARCHITECTURE.md` | ✅ drafted | implements ADR-001…015 |
| 7 | `docs/DATABASE_DESIGN.md` | ✅ done | ~110 tables, tenancy, unique keys, state machines |
| 8 | `docs/DATA_DICTIONARY.md` | ✅ drafted | column-level; sync obligation in §16 |
| 9 | `docs/ER_DIAGRAM.md` | ✅ done | 6 Mermaid domain diagrams |
| 10 | `docs/API_DOCUMENTATION.md` | ✅ drafted | conventions, endpoints by module, webhook contract |
| 11 | `docs/USER_ROLES_PERMISSIONS.md` | ✅ done | 17 roles, permission catalogue, record-level rules |
| 12 | `docs/USER_STORIES.md` | ✅ drafted | 45 stories, AC + FR traceability, phase map |
| 13 | `docs/WORKFLOWS.md` | ✅ drafted | W1–W12 authoritative state flows |
| 14 | `docs/UI_UX_GUIDELINES.md` | ✅ drafted | principles, IA, a11y, i18n, do/don't |
| 15 | `docs/SECURITY_POLICY.md` | ✅ drafted | OWASP ASVS L1 controls + SEC register |
| 16 | `docs/PRIVACY_REQUIREMENTS.md` | ✅ drafted | DPDP-aware inventory, rights, PRV register |
| 17 | `docs/TESTING_STRATEGY.md` | ✅ done | pyramid, isolation suite, CI, DoD, severity |
| 18 | `docs/DEPLOYMENT_GUIDE.md` | ✅ drafted | envs, deploy/rollback, DR runbooks, monitoring |
| 19 | `docs/DEVELOPMENT_ROADMAP.md` | ✅ drafted | Phases 0–9 with exit criteria + risk register |
| 20 | `docs/DECISIONS.md` | ✅ done | ADR-001…015 + open questions |
| 21 | `docs/PROGRESS.md` | ✅ this file | |

**Supporting evidence (not counted in the 21):** `docs/research/COMPETITORS_RAW.md` (47 KB, 24 sources), `docs/research/REGULATORY_RAW.md`, `docs/research/_parts/DPDP.md`.

---

## 3. Research log

| Date | Activity | Result |
|---|---|---|
| 2026-12-18 | Environment verification | PHP 8.5.4, Composer 2.9.5, Node 22, Docker 29.8, MySQL 8.4.13 available |
| 2026-12-18 | Package compatibility check (Packagist/npm) | Laravel 12.77.0, Sanctum 4.5.0, Horizon 5.52.0, spatie/laravel-permission 8.6.5, maatwebsite/excel 4.0.8, l5-swagger 12.0.1, razorpay 2.9.4, pest 5.4.0; react 19.3.1, vite 8.4.4, tailwind 4.3.5, react-router-dom 7.18.8, tanstack-query 5.108.8, zod 4.6.7, recharts 3.11.3 → ADR-003/004 |
| 2026-12-18 | Competitor research (9 vendors) | `COMPETITORS_RAW.md` — pricing, features, complaints, 24 sources; **SSMS unresolved** |
| 2026-12-18 | DPDP research | `_parts/DPDP.md` — Act + Rules with gazette citations, phased commencement G.S.R. 843(E) |
| 2026-12-19 | UDISE+ DCF research | MoE 33-page DCF 2025-26 downloaded + parsed → field model for students/staff/school |
| 2026-12-19 | EPFO rates research | EPFO official *Present Rates of Contribution* PDF parsed (12% / 8.33% / 0.5% / admin 0.50% min ₹500 / ceiling ₹15,000) |
| 2026-12-19 | ESI rates research | official `esic.nic.in` **unreachable** → secondary source (3.25% / 0.75%, ceiling ₹21,000) tagged `[SECONDARY]` |
| 2026-12-19 | CBSE affiliation research | bye-laws index verified (18 chapters + 8 appendices); chapter detail **not** parsed |
| 2026-12-19 | UP professional tax | secondary sources say **nil in UP** → `[ASSUMPTION]` at primary level |
| 2026-12-19 | Local market data | Mariahu dataset parsed: 57 schools, 40 active, only 7 with email / 8 with website, all "Not Contacted" |
| 2026-12-19 | Doc authoring | all 21 deliverables drafted |

**Tooling notes:** DuckDuckGo/Google/Bing HTML search were CAPTCHA- or markup-blocked for content extraction; research used direct fetches of vendor/government pages, browser-based `lite.duckduckgo.com` link extraction, and downloaded primary PDFs (`pdftotext`). Search-engine failures are documented in `COMPETITORS_RAW.md` §13 and `REGULATORY_RAW.md` §F.

---

## 4. Quality checks on this phase

| Check | Status |
|---|---|
| Every research claim tagged (`VERIFIED/SECONDARY/ASSUMPTION/VENDOR-CLAIM`) | ✅ |
| No proprietary text copied from competitors | ✅ paraphrase/summary only |
| No legal-compliance claims anywhere | ✅ explicit disclaimers in `PRIVACY_REQUIREMENTS.md`, `SECURITY_POLICY.md` §12 |
| No hardcoded statutory rates in specs | ✅ seeded-as-defaults rule (ADR-007) |
| ADR ↔ architecture ↔ DB ↔ dictionary consistency | ✅ cross-checked; §16 sync obligations defined |
| FR → stories → workflows → tests traceability | ✅ present in `USER_STORIES.md` §10 and `WORKFLOWS.md` traceability table |
| Tests executed | ❌ **none** (Phase 0 contains no application code — nothing to run) |
| Remote push / file deletion | ❌ not performed (per instructions) |

---

## 5. Open questions (live — full list in `DECISIONS.md`)

| # | Question | Blocks | Owner |
|---|---|---|---|
| Q1 | Pricing model + price points (market range ₹5–15/student/mo vs flat annual) | Phase 8 pricing page; tier config in Phase 1 | Owner |
| Q2 | Hosting region (India residency) | Phase 1 infra | Owner |
| Q3 | Legal review scope for privacy notice + processor terms | Phase 6 PRV flows; GA | Owner |
| Q4 | Team size / velocity for realistic dates | roadmap scheduling | Owner |
| Q5 | UP ESI notification status for private schools | payroll rule defaults (configurable anyway) | Research |
| UP fee-regulation orders | fee module compliance posture | Research |
| Q6 | Payment of Bonus primary text / gratuity gazette | rule seeds (kept configurable) | Research |
| Q7 | CBSE chapter-level requirements | Phase 6 document checklist detail | Research |
| Q8 | UDISE SDMS export/API format (vs DCF PDF layout) | Phase 4 export fidelity | Research |
| Q9 | `users` uniqueness: global vs per-tenant email | Phase 1 identity design | Engineering |

---

## 6. Next actions (in order) — Phase 1 (Foundation, `DEVELOPMENT_ROADMAP.md` §2)

1. ✅ Owner approval received (2026-12-20); ADR-003 revised to Laravel 13.
2. Backend: install packages (Sanctum, Spatie permission, Horizon, l5-swagger, Pest), modular
   directory structure + architecture tests.
3. Tenancy: `schools` / `school_memberships`, `SchoolScope`, tenant resolver, two seeded demo schools.
4. Auth + RBAC: login/MFA/rate limits; 17 seeded roles; policies; permission middleware.
5. Audit logging (append-only) + structured redacted logs + correlation ids.
6. Subscriptions, plans, feature gates, plan-limit enforcement (ADR-014).
7. Frontend shell: Vite/React scaffold, router, auth flow, layout, i18n, component library.
8. Tenant isolation suite + architecture tests wired into CI (GitHub Actions).
9. OpenAPI generation + drift check; API error envelope; pagination/filter conventions.
10. Update this file at every step; report what was **actually executed** vs not.

---

## 7. Change log

| Date | Change | By |
|---|---|---|
| 2026-12-18 | Phase 0 started; environment + package verification; ADR-001…012 drafted | Phase 0 pass |
| 2026-12-18 | Competitor + DPDP research landed (`COMPETITORS_RAW.md`, `_parts/DPDP.md`) | Phase 0 pass |
| 2026-12-19 | Regulatory research completed (UDISE, EPFO, ESI, CBSE, UP PT); `REGULATORY_RAW.md` written | Phase 0 pass |
| 2026-12-19 | Remaining deliverables authored (market research, architecture, dictionary, API, stories, workflows, UX, security, privacy, deployment, roadmap) | Phase 0 pass |
| 2026-12-19 | `PROGRESS.md` created; Phase 0 marked **ready for review** | Phase 0 pass |
| 2026-12-20 | **Phase 0 approved by owner** → Phase 1 (Foundation) opened | Owner |
| 2026-12-20 | ADR-003 revised **Laravel 12 → Laravel 13** (owner decision); docs swept (README, SRS, SYSTEM_ARCHITECTURE, DEPLOYMENT_GUIDE, ROADMAP) | Phase 1 |
| 2026-12-20 | Package compatibility re-verified for Laravel 13 (`horizon/sanctum/spatie/excel/l5-swagger` all `^12\|^13`; razorpay + pest framework-agnostic) | Phase 1 |
| 2026-12-20 | `backend/` created via `composer create-project laravel/laravel` (Laravel 13) | Phase 1 |
| 2026-12-20 | Packages installed + verified: Sanctum 4.5, Spatie permission 8.6, Horizon 5.52, l5-swagger 12, **Pest 5.4.0** (needed `phpunit ^13.4` override); migrations published | Phase 1 |
| 2026-12-20 | Test DB provisioned: MySQL user `school_erp` (owner-granted), DBs `school_erp` + `school_erp_test`; `phpunit.xml` switched from SQLite-in-memory to MySQL | Phase 1 |
| 2026-12-20 | **Tests executed:** `php artisan test` → **4 passed / 7 assertions** (2 skeleton + 2 MySQL smoke tests incl. RefreshDatabase); `pint --test` passed; dev DB migrated (users/cache/jobs + sanctum + permission tables) | Phase 1 |
| 2026-12-20 | Gap: no Redis locally (`redis-cli` absent) → Horizon/queue tests deferred to CI; no Docker access (socket root-only) | Phase 1 |
