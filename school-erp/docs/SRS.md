# Software Requirements Specification (SRS) — School ERP & HRMS

| | |
|---|---|
| Document ID | SRS-001 |
| Version | 0.1 (Phase 0 draft) |
| Date | 2026-12-18 |
| Status | Awaiting approval |
| Style | IEEE 830-1998 (adapted, concise) |
| FR/NFR source of truth | docs/PRODUCT_REQUIREMENTS.md (PRD v0.1) |
| Anchor decisions | docs/DECISIONS.md (ADR-001 … ADR-015) |
| Companion documents | docs/USER_STORIES.md (prioritised backlog), docs/API_DOCUMENTATION.md (API conventions) |

**Ground rules for this document**

1. `FR-*` and `NFR-*` IDs are inherited **verbatim** from the PRD. This SRS restates each PRD
   requirement as a testable *"The system shall …"* statement and attaches a verification code.
   It never widens, narrows or contradicts the PRD or the ADR log.
2. IDs prefixed `EIF-` (external interface) and `DQ-` (data) are **SRS-local** — new requirements
   derived from the PRD/ADRs that had no ID there.
3. Genuinely undecided items are marked **Open question** and listed in §6.

### Verification notation (used in every requirements table)

| Code | Meaning |
|---|---|
| U | Pest unit test — pure calculation / rule logic (ADR-012) |
| F | Pest feature test — HTTP request/response + DB assertions |
| E | Playwright E2E against the real Docker stack (ADR-012) |
| I | Tenant-isolation test — two seeded demo schools; cross-tenant access must fail (ADR-002/012) |
| A | Audit-log assertion — privileged/financial action writes actor, IP, before/after (NFR-11) |
| M | Manual checklist / UI review documented in the test plan |
| P | Performance / load test (NFR-2, NFR-4, NFR-5) |
| S | Security or privacy checklist vs SECURITY_POLICY.md / PRIVACY_REQUIREMENTS.md (NFR-8/9) |

---

## 1. Introduction

### 1.1 Purpose

This SRS specifies the functional, interface, data and non-functional requirements of the
**School ERP & HRMS** multi-tenant SaaS for Indian private schools (Classes 1–12). It is written
for the implementation and QA team, the PRD owner and reviewers of Phase 0. It refines the PRD
into verifiable statements; where the PRD or ADR log is silent or ambiguous, the item is flagged
as an **Open question** rather than decided here.

Audience and use: every user story in `USER_STORIES.md` and every endpoint in
`API_DOCUMENTATION.md` must trace back to an FR/NFR ID in this document. A requirement change
requires updating the PRD (and this SRS) first, then the ADR log if the change is architectural.

### 1.2 Scope

**In scope**

- The server-side application: modular monolith Laravel 13 REST API (`/api/v1`), queue workers,
  scheduler, background jobs.
- The web SPA (React 19) for school staff, parents, students and platform admins.
- Functional modules: Tenancy, Auth, Platform Admin, School, Academics, Admissions, Students,
  Attendance, Leave, Payroll, Fees, Examinations, Timetable, Homework, Portals, Communication,
  Certificates, Transport, Library, Inventory, Finance, Front Office, Reports, Subscriptions,
  AI-future (§3.1).
- Integrations: Razorpay, email/SMS/WhatsApp providers, S3-compatible storage, Excel/PDF
  generation (§3.2).
- Multi-tenancy, RBAC, audit, privacy controls, subscription feature gating.

**Out of scope (v1 non-goals, PRD §6):** microservices; native mobile apps (API-ready only);
LMS/video classes; government portal integrations (ADR-015); double-entry accounting (deferred);
AI-driven autonomous decisions; Aadhaar/biometric data collection (ADR-011).

**Product boundary:** the system *configures and records* school policy (sessions, grading, leave
rules, fee structures); it does not decide school policy. Statutory rates are configuration, never
hardcoded (FR-PAY-4, ADR-007).

### 1.3 Definitions and abbreviations

Short list here; full glossary in §5 (Appendix A). **Tenant / school:** one billing and data
isolation unit identified by `school_id`. **FR/NFR:** functional / non-functional requirement.
**ADR:** architecture decision record (DECISIONS.md). **RBAC:** role-based access control.
**MFA:** multi-factor authentication. **Feature flag:** server-side module gate driven by the
subscription (ADR-014). **Horizon:** Laravel queue dashboard/worker manager (ADR-008).
**Signed URL:** time-limited S3 URL issued after an authorization check (ADR-009).

### 1.4 References

| Ref | Document | Status | Role in this SRS |
|---|---|---|---|
| [1] | docs/PRODUCT_REQUIREMENTS.md | exists (v0.1) | Source of all FR/NFR IDs, personas, tiers, non-goals |
| [2] | docs/DECISIONS.md | exists | Anchor ADRs 001–015; must not be contradicted |
| [3] | docs/SECURITY_POLICY.md | referenced by ADR-011, to be authored | Full control set for NFR-8 / §3.5 |
| [4] | docs/PRIVACY_REQUIREMENTS.md | referenced by ADR-011, to be authored | DPDP-aware controls for NFR-9 / §3.4–3.5 |
| [5] | docs/TESTING_STRATEGY.md | referenced by ADR-002, to be authored | Test levels backing the verification codes |
| [6] | docs/WORKFLOWS.md | referenced by PRD | State machines (admissions, leave, exams) |
| [7] | docs/API_DOCUMENTATION.md | this Phase 0 series | API conventions for §3.2 |
| [8] | docs/USER_STORIES.md | this Phase 0 series | Backlog traceable to this SRS |
| [9] | docs/DEPLOYMENT_GUIDE.md | referenced by ADR-013, to be authored | Runtime environment for §2.4 |
| [10] | OWASP ASVS L1, OWASP Top 10, WCAG 2.2 AA, IEEE 830 | external | Baselines for NFR-6, NFR-8 |

### 1.5 Overview

§2 describes the product perspective, user classes, operating environment, constraints and
assumptions. §3 contains the specific requirements: functional (§3.1, one subsection per module),
external interfaces (§3.2), non-functional (§3.3, NFR-1…12 copied from the PRD), data (§3.4) and
security/privacy (§3.5). §4 defines verification and traceability. §5 is the glossary.

---

## 2. Overall description

### 2.1 Product perspective

The system is a **single multi-tenant SaaS product**, not a set of separately deployable systems.

- **Modular monolith (ADR-001):** one Laravel 13 / PHP 8.4 application with business logic under
  `app/Domain/<Domain>/` (Services/Actions), thin controllers, event-driven background work via
  Laravel Queues + Horizon (ADR-008). Module boundaries are enforced by convention and
  architectural tests; a later split-out (e.g., AI) requires a new ADR.
- **Shared-database tenancy (ADR-002):** every tenant-owned table carries a non-null `school_id`
  FK; global scope `SchoolScope` via the `BelongsToSchool` trait; composite unique constraints are
  tenant-scoped; cache keys, queue payloads, storage paths (`schools/{id}/…`), exports and reports
  are tenant-prefixed. **Tenant context is resolved from the authenticated user's membership,
  never from a client-supplied tenant id alone.**
- **Layers:** React 19 SPA (ADR-004) → REST `/api/v1` JSON with Sanctum bearer tokens (ADR-005)
  → controllers → module Services/Actions → MySQL 8.4 / Redis / S3-compatible storage
  (ADR-009) with async jobs for heavy work (ADR-008).
- **Runtime:** Docker Compose — nginx, php-fpm app, queue worker, scheduler, MySQL 8.4, Redis,
  MinIO in dev (ADR-013). GitHub Actions runs lint, typecheck, tests and builds on every push/PR
  (ADR-012).
- **Money & audit:** `DECIMAL(12,2)` INR, no floats, completed financial transactions never
  deleted (reversals/adjustments), payment success confirmed only by verified webhook
  (ADR-007).

```
[Browser: Chrome/Firefox/Edge/Safari, Android Chrome ≥90]
        │  HTTPS, JSON, Bearer token, locale en/hi
        ▼
[Nginx] ──► [Laravel API /api/v1] ──► [Modules: Tenancy, Academics, SIS, Payroll, Fees, …]
                   │                        │
                   │                        ├──► [MySQL 8.4]  (school_id scoped, SchoolScope)
                   │                        ├──► [Redis / Horizon] (queues, cache)
                   │                        └──► [S3/MinIO] schools/{id}/… private + signed URLs
                   ├──► [Razorpay] orders + verified webhooks
                   └──► [SMTP / SMS / WhatsApp providers] queued notifications
```

### 2.2 User classes and characteristics

FR-AUTH-4 mandates **17 default roles**. The roster below is the Phase 0 planning proposal;
role rows carry `school_id`, platform-level roles carry `school_id = NULL` (ADR-006).

**Open question:** the PRD does not enumerate the 17 role names — the roster must be frozen with
the PRD owner before Phase 1 scaffold (FR-AUTH-4).

| # | Role | Level | Primary characteristics / skills | Typical permissions (FR refs) |
|---|---|---|---|---|
| 1 | Platform Super Admin | Platform | Technical operator; MFA mandatory | FR-ADM-1…3, FR-TEN-5/6, audit |
| 2 | Platform Support Agent | Platform | Non-technical support; time-limited grants | FR-ADM-3 tickets, FR-AUTH-5 |
| 3 | School Owner | School | Business owner; low frequency, high value | FR-ADM-1 school dashboards, FR-FIN, FR-TEN-5 |
| 4 | Principal | School | Daily operations; reports and approvals | FR-RPT-1, approvals, FR-ACA |
| 5 | School Administrator | School | Config-heavy power user | FR-SCH, FR-ACA, FR-TEN-4 |
| 6 | Accountant | School | Numeric, receipt-focused, cash handling | FR-FEE-3/4, FR-FIN, FR-RPT-3 |
| 7 | HR Manager | School | Staff lifecycle, policy-aware | FR-LV, FR-PAY, FR-ATT-4, service records |
| 8 | Payroll Officer | School | Month-end deadline; precision | FR-PAY-1…4 (restricted HR subset) |
| 9 | Admission Officer | School | Seasonal high volume, document checks | FR-ADM2-1…5 |
| 10 | Class Teacher | School | Time-poor, mobile-first | FR-ATT-1 for own class, FR-HW, FR-COM |
| 11 | Subject Teacher | School | Narrow scope | FR-EXM-2 marks, FR-ACA-2 allocations |
| 12 | Exam Controller | School | Accuracy and immutability focused | FR-EXM-1…4 |
| 13 | Librarian | School | Transactional, barcode-driven | FR-LIB-1 |
| 14 | Transport Manager | School | Safety-conscious, roster-driven | FR-TRN-1 |
| 15 | Office Assistant (Front Office) | School | Reception workflow | FR-FO-1 |
| 16 | Student | School | Low-end phone, read-mostly | FR-STU-2 portal, FR-HW submissions |
| 17 | Parent / Guardian | School | Non-technical; may have 1–N children | FR-PRT-1, FR-PRT-2 |

Usage assumptions: non-technical staff (PRD personas), minimal training, mobile-first for
parents/students, desktop for accountant/HR/payroll.

### 2.3 Operating environment

| Dimension | Requirement |
|---|---|
| Browsers | Last 2 versions of Chrome, Firefox, Edge, Safari; Android Chrome ≥ 90 (NFR-12) |
| Devices | Low-end Android phones (2 GB RAM class) for parents/students; desktop for back-office |
| Network | 3G / high-latency links; common list payloads ≤ 50 KB, gzip, async heavy work (PRD §8, ADR-008) |
| Locale | UI English + Hindi (NFR-7, ADR-010); server formatting per locale; `en`/`hi` |
| Timezone | All timestamps stored UTC, displayed Asia/Kolkata (ADR-010) |
| Currency | INR, `DECIMAL(12,2)` (ADR-007) |
| Academic calendar | Default April–March, fully configurable (ADR-010, FR-TEN-4) |
| Server | Linux, Docker Compose: nginx, php-fpm (PHP 8.4), queue worker, scheduler, MySQL 8.4, Redis, MinIO/S3 (ADR-003/013) |
| Queues | Redis + Horizon; daily scheduler jobs (leave accrual, fee reminders, subscription expiry, attendance %) (ADR-008) |
| External services | Razorpay (payments), SMTP/email provider, SMS provider, WhatsApp Business API (opt-in templates), S3-compatible object storage |
| Outputs | DomPDF (PDF), Laravel Excel (xlsx/csv) (ADR-003/009) |

### 2.4 Constraints

**Technical (from DECISIONS.md — binding):**

| Area | Constraint | ADR |
|---|---|---|
| Architecture | Modular monolith, `app/Domain/<Domain>/`, no microservices | ADR-001 |
| Tenancy | Shared DB, `school_id` scoping, server-side tenant resolution | ADR-002 |
| Backend | Laravel 13, PHP 8.4 pinned in Docker/CI, committed `composer.lock` | ADR-003 |
| Frontend | React 19 + Vite + Tailwind 4 + shadcn/ui SPA; TanStack Query for all fetching; RHF + Zod | ADR-004 |
| API | REST under `/api/v1`, Sanctum tokens, OpenAPI via dedoc/scramble, spec diffed in CI | ADR-005 |
| AuthZ | Spatie RBAC, per-school roles, Policies for record scope, subscription feature gate | ADR-006 |
| Finance | `DECIMAL(12,2)`, no floats, reversal-not-delete, webhook-only payment confirmation | ADR-007 |
| Async | Redis queue + Horizon; jobs carry `school_id` and re-derive tenant context | ADR-008 |
| Files | S3-compatible, private ACL, `schools/{id}/…`, signed URL access | ADR-009 |
| i18n | en/hi, Asia/Kolkata, INR, April–March default | ADR-010 |
| Security | OWASP baseline, MFA for platform admin, rate limits, encrypted bank columns, full audit, no Aadhaar/biometrics | ADR-011 |
| Testing | Pest 5 + Playwright; two demo schools prove isolation; CI on every push/PR | ADR-012 |
| Deployment | Docker Compose, nightly encrypted backups, no destructive prod commands | ADR-013 |
| Licensing | Starter/Professional/Enterprise feature gates enforced **server-side** | ADR-014 |
| Compliance claims | No government-portal integration claims; exports are files only | ADR-015 |

**Regulatory/privacy:** DPDP-aware design; technical controls are necessary but not sufficient
for legal compliance — items requiring counsel live in PRIVACY_REQUIREMENTS.md (ADR-011, DECISIONS
open question 3). No Aadhaar or biometric collection by default (ADR-011; FR-ATT-5 keeps biometric
as an optional adapter only).

**Business:** subscription tiers with server-enforced feature flags and usage limits (ADR-014);
prices configurable in the admin console, commercial rates pending market research (PRD §5,
DECISIONS open question 5).

**Process:** docs-first Phase 0; CI gates (lint, typecheck, tests, build) on every push (ADR-012).

### 2.5 Assumptions and dependencies

| ID | Assumption / dependency | Source | Impact if false |
|---|---|---|---|
| AS-1 | Razorpay merchant account + API credentials available for the target market | DECISIONS Q1 | Phase 4 online fees fall back to offline modes |
| AS-2 | WhatsApp Business API cost/consent model acceptable for small schools | DECISIONS Q2 | WhatsApp channel deferred; SMS/email only |
| AS-3 | DPDP phased commencement dates and education-specific exemptions known before GA | DECISIONS Q3 | Privacy requirements need legal re-review |
| AS-4 | UP payroll rules (e.g., Professional Tax applicability) validated by a CA before payroll Phase 4 | DECISIONS Q4 | Payroll deduction rules may change |
| AS-5 | Hindi translations reviewed by a native speaker before GA | PRD §8 | NFR-7 sign-off delayed |
| AS-6 | Schools can pay annually in advance via UPI/card through Razorpay | PRD §8 | Subscription billing design changes |
| AS-7 | SECURITY_POLICY.md, PRIVACY_REQUIREMENTS.md, TESTING_STRATEGY.md authored in Phase 0/1 | ADR-011/002 | §3.5 controls lack their reference baseline |
| AS-8 | Competitor pricing reviewed before commercial launch (Phase 8) | DECISIONS Q5 | Plan prices stay placeholder |
| AS-9 | 3G/low-end device constraints dominate UX decisions (≤ 50 KB lists, pagination, gzip) | PRD §8 | NFR-2/3 at risk |

---

## 3. Specific requirements

### 3.1 Functional requirements

Each row is a testable restatement of a PRD requirement; the Verification column uses the codes
defined at the top of this document.

#### 3.1.1 Tenancy (FR-TEN-1, FR-TEN-2, FR-TEN-3, FR-TEN-4, FR-TEN-7)

| FR ID | Requirement | Verification |
|---|---|---|
| FR-TEN-1 | The system shall register a school as a tenant, generating a unique school code and a unique subdomain/tenant identifier, and shall reject duplicates. | F |
| FR-TEN-2 | The system shall apply tenant branding (school name, logo, colours) consistently across the portals and all generated documents. | F, M |
| FR-TEN-3 | The system shall support multiple branches per school (Enterprise tier), each with its own address, staff and students, scoped to the branch. | F, I |
| FR-TEN-4 | The system shall persist school-specific settings (academic sessions, working days, holiday calendar, timings, fee structures, grading systems, roles, notification preferences, document templates) and shall apply them to all dependent calculations. | U, F |
| FR-TEN-7 | The system shall enforce tenant isolation at database query, authorization, API, cache, queue, storage and reporting levels, and shall never trust a client-supplied tenant id without a server-side membership check. | I, S |

*FR-TEN-5 and FR-TEN-6 are grouped under Subscriptions (§3.1.24).*

#### 3.1.2 Authentication & authorization (FR-AUTH-1 … FR-AUTH-5)

| FR ID | Requirement | Verification |
|---|---|---|
| FR-AUTH-1 | The system shall authenticate users by email + password with server-side hashing (bcrypt/argon), shall support password reset via time-limited single-use tokens, and shall require email verification per school policy before first use. | F, S |
| FR-AUTH-2 | The system shall support optional MFA for all users and shall make MFA mandatory for the Platform Super Admin role (login refused until enrolled). | F, S |
| FR-AUTH-3 | The system shall rate-limit authentication and sensitive endpoints, shall issue and revoke secure Sanctum tokens, shall support logout-all (revoke every token of the user), and shall display the user's last-login timestamp. | F, A |
| FR-AUTH-4 | The system shall ship 17 default roles (Platform Super Admin → Parent/Guardian), shall allow school-defined custom roles bound to platform-defined permission strings, and shall enforce module-level permissions plus record-level policy checks (class-teacher scope, parent-child scope). | F, I |
| FR-AUTH-5 | The system shall permit platform support access to school data only when explicitly granted and time-limited, and shall write actor, reason and expiry to the audit log. | A, S |

#### 3.1.3 Platform Admin (FR-ADM-1 … FR-ADM-3)

| FR ID | Requirement | Verification |
|---|---|---|
| FR-ADM-1 | The system shall show a platform dashboard with registered/active/trial school counts, expired subscriptions, total students and employees, MRR and subscription revenue. | F, M |
| FR-ADM-2 | The system shall let a platform admin onboard, activate and suspend schools and shall provide a support flow that never impersonates a school user. | F, A |
| FR-ADM-3 | The system shall manage subscription plans, limits and feature flags; shall record support tickets; and shall expose system health, platform audit logs and per-tenant usage statistics. | F, A |

#### 3.1.4 School management (FR-SCH-1 … FR-SCH-3)

| FR ID | Requirement | Verification |
|---|---|---|
| FR-SCH-1 | The system shall store the school profile (name, logo, registration/affiliation details, UDISE code, address, contact, principal info) and render it on all school documents. | F, M |
| FR-SCH-2 | The system shall manage branches, the academic year (default April–March, configurable), working days, holiday calendar and school timings, and shall apply them to attendance, leave and timetable logic. | U, F |
| FR-SCH-3 | The system shall manage departments, designations, houses, classrooms, policies, document templates and notification preferences as tenant-scoped reference data. | F, I |

#### 3.1.5 Academics (FR-ACA-1 … FR-ACA-4)

| FR ID | Requirement | Verification |
|---|---|---|
| FR-ACA-1 | The system shall model academic sessions, classes 1–12, sections, subjects, subject groups and Class 11–12 streams (Science/Commerce/ Humanities/school-defined) as configuration, with no hardcoded stream or grading scheme. | U, F |
| FR-ACA-2 | The system shall record class teachers, subject teachers, teacher allocations and class capacity, and shall reject allocations that exceed capacity or conflict with the timetable. | F |
| FR-ACA-3 | The system shall support manual and bulk roll-number assignment and shall mark subjects compulsory or optional per class/stream. | F |
| FR-ACA-4 | The system shall maintain the academic calendar, shall perform class promotion while preserving historical records, and shall expose per-student academic history across sessions. | F, I |

#### 3.1.6 Admissions (FR-ADM2-1 … FR-ADM2-5)

| FR ID | Requirement | Verification |
|---|---|---|
| FR-ADM2-1 | The system shall support the admission lifecycle Enquiry → Application → Document Verification → Assessment/Interview → Approval → Fee Collection → Enrollment for both online and offline enquiries. | E, F |
| FR-ADM2-2 | The system shall allow configurable admission form fields and document requirements per school/session. | F |
| FR-ADM2-3 | The system shall generate admission numbers and capture student, guardian and previous-school details at application time. | F, I |
| FR-ADM2-4 | The system shall accept validated document uploads, shall track application status, and shall record approve/reject decisions with reasons. | F, A |
| FR-ADM2-5 | The system shall generate admission fees on approval, allocate class/section, create student and parent accounts, and produce the admission register, admission reports and bulk admission via Excel. | F, E |

#### 3.1.7 Student Information System (FR-STU-1 … FR-STU-4)

| FR ID | Requirement | Verification |
|---|---|---|
| FR-STU-1 | The system shall maintain a central student profile (admission no., roll no., name, photo, DOB, gender, class/section, session, guardians, emergency contact, address, previous school, admission date, documents, status Active/Inactive/Transferred/Withdrawn/Graduated). | F, I |
| FR-STU-2 | The system shall link attendance, fee, examination, achievement, transport-allocation and scholarship/concession histories to the student profile. | F |
| FR-STU-3 | The system shall support promotion, section transfer, withdrawal, alumni status and transfer-certificate generation, preserving prior-session records. | F, E |
| FR-STU-4 | The system shall link multiple siblings to one parent account and shall collect sensitive data only where a stated purpose requires it (data minimization). | F, S |

#### 3.1.8 Attendance (FR-ATT-1 … FR-ATT-5)

| FR ID | Requirement | Verification |
|---|---|---|
| FR-ATT-1 | The system shall support daily, period-wise and bulk student attendance marking with states Present/Absent/Late/Half-day/Approved leave/Holiday and a correction-request approval workflow. | F, E |
| FR-ATT-2 | The system shall calculate attendance percentages per configurable school policy, excluding non-working days. | U, F |
| FR-ATT-3 | The system shall produce monthly attendance reports with Excel/PDF export and shall notify parents of absences. | F, A |
| FR-ATT-4 | The system shall record employee check-in/out, manual marking, shifts, working hours, late/early/half-day/overtime, regularization, holiday/weekly-off, monthly summaries, and shall feed payroll. | U, F |
| FR-ATT-5 | The system shall offer biometric capture only through an optional adapter integration and shall not require biometric data in the core product. | M, S |

#### 3.1.9 Leave management (FR-LV-1 … FR-LV-3)

| FR ID | Requirement | Verification |
|---|---|---|
| FR-LV-1 | The system shall support configurable leave types (casual, sick, earned, maternity, paternity, comp-off, LWP, custom) with allocation, accrual, balance and carry-forward rules. | U, F |
| FR-LV-2 | The system shall handle leave application, multi-level approval, rejection, cancellation, holiday-aware day calculation, leave calendar, encashment where applicable, payroll integration and reports. | F, E |
| FR-LV-3 | The system shall prevent overlapping leave requests and negative leave balances at approval time. | F |

#### 3.1.10 Payroll (FR-PAY-1 … FR-PAY-4)

| FR ID | Requirement | Verification |
|---|---|---|
| FR-PAY-1 | The system shall configure salary components (basic, HRA, DA, transport/other allowances, incentives, bonuses, overtime, arrears) and deductions (EPF, ESI, TDS, PT, LWP, advance, loan recovery, custom). | U, F |
| FR-PAY-2 | The system shall support salary structure templates, employee assignment and effective-dated revisions. | U, F |
| FR-PAY-3 | The system shall run monthly payroll: attendance-based calculation, preview, approval, locking, payment records, PDF payslips, bank payment export, reports and full & final settlement. | U, F, A |
| FR-PAY-4 | The system shall use configurable, effective-dated statutory rules (no hardcoded rates), decimal arithmetic, and deterministic, auditable, unit-tested calculations. | U, A |

#### 3.1.11 Fees & finance — fees (FR-FEE-1 … FR-FEE-5)

| FR ID | Requirement | Verification |
|---|---|---|
| FR-FEE-1 | The system shall define fee categories (admission, tuition, annual, exam, transport, library, computer, activity, custom), class-wise and student-specific structures, billing cycles (monthly/quarterly/annual), installments, due dates and late fees. | U, F |
| FR-FEE-2 | The system shall apply discounts, sibling concessions, scholarships and RTE-related arrangements to a student's fee dues. | U, F |
| FR-FEE-3 | The system shall record payments by cash, UPI, cheque, bank transfer and online gateway (Razorpay), including partial and advance payments, outstanding balances and reminders. | F, E |
| FR-FEE-4 | The system shall issue sequentially numbered receipts, shall support cancellation and refunds, and shall produce collection reports, a daily collection register and reconciliation. | F, A |
| FR-FEE-5 | The system shall verify gateway webhook signatures, shall be idempotent on gateway payment/order ids, shall never trust frontend-only success, shall never create duplicate receipts/payments, and shall record reversals/adjustments instead of deleting transactions. | F, A, S |

#### 3.1.12 Examinations (FR-EXM-1 … FR-EXM-4) — Phase 5

| FR ID | Requirement | Verification |
|---|---|---|
| FR-EXM-1 | The system shall configure exam types, schedules, subject max/pass marks and theory/practical/internal/project mark components for term, annual and periodic patterns, with no single hardcoded grading scheme. | U, F |
| FR-EXM-2 | The system shall support grade configuration, marks entry and bulk import, verification, approval and publication of results. | F, E |
| FR-EXM-3 | The system shall enforce Draft → Submitted → Approved → Published states, and published results shall be immutable except via an approved correction that writes an audit trail. | F, A |
| FR-EXM-4 | The system shall generate report cards and student/subject/class performance analysis and shall propose promotion recommendations. | F, M |

#### 3.1.13 Timetable (FR-TT-1, FR-TT-2) — Phase 5

| FR ID | Requirement | Verification |
|---|---|---|
| FR-TT-1 | The system shall produce class and teacher timetables with subject/classroom allocation, period duration, breaks, teacher availability, substitutes, weekly view and printable output. | F, M |
| FR-TT-2 | The system shall detect and block conflicts so that no teacher, classroom or section is double-booked. | U, F |

#### 3.1.14 Homework & learning (FR-HW-1) — Phase 5

| FR ID | Requirement | Verification |
|---|---|---|
| FR-HW-1 | The system shall manage homework/assignments with due dates, attachments, submissions, feedback and status, plus study materials and syllabus completion tracking, using payloads small enough for low bandwidth. | F, M |

#### 3.1.15 Portals (FR-PRT-1, FR-PRT-2, FR-STU-2 portal instance) — Phase 6

| FR ID | Requirement | Verification |
|---|---|---|
| FR-PRT-1 | The system shall give parents a portal covering multiple children, attendance, fee dues, online payment, receipts, results, report cards, homework, timetable, notices, leave requests, PTM appointments and teacher chat. | E |
| FR-STU-2 (portal) | The system shall give students a portal with profile, attendance, timetable, homework, materials, exam schedule, published results and announcements. | E |
| FR-PRT-2 | The system shall enforce student-level authorization on **every** student/parent-facing endpoint (own children / own records only). | I, S |

**Open question (editorial):** the PRD reuses `FR-STU-2` for both SIS linked histories (§3.7) and
the student portal (§3.15). SRS keeps both usages verbatim; propose renumbering the portal item to
`FR-STU-5` in the next PRD revision to remove the duplicate ID.

#### 3.1.16 Communication (FR-COM-1 … FR-COM-3) — Phase 6

| FR ID | Requirement | Verification |
|---|---|---|
| FR-COM-1 | The system shall send announcements, circulars and notifications via push/email/SMS/WhatsApp, including fee reminders, attendance alerts, exam notifications and holiday notices. | F, M |
| FR-COM-2 | The system shall provide notification templates, scheduling, delivery status, retries and per-user preferences; delivery shall run on queued workers using official provider APIs with consent/template rules. | F |
| FR-COM-3 | The system shall never transmit confidential student or employee data through insecure or unapproved channels. | S, A |

#### 3.1.17 Certificates & documents (FR-DOC-1, FR-DOC-2) — Phase 6

| FR ID | Requirement | Verification |
|---|---|---|
| FR-DOC-1 | The system shall generate student/employee ID cards, transfer certificate, bonafide, character certificate, admission letter, fee receipt, report card, appointment/experience/relieving letters and payslips. | F, M |
| FR-DOC-2 | The system shall apply school-specific templates, logos, signatures and unique document reference numbers, and shall support authenticated or privacy-preserving verification of issued documents. | F, S |

#### 3.1.18 Transport (FR-TRN-1) — Phase 7

| FR ID | Requirement | Verification |
|---|---|---|
| FR-TRN-1 | The system shall manage vehicles, drivers, vehicle documents, routes, stops, student allocation, transport fees, maintenance, fuel, transport attendance and emergency contacts; GPS shall be optional, access-restricted and subject to a child-privacy review before enabling. | F, S |

#### 3.1.19 Library (FR-LIB-1) — Phase 7

| FR ID | Requirement | Verification |
|---|---|---|
| FR-LIB-1 | The system shall manage categories, authors, publishers, ISBN, inventory, copies and barcodes, memberships, issue/return/renewal, overdue fines, lost/damaged items and library reports. | F |

#### 3.1.20 Inventory (FR-INV-1) — Phase 7

| FR ID | Requirement | Verification |
|---|---|---|
| FR-INV-1 | The system shall track assets (furniture, computers, lab/sports equipment, stationery), suppliers, purchase requests/orders, stock entries/issues, allocation, maintenance and inventory reports. | F |

#### 3.1.21 Finance & accounting (FR-FIN-1) — Phase 4 (basics) → Phase 7 (full)

| FR ID | Requirement | Verification |
|---|---|---|
| FR-FIN-1 | The system shall record income/expense categories, cashbook, bankbook, ledger, fee and payroll integration, vendor payments, expense approval, budget, reports and accounting export as operational records; double-entry shall be deferred until requirements are validated. | F, A |

#### 3.1.22 Front office (FR-FO-1) — Phase 7

| FR ID | Requirement | Verification |
|---|---|---|
| FR-FO-1 | The system shall record visitor registration, gate passes, parent appointments, admission enquiries, correspondence in/out, complaints, helpdesk tickets and PTM management. | F |

#### 3.1.23 Reports & analytics (FR-RPT-1 … FR-RPT-4) — MVP basics

| FR ID | Requirement | Verification |
|---|---|---|
| FR-RPT-1 | The system shall render role dashboards (school: students, teachers, today's attendance, admissions, fee collection, dues, payroll, income/expense, upcoming exams/events) with data scoped to the viewer's role and tenant. | F, I |
| FR-RPT-2 | The system shall produce the report set: strength, class-wise enrolment, admission/withdrawal registers, attendance, leave balances, service records, payroll, fee collection, outstanding, results, academic performance, transport, library, inventory and audit history. | F |
| FR-RPT-3 | The system shall filter reports by date/class/branch, shall paginate server-side, and shall export to PDF/Excel/CSV asynchronously. | F, P |
| FR-RPT-4 | The system shall generate configurable UDISE+/board export files for manual submission and shall make no government-portal integration claim (ADR-015). | M, S |

#### 3.1.24 Subscriptions (FR-TEN-5, FR-TEN-6) — flags Phase 1, billing Phase 8

| FR ID | Requirement | Verification |
|---|---|---|
| FR-TEN-5 | The system shall manage subscription plans (Starter/Professional/Enterprise), monthly and annual billing, trials, usage limits, module feature flags, expiry and school activation/suspension, with feature access enforced server-side (never UI-only). | F, I |
| FR-TEN-6 | The system shall support controlled data export and offboarding, and shall **not** delete data automatically on expiry — instead applying a read-only/export grace period. | F, S |

#### 3.1.25 AI features (FR-AI-1) — Phase 9, optional

| FR ID | Requirement | Verification |
|---|---|---|
| FR-AI-1 | The system shall offer natural-language report summaries, notice drafting, feedback drafting, question-paper assistance, policy search and a school assistant, with mandatory human review, no identifiable student data sent to external AI without a legal basis and school authorization, and no autonomous high-impact decisions (admissions, grading, discipline, termination). | S, M |

### 3.2 External interface requirements

`EIF-*` IDs are SRS-local. API-level conventions (paths, envelopes, errors) are specified in
`docs/API_DOCUMENTATION.md`.

| ID | Requirement | Verification |
|---|---|---|
| EIF-1 | The system shall expose all business functionality as REST over HTTPS under `/api/v1`, consuming and producing `application/json` (UTF-8), with success and error envelopes as defined in API_DOCUMENTATION.md. | F |
| EIF-2 | The system shall publish an OpenAPI 3 specification generated from the code by dedoc/scramble, commit it to the repository, and fail CI when the committed spec is out of date. | F (CI) |
| EIF-3 | The system shall send transactional email (verification, password reset, notices, receipts) through a configured SMTP/API provider, queued with delivery status logged and bounded retries. | F |
| EIF-4 | The system shall send SMS through a provider adapter with per-school sender ID and credentials, queued, honouring DLT/template rules applicable in India. | F, M |
| EIF-5 | The system shall send WhatsApp messages only through the official Business API using opted-in template messages, and shall degrade to SMS/email when the channel is not configured. | M (pricing/consent: DECISIONS Q2) |
| EIF-6 | The system shall create Razorpay orders server-side, expose a webhook endpoint (`/api/v1/webhooks/razorpay`) with signature verification and idempotency keyed on gateway ids, and shall never confirm a payment from frontend callbacks alone (ADR-007, FR-FEE-5). | F, A |
| EIF-7 | The system shall store all uploaded/generated files on an S3-compatible disk under `schools/{school_id}/…` with private ACL and shall serve them only via short-lived signed URLs after an authorization check (ADR-009). | F, I |
| EIF-8 | The system shall generate Excel (Laravel Excel) and PDF (DomPDF) exports and certificates asynchronously, with tenant-prefixed storage paths and status endpoints for slow clients (ADR-008/009). | F, P |
| EIF-9 | The system shall deliver web push to opted-in portal users through a supported push provider, queued and tenant-tagged; push payload shall not contain confidential data (FR-COM-3). | F, S |

### 3.3 Non-functional requirements (copied from PRD §4, IDs unchanged)

| ID | Requirement | Target | Verification |
|---|---|---|---|
| NFR-1 | Availability | 99.5% monthly for core API (excl. planned maintenance) | P (uptime monitor + monthly report) |
| NFR-2 | API latency | p95 < 500 ms for list endpoints with ≤ 100 rows (server-side paginated) | P (load test, CI-scheduled) |
| NFR-3 | Page load | First meaningful content < 3 s on 3G / low-end Android | P (Playwright throttled 3G profile) |
| NFR-4 | Concurrency | Support 200 concurrent users per instance; horizontal app scaling | P (load test) + M (scaling runbook) |
| NFR-5 | Data scale | 5,000 students / 300 staff per school; 500 schools per deployment initially | P (seeded dataset + query timing) |
| NFR-6 | Accessibility | WCAG 2.2 AA for core flows; keyboard navigable | S/M (axe-core scan + manual keyboard pass) |
| NFR-7 | Languages | English + Hindi UI (100% of MVP strings) | F (CI translation-completeness check) |
| NFR-8 | Security | OWASP ASVS L1 baseline; see SECURITY_POLICY.md | S (checklist + automated scan + review) |
| NFR-9 | Privacy | DPDP-aware; see PRIVACY_REQUIREMENTS.md | S (requirements review checklist) |
| NFR-10 | Backup | Nightly encrypted DB backup, RPO ≤ 24 h, RTO ≤ 4 h | M (quarterly restore drill evidence) |
| NFR-11 | Audit | All privileged/financial actions audit-logged with actor, IP, before/after | F/A (audit row assertions) |
| NFR-12 | Browser support | Last 2 versions Chrome/Firefox/Edge/Safari; Android Chrome ≥ 90 | M (browser matrix smoke) + F (E2E on Chromium/WebKit) |

### 3.4 Data requirements

#### 3.4.1 Personal data collected, by data subject

| Data subject | Categories and example fields | Source | Sensitive / restricted handling | Minimization notes |
|---|---|---|---|---|
| **Student** (FR-STU-1, FR-ADM2-3) | Identity: full name, DOB, gender, photo; Academic: admission no., roll no., class/section, session, status, previous school; Contact: address, emergency contact; Family: linked guardians; Documents: uploads (birth certificate, previous TC, photos); Financial: fee dues, concessions/scholarships, transport allocation | Admission form (online/offline), staff entry, Excel import | Documents private on S3 (`schools/{id}/…`); bank/scholarship payout details (if any) encrypted | Collect only fields enabled in the configurable admission form (FR-ADM2-2); **no Aadhaar, no biometrics by default** (ADR-011); siblings share one parent account instead of duplicating guardian data (FR-STU-4) |
| **Guardian / Parent** (FR-ADM2-3, FR-STU-4) | Name, relation to student, phone, email, address, occupation (optional), login account, notification preferences, consent records | Admission form, staff entry, self-registration | Password hashes only; contact data is internal-confidential | One guardian record linked to N children; only contact fields required for notifications and verification; ID proofs collected only if the school's configurable form requires them |
| **Employee** (FR-PAY, FR-ATT-4, FR-SCH-3) | Identity: name, DOB, photo, contact, address; Employment: designation, department, category, joining date, service record, qualification, documents; Attendance/Leave: punches, balances; Payroll: salary structure, components/deductions, payslips, arrears, F&F; Financial: **bank account details (encrypted columns, ADR-011)**, PAN/tax identifiers where legally required, PF/ESI numbers where applicable | HR entry, documents, payroll runs | Bank details encrypted at rest; payslips private; audit on access (NFR-11) | Collect statutory identifiers only when the configured deduction rules require them; **Open question:** UP Professional Tax applicability (DECISIONS Q4) — do not collect PT data until validated |
| **Platform user** (Platform Super Admin, Support) | Name, email, MFA secret (encrypted), last login, support-grant records | Platform onboarding | MFA mandatory (FR-AUTH-2); support access time-limited and audited (FR-AUTH-5) | No school business data stored at platform level except aggregated usage/revenue metrics (FR-ADM-3) |

#### 3.4.2 Data lifecycle, retention and rights

| ID | Requirement | Verification |
|---|---|---|
| DQ-1 | The system shall store all timestamps in UTC and shall not retain personal data beyond the school's configured retention policy plus statutory audit retention. | F, S |
| DQ-2 | On subscription expiry the system shall **not** delete data; it shall switch the tenant to read-only/export grace mode until offboarding is completed (FR-TEN-6). | F |
| DQ-3 | The system shall support controlled data export (Excel/JSON + files) for a school and for individual data-subject access requests, logged in the audit trail. | F, A |
| DQ-4 | The system shall support erasure/anonymisation workflows only through an approved, audited offboarding process (never hard delete of financial records — ADR-007). | A, S |
| DQ-5 | File storage paths, cache keys, queue payloads, exports and reports shall be tenant-prefixed so that retention/erasure operations are scoped per tenant (ADR-002/009). | I |
| DQ-6 | Backup, export and email/SMS payloads shall be classified and handled per §3.5 data classification; backups encrypted at rest (NFR-10). | M, S |

**Open question:** exact retention periods for student/employee records and audit logs require
legal review under DPDP (DECISIONS Q3) — to be fixed in PRIVACY_REQUIREMENTS.md.

#### 3.4.3 Data classification (applies to all stored and transmitted data)

| Class | Examples | Controls |
|---|---|---|
| Public | School name, logo, public notices | Standard authz |
| Internal | Timetables, schedules, policy config | Tenant-scoped authz (FR-TEN-7) |
| Confidential | Attendance, marks, fees, leave, payslips | Permission + record-level policy (ADR-006), audit on export |
| Restricted | Bank details, MFA secrets, credentials, support grants | Encrypted columns/secrets, explicit grant, audit (ADR-011) |

### 3.5 Security and privacy requirements (summary)

Full control set: **SECURITY_POLICY.md** and **PRIVACY_REQUIREMENTS.md** (per ADR-011). Summary
of binding controls that every module must satisfy:

| Area | Requirement | Source |
|---|---|---|
| Credentials | Hashed passwords (bcrypt/argon), password reset + email verification, no plaintext secrets in code — env only | ADR-011, FR-AUTH-1 |
| MFA | Optional for school users, **mandatory for Platform Super Admin** | FR-AUTH-2 |
| Abuse prevention | Rate limiting on auth and sensitive endpoints; strict CORS; HTTPS-only in production | ADR-011, FR-AUTH-3 |
| Authorization | Four-part check for every request: (1) platform role, (2) school role, (3) record ownership/scope, (4) subscription feature gate | ADR-006 |
| Tenant isolation | Server-side membership resolution; `SchoolScope` global scope; automated isolation tests with two seeded schools; never trust client tenant id | ADR-002, FR-TEN-7 |
| Input/files | Validated uploads (mime/size), mass-assignment protection, strict request validation (Zod on client, FormRequest on server) | ADR-011, FR-ADM2-4 |
| Sensitive data | Encrypted columns for bank details; no Aadhaar/biometric collection by default | ADR-011, FR-ATT-5 |
| Audit | Full audit log of privileged and financial actions with actor, IP, before/after | NFR-11, FR-AUTH-5 |
| Payments | Webhook signature verification, idempotency, no frontend-trusted success, reversal-not-delete | ADR-007, FR-FEE-5 |
| Files | Private S3 ACL, short-lived signed URLs after policy check | ADR-009 |
| Communication | No confidential data through insecure channels; official provider APIs and consent/template rules | FR-COM-3 |
| AI | No identifiable student data to external AI without legal basis + school authorization; human review mandatory; no autonomous high-impact decisions | FR-AI-1 |
| Privacy | DPDP-aware data minimization, subject-access export, consent records; legal items flagged for counsel | NFR-9, §3.4, DECISIONS Q3 |

---

## 4. Verification and traceability

1. **Every requirement is verifiable.** Each FR/NFR/EIF/DQ row carries at least one verification
   code (§"Verification notation"). A requirement without an executable or checklist-based
   verification is not "done".
2. **Test levels (ADR-012):** U/F/I/A → Pest unit/feature tests; E → Playwright E2E against the
   real Docker stack with **two seeded demo schools** proving tenant isolation; P → scheduled load
   tests; M → documented manual checklists; S → security/privacy checklist mapped to ASVS L1.
3. **CI gates:** lint, typecheck, Pest, Playwright, OpenAPI spec freshness, translation
   completeness — on every push/PR (ADR-012, EIF-2, NFR-7).
4. **Traceability:** `USER_STORIES.md` stories reference FR IDs; `API_DOCUMENTATION.md` endpoint
   inventory references FR IDs via permissions/modules; test names embed the FR ID
   (e.g., `it('satisfies FR-FEE-5 webhook idempotency')`).
5. **Definition of done for a requirement:** code merged + tests for its verification codes
   green + audit/isolation implications considered + docs updated (PRD/SRS/ADR if semantics
   changed).
6. **Change control:** changes to FR meaning go to the PRD first; architectural consequences get a
   new ADR superseding the old one (DECISIONS.md ground rule).

---

## 5. Appendix A — Glossary

| Term | Definition |
|---|---|
| Academic session | School year for grouping classes/fees/exams; default April–March, configurable (ADR-010) |
| ADR | Architecture Decision Record; the log in docs/DECISIONS.md |
| ASVS | OWASP Application Security Verification Standard; L1 is the NFR-8 baseline |
| Branch | Enterprise-tier subdivision of a school with its own address/staff/students (FR-TEN-3) |
| Class / Section | Teaching group (Classes 1–12) and its subdivision; roll numbers are section-scoped |
| Consent record | Evidence of a user's opt-in for notifications (esp. WhatsApp, FR-COM-2) |
| DPDP | Digital Personal Data Protection Act (India); obligations to be validated by counsel |
| Feature flag | Server-side toggle granting module access based on the school's subscription (ADR-014) |
| FR / EIF / DQ / NFR | Functional / external-interface / data / non-functional requirement ID |
| Horizon | Laravel queue worker manager used for background jobs (ADR-008) |
| Idempotency key | Client-supplied unique key making a payment POST safely retryable (API_DOCUMENTATION.md) |
| Idempotency (webhook) | De-duplication of gateway callbacks keyed on gateway payment/order ids (FR-FEE-5) |
| LWP | Leave Without Pay; a configurable leave type (FR-LV-1) |
| MRR | Monthly Recurring Revenue from subscriptions (FR-ADM-1) |
| Payslip | Monthly salary statement PDF generated by payroll (FR-PAY-3) |
| RTE | Right to Education; fee concession arrangements referenced by FR-FEE-2 |
| SchoolScope | Global Eloquent scope applying `school_id` filtering (ADR-002) |
| Signed URL | Time-limited S3 URL issued only after an authorization check (ADR-009) |
| Tenant / school | One billing and data-isolation unit identified by `school_id` |
| TC | Transfer Certificate issued on withdrawal/graduation (FR-STU-3) |
| UDISE | School identification code used in Indian school reporting (FR-SCH-1, FR-RPT-4) |
| Webhook | Server-to-server callback from Razorpay confirming payment (EIF-6) |
| Reversal | Compensating financial entry; completed transactions are never deleted (ADR-007) |

---

*End of SRS-001 v0.1. Approval of this document plus PRODUCT_REQUIREMENTS.md and DECISIONS.md
gates the start of Phase 1.*
