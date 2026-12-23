# Development Roadmap — School ERP & HRMS

**Version:** 0.2 · Updated: 2026-12-23 · Status: Phase 0 approved 2026-12-20; **Phase 1 approved 2026-12-23; Phase 2 in progress**
Related: `PRODUCT_REQUIREMENTS.md` (module → phase mapping), `USER_STORIES.md` §10 (story → phase), `TESTING_STRATEGY.md` §5 (definition of done), `DECISIONS.md` ADR-014 (tiers ↔ modules), `PROGRESS.md` (live status).

> **Duration estimates are relative (2-week sprints), not commitments.** Dates are intentionally not
> pinned until Phase 0 is approved and a team size is confirmed. Dependencies are explicit so the
> sequence can be re-planned without re-deriving the whole plan.

---

## 0. Phase map (summary)

| Phase | Name | Delivers | Gate to exit |
|---|---|---|---|
| **0** | Research & planning | 21 planning documents, sourced research, ADRs | Owner approval of this plan ✅ 2026-12-20 |
| **1** | Foundation | skeleton, tenancy, auth/RBAC, audit, CI, feature gates | isolation suite green in CI; 40+ tests ✅ 2026-12-23 |
| **2** | Academics, students, admissions, attendance | session/classes/subjects, student master, admission pipeline, attendance | W1–W4 flows demoable end-to-end ← *you are here* |
| **3** | Fees, payments, payroll, leave | invoicing, Razorpay webhook money path, payroll runs, leave ledger | **MVP feature-complete → closed beta** |
| **4** | HRMS depth, finance, UDISE exports | recruitment→exit, accounting basics, UDISE/CSV exports, reports v2 | accountants' UAT pass; export matches DCF layout |
| **5** | Exams, timetable, homework | marks, grading, report cards, substitution, assignments | published results immutable; timetable clash checks |
| **6** | Portals, communication, documents | parent/student portals, notifications (en/hi), certificates | portal adoption in beta; bilingual completeness 100% |
| **7** | Transport, library, inventory, front office, offline | module set + low-bandwidth attendance sync | offline sync conflict tests green |
| **8** | Hardening & GA | perf tuning, pentest, DR rehearsal, support SLA, pricing launch | pentest findings closed; RTO rehearsal ≤ 4 h |
| **9** | AI features (optional) | summaries, notice drafting, policy search | human-review gate + no-PII-to-external check |

MVP = Phases 1–3 (matches PRD MVP scope minus Phase 5/6 modules, which the PRD already schedules later).

---

## 1. Phase 0 — Research & planning (approved 2026-12-20)

**Deliverables:** README, AGENTS, and the 19 `docs/*.md` files (see `PROGRESS.md`), plus `docs/research/*` evidence.
**Work:** competitor research (9 vendors), regulatory research (DPDP, UDISE+, CBSE, payroll statutes), local market dataset analysis, package compatibility verification, 15 ADRs.
**Exit criteria:** all 21 deliverables written and cross-consistent · every factual claim sourced/tagged · **owner approval** · open questions triaged (`DECISIONS.md`).

---

## 2. Phase 1 — Foundation (≈ 6 sprints)

**Scope**
1. Laravel 13 skeleton + modular directory structure + module dependency rules (arch tests).
2. Docker Compose local env; GitHub Actions CI with all gates (`TESTING_STRATEGY.md` §6).
3. Multi-tenancy: `schools`, `school_memberships`, `SchoolScope`, tenant resolver middleware, two seeded demo schools (ADR-002).
4. Auth: Sanctum login/logout/reset/MFA, rate limiting, logout-all (SEC-A-*).
5. RBAC: Spatie roles/permissions seeded with the 17 default roles, policies, permission middleware, record-level rule scaffolding (ADR-006, `USER_ROLES_PERMISSIONS.md`).
6. Audit logging (append-only) + correlation ids + structured redacted logs.
7. Subscriptions, plans, feature gates, plan-limit enforcement (ADR-014).
8. Frontend shell: router, auth flow, layout, theme tokens, i18n scaffolding (en/hi), component library per `UI_UX_GUIDELINES.md` §4.
9. **Tenant isolation suite** over every route + architecture tests (the #1 risk control).
10. OpenAPI generation + drift check; API error envelope; pagination/filter conventions.

**Exit criteria:** CI green with lint/type/tests/scan · isolation suite covers 100% of routes · security headers + deny-by-default verified (SEC-* tests) · a non-developer can log in, switch tenant, and see an empty dashboard · docs updated with anything discovered.

**Explicitly out of scope:** any business module.

**Result (2026-12-23):** all ten scope items are built. The Docker
images are built and started by CI. Details in `PROGRESS.md` §1.

---

## 3. Phase 2 — Academics, students, admissions, attendance (≈ 8 sprints)

**Scope:** academic sessions/classes/sections/subjects/streams/teacher assignments/holidays (FR-ACA-*, W1–W2) · student master + guardians + enrollments + promotion with preserved history (FR-STU-*, W2) · admission enquiry→application→approval→enrolment pipeline with document upload and Excel import (FR-ADM2-*, W3) · student attendance with cut-off lock and corrections + reports (FR-ATT-1/2/3, W4) · basic reports & dashboards (FR-RPT-1/2) · school profile/settings (FR-SCH-*).

**Dependencies:** Phase 1 (tenancy, RBAC, audit, CI).
**Built 2026-12-23, waiting for approval.** Moved out: the fee step of admission (Phase 3), period-wise attendance (Phase 5), absence messages and parent or student accounts (Phase 6). Details: ADR-017.
**Exit criteria:** W1–W4 demoable end-to-end with tests at §2 layers · promotion history proven immutable in tests · attendance cut-off/correction audit verified · Excel import round-trip tested · no S1/S2 open.

---

## 4. Phase 3 — Fees, payments, payroll, leave (≈ 10 sprints) → **MVP**

**Scope:** fee structures/assignments/concessions/invoices (FR-FEE-1/2, W7) · Razorpay order + **webhook-confirmed** payments + receipts + refunds + reconciliation (FR-FEE-3/4/5, `API_DOCUMENTATION.md` §4) · offline payments with second-approver control · payroll: components/structures/**effective-dated rules**/runs/payslips with immutable approval (FR-PAY-*, W6, ADR-007) · leave types/requests/approvals/ledger (FR-LV-*, W5) · employee master + attendance→payroll proration · exports (Excel/PDF) for the MVP reports.

**Dependencies:** Phase 2 (students to invoice), Phase 1 (audit, RBAC, money conventions).
**Exit criteria:** **money tests** — webhook idempotency, signature rejection, no silent financial delete, decimal exactness, run immutability, ledger sum invariant (all green) · payroll preview → approve → pay → lock exercised in E2E · segregation-of-duties enforced · privacy register PRV-1…12 green · performance budgets met (NFR-2/3) · **closed beta with 1–3 real schools.**

---

## 5. Phase 4 — HRMS depth, finance, UDISE exports (≈ 6 sprints)

**Scope:** recruitment → offer → onboarding, performance reviews, training, exit records + full & final (HRMS pillar) · income/expense categories, bank/cash book, budgets, vendor payments (FR-FIN-*, Phase 4–7 finance) · **UDISE+ DCF export** + document checklist (ADR-015: exports only, no gov API claims) · employee self-service payslip/leave portal-lite · report v2 with saved filters.

**Dependencies:** Phase 3 (payroll data), `REGULATORY_RAW.md` §B field list.
**Exit criteria:** DCF export validated field-by-field against the MoE PDF · accountant UAT pass · recruitment retention window enforced (PRV/D7).

---

## 6. Phase 5 — Exams, timetable, homework (≈ 7 sprints)

**Scope:** examinations/schedule/marks with validation and moderation (W8) · grading scales (school-configurable) · report cards immutable after publish + `result_corrections` · timetables + substitutions + clash detection · homework/submissions/study material.

**Dependencies:** Phase 2 (sections/subjects/teachers).
**Exit criteria:** published-result immutability tested · timetable clash tests · marks entry UX ≤ target time in usability check.

---

## 7. Phase 6 — Portals, communication, documents (≈ 7 sprints)

**Scope:** parent portal (children, attendance, fees + pay, report cards, announcements) and student portal (read-only, age-gated, R-SELF) · consent management + data-request (access/correction/erasure) flows → **PRV register exercised end-to-end** · notifications (in-app/email/SMS/WhatsApp) with en/hi templates and cost caps (W10) · document templates (TC, bonafide, ID card, payslip, receipt) with DomPDF · conversations (moderated).

**Dependencies:** Phase 3 (fees in portal), Phase 1 (consent primitives), `PRIVACY_REQUIREMENTS.md`.
**Exit criteria:** bilingual completeness 100% (NFR-7) · consent withdrawal + erasure workflow demoable with certificate · cross-family/child isolation tests green · accessibility gate (axe + keyboard) green on portal pages.

---

## 8. Phase 7 — Transport, library, inventory, front office, offline (≈ 7 sprints)

**Scope:** transport (routes/stops/allocations/maintenance/fuel), library (catalogue/issue/fines), inventory (items/stock/PO/assets), front office (visitors/gate pass/appointments/complaints/correspondence) · **low-bandwidth/offline attendance sync** with conflict resolution (differentiator #3, `MARKET_RESEARCH.md` §2.5).

**Dependencies:** Phase 2 (students), Phase 3 (fees for transport charges).
**Exit criteria:** offline sync conflict tests green · module feature flags respect plan tiers (ADR-014) · stock ledger append-only invariant tested.

---

## 9. Phase 8 — Hardening & GA (≈ 4 sprints)

**Scope:** performance pass against NFR-1/2/3/4 with load tests (`TESTING_STRATEGY.md` §7) · third-party penetration test + remediation · DR restore rehearsal ≤ 4 h (RTO) · backup/erasure runbooks executed · support SLA published · pricing page + self-serve export guarantee live (differentiators #1, #7) · monitoring/alerting complete · Hindi review by native speaker · legal review of privacy notice + processor terms (`PRIVACY_REQUIREMENTS.md` §11).

**Exit criteria:** pentest S1/S2 closed · RTO/RPO rehearsal logged · 99.5% availability measured over the soak window · all Phase 0 open questions resolved or explicitly deferred · **GA go/no-go recorded in `PROGRESS.md`.**

---

## 10. Phase 9 — AI features (optional, later)

FR-AI-1 scope only: report summaries, notice/feedback drafting, question-paper assistance, policy search — **human review mandatory, no identifiable student data to external AI without legal basis + school authorization, no autonomous high-impact decisions.** Requires its own ADR (vendor, data-flow, retention) before any code.

---

## 11. Cross-cutting, continuous work (every phase)

| Workstream | Cadence | Evidence |
|---|---|---|
| Testing + coverage thresholds | every PR | `TESTING_STRATEGY.md` §4–5 |
| Tenant isolation suite | every PR | §3 |
| Doc sync (dictionary/ER/API/PRD) | same PR as code change | `DATA_DICTIONARY.md` §16 |
| Security gates (gitleaks, audit, deps) | every PR | `SECURITY_POLICY.md` §8 |
| Privacy inventory check | any new data field | `PRIVACY_REQUIREMENTS.md` §2 |
| Usability check with a non-developer | per MVP screen | `UI_UX_GUIDELINES.md` §12 |
| Backup restore rehearsal | quarterly | `DEPLOYMENT_GUIDE.md` §7 |
| Dependency upgrades | monthly (minor/patch) | CI audit |

---

## 12. Risk register (roadmap-level)

| # | Risk | Impact | Mitigation |
|---|---|---|---|
| R1 | Tenant isolation defect ships | **Critical** (S1) | isolation suite + arch tests in CI from Phase 1; two-school E2E |
| R2 | Money correctness (rounding, double pay, webhook replay) | Critical | decimal + idempotency + reconciliation tests; sandbox gateway E2E |
| R3 | Statutory rules change / wrong assumptions | High | effective-dated configurable rules; **no hardcoded rates**; citations stored (`REGULATORY_RAW.md`) |
| R4 | Privacy/legal exposure (DPDP) | High | privacy-by-design register; no Aadhaar/biometrics; counsel review before GA |
| R5 | Scope creep across 9 phases | High | phase gates + PRD non-goals; new scope = PRD update first |
| R6 | Small team bandwidth | High | modular monolith, reuse component library, no microservices/mobile apps in v1 |
| R7 | Low-bandwidth UX fails in target market | Medium | payload budgets, pagination, Phase 7 offline sync |
| R8 | Incumbent price response (free tiers) | Medium | transparency + HRMS depth positioning (`MARKET_RESEARCH.md` §6) |
| R9 | Hindi quality | Medium | native review (PRD §8), completeness CI check, S3 bug class |
| R10 | Search-engine/verification limits in research | Low | all claims tagged; gaps listed as open questions |

---

## 13. Approval gate (Phase 0 → Phase 1)

Phase 1 must not start until the owner confirms:
1. This phase plan and its ordering (or supplies a revised order).
2. The MVP definition (Phases 1–3 → closed beta) and tier mapping (ADR-014).
3. Priority of the differentiators chosen in `MARKET_RESEARCH.md` §2.5.
4. Resolution/deferral of the open questions in `DECISIONS.md` (pricing, hosting region, legal review scope, team size).
