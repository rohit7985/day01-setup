# Progress — School ERP & HRMS

**Last updated:** 2026-12-23 · **Current phase:** 2 (Academics, students, admissions, attendance) · **Status:** Phase 2 built, waiting for approval
Related: `DEVELOPMENT_ROADMAP.md` (plan), `DECISIONS.md` (ADRs + open questions), `docs/MARKET_RESEARCH.md`, `docs/research/*` (evidence).

---

## 1. Where we are

```
Phase 0  Research and planning   APPROVED 2026-12-20
Phase 1  Foundation              APPROVED 2026-12-23
Phase 2  Academics, students…    BUILT 2026-12-23, waiting for approval
```

**Rule in force:** Phase 3 does not start until the owner approves Phase 2. The owner approved pushing
`feat/school-erp-phase-1`; other pushes, deleting files and deploying still need approval.

### Phase 2: exit criteria (`DEVELOPMENT_ROADMAP.md` §3)

| Criterion | Evidence |
|---|---|
| W1–W4 work end to end | browser journeys `platform`, `academics`, `admissions`, `students`, `attendance` |
| Promotion history cannot change | `PromotionAndReportsTest`: the old enrolment is unchanged after the run; a closed year refuses changes |
| Cut-off and correction audit | `AttendanceTest` and the attendance journey: a locked day refuses marks, a second person decides, both are logged |
| Excel import round trip | student import tests; 1000 rows checked in 1.1 s and admitted in 23.9 s |
| No S1 or S2 bug open | none known |

### Phase 2: what was run (2026-12-23, local machine)

| Check | Result |
|---|---|
| Backend tests (Pest, real MySQL) | 180 passed, 2353 assertions; 2 skipped because they need Redis |
| Browser journeys (Playwright, real API and database) | 23 of 23 passed on the final code, in two runs: 19 in the full run, and the other 4 in a second run. Their sign-ins had timed out while the development machine was out of memory |
| Web app unit tests (Vitest) | 34 passed |
| Pint, PHPStan level 6, TypeScript, ESLint | clean |
| Phase 2 migrations | applied, rolled back and applied again |
| OpenAPI export | 121 paths, 161 operations, committed |
| Secret scan (Gitleaks) of the new commits | no secrets found |

### Phase 2: what was not run

| Gap | How to close it |
|---|---|
| GitHub checks on this branch (coverage, images, Redis tests) | they start when the owner approves pushing `feat/school-erp-phase-2` |
| Load test, penetration test, production deployment | Phase 8 |
| Hindi wording and the consent notice not reviewed by a native speaker or a lawyer (Q3) | before real families use it |

### Phase 2: known limits

- Uploaded files are checked by content but not scanned for viruses.
- Excel exports are built while the person waits; very large schools may need them in the background later.
- The month report becomes a PDF through the browser's print window.
- A family gets no message about an absence, and parents cannot sign in to see their child, until Phase 6.
- Leaving is recorded, but there is no transfer certificate (Phase 6) or dues check (Phase 3).
- The demo schools have students but no sample applications or attendance.

### Phase 1: what was run (2026-12-23, local machine: PHP 8.5, Node 22, MySQL 8.4)

| Check | Result |
|---|---|
| Backend tests (Pest, real MySQL) | 132 passed, 1034 assertions; 2 skipped because they need Redis |
| Those 2 against a real Redis 7.4 | passed |
| Browser journeys (Playwright, real API and database) | 16 of 16 passed, including tenant isolation and accessibility scans |
| Web app unit tests (Vitest) | 34 passed |
| Pint, PHPStan level 6, TypeScript, ESLint | clean |
| `composer audit`, `npm audit` | no known vulnerabilities |
| OpenAPI export | 57 paths, 67 operations, committed |
| Encrypted backup, restored into an empty database | worked; a restore over a non-empty database is refused |
| Compose files | valid for development and production |
| GitHub checks | all jobs pass (commit 568377b): tests with 91.7 % line coverage, web app, browser journeys, secret scan, both images built, stack started and signed in to through Nginx, both images scanned. Earlier runs failed and led to fixes, including a high-severity busybox flaw in the base image (CVE-2026-124747) |

### Phase 1: what was not run

| Gap | Why | How to close it |
|---|---|---|
| Docker images not built on the development machine | no permission for the Docker socket | CI does it; `make up` on a machine with Docker access |
| No load test, penetration test or production deployment | planned for Phase 8 | — |
| Hindi wording not reviewed by a native speaker | needs a person | before GA |

### Phase 1: known limits

- Plan prices are empty until the owner sets them (Q1); subscriptions work without them.
- The staff limit is stored but not counted until staff records exist (Phase 3). Students are counted since Phase 2.
- `export_jobs`, `number_sequences` and `system_health_checks` were moved to the phases that need them.
- Files are kept on a private volume; S3 needs one extra package (`DEPLOYMENT_GUIDE.md` §2).
- Names of default roles are shown in English in both languages.
- PHPStan runs at level 6, not the planned maximum.

---

## 2. Phase 0 deliverable checklist (21)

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

## 4. Quality checks on Phase 0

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
| Q9 | ~~`users` uniqueness~~ — resolved 2026-12-23: one account per email across the platform | — | Engineering |

---

## 6. Next actions — Phase 2 (`DEVELOPMENT_ROADMAP.md` §3)

1. ~~Academic setup: sessions, classes, sections, subjects, streams, holidays, teacher assignments (FR-ACA-*, W2)~~ — built 2026-12-23.
2. ~~Students, guardians and enrolments (FR-STU-*)~~ — built 2026-12-23.
3. ~~Admissions: enquiry to enrolment, documents, Excel import (FR-ADM2-*, W3)~~ — built 2026-12-23.
4. ~~Attendance with cut-off and corrections (FR-ATT-1/2/3, W4), promotion (W2.3) and basic reports~~ — built 2026-12-23.
5. Owner reviews Phase 2. Phase 3 (fees, payments, payroll, leave) starts after approval.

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
| 2026-12-23 | **Phase 1 built:** tenancy, sign-in with two-step verification, 17 roles, invitations, school setup, subscriptions and plan gates, audit log, support access, platform console, web app (en/hi), Docker files, CI workflow | Phase 1 |
| 2026-12-23 | Fixed: a new school's owner could be left without access by a stale shared permission cache (ADR-006 amended, regression test added) | Phase 1 |
| 2026-12-23 | Fixed: the OpenAPI export wrote invalid empty schemas and described settings as a list | Phase 1 |
| 2026-12-23 | Decided: cookie and bearer sessions, school held on the token, scramble instead of l5-swagger, one account per email (ADR-001, 004, 005, 006, 008) | Phase 1 |
| 2026-12-23 | Development database migrated and seeded with the two demo schools; nothing dropped | Phase 1 |
| 2026-12-23 | **Phase 1 approved by owner** → Phase 2 opened; branch `feat/school-erp-phase-1` pushed on request | Owner |
| 2026-12-23 | Academic setup built: 8 tables, 29 routes, 5 screens in two languages (ADR-016) | Phase 2 |
| 2026-12-23 | Fixed: the web app dropped the stale-tab school check from addresses that already had a filter; the server's own checks were not affected | Phase 2 |
| 2026-12-23 | Student register, guardians, consent, files, Excel import, admissions, daily attendance, promotion and basic reports built: 14 tables, 16 screens in two languages (ADR-017) | Phase 2 |
| 2026-12-23 | Changed: the receptionist role may read years and classes, because an enquiry names both | Phase 2 |
| 2026-12-23 | Fixed before release: two buttons whose spoken name did not contain their visible text (voice control), and a report column that showed its template | Phase 2 |
