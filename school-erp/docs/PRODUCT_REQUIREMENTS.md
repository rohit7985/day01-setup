# Product Requirements Document (PRD) — School ERP & HRMS

Version: 0.1 (Phase 0 draft)
Date: 2026-12-18
Status: Awaiting approval
Related: docs/DECISIONS.md (technical decisions), docs/SRS.md (system requirements), docs/USER_STORIES.md, docs/WORKFLOWS.md

---

## 1. Product vision

A production-oriented, secure, affordable, mobile-first **multi-tenant SaaS** that runs the daily
operations of Indian private schools (Classes 1–12): admissions, student information, academics,
attendance, examinations, fees, HRMS/payroll, communication and reporting — in **English and
Hindi**, on **slow internet connections**, for **non-technical staff**.

**Initial target market:** private schools in Mariahu, Jaunpur district, Uttar Pradesh, India.
**Future market:** private schools across India.
**Business model:** subscription SaaS (monthly/annual), tiered plans, trial periods.
**Boards:** CBSE, ICSE, UP Board and other configurable state boards.
**Locale:** INR currency, Asia/Kolkata timezone, academic session default April–March.

## 2. Personas

| Persona | Primary needs |
|---|---|
| School Owner | Revenue visibility (fees, expenses), multi-branch control, subscription value |
| Principal / School Admin | Daily operations, attendance strength, staff discipline, reports |
| Accountant | Fee collection, receipts, reconciliation, outstanding dues, cashbook |
| HR Manager | Employees, leave, payroll, documents, appraisals, exits |
| Class / Subject Teacher | Mark attendance, enter marks, homework, communicate with parents |
| Admission Officer | Enquiries, applications, document verification, enrolment |
| Parent / Guardian | Child attendance, fees, results, notices, homework — on a low-end phone |
| Student | Timetable, homework, results, announcements |
| Platform Super Admin | School onboarding, subscriptions, system health, support, audit |

## 3. Scope — functional requirements by module

Requirement IDs are stable (`FR-<MODULE>-<n>`). "MVP" marks Phase 1–6 priorities.

### 3.1 Tenancy & subscriptions (MVP)
- FR-TEN-1 Register a school; generate unique school code; unique subdomain/tenant identifier.
- FR-TEN-2 Custom branding: school name, logo, colours applied across portal and documents.
- FR-TEN-3 Multiple branches per school (Enterprise), each with own address/staff/students.
- FR-TEN-4 School-specific settings: academic sessions, working days, holiday calendar, timings,
  fee structures, grading systems, roles, notification preferences, document templates.
- FR-TEN-5 Subscription plans (Starter/Professional/Enterprise), monthly & annual billing, trials,
  usage limits, module feature flags, expiry, school activation/suspension.
- FR-TEN-6 Controlled data export and offboarding; **no automatic data deletion on expiry** —
  read-only/export grace period.
- FR-TEN-7 Enforce tenant isolation at DB query, authorization, API, cache, queue, storage and
  reporting levels; never trust a client-supplied tenant id without membership validation.

### 3.2 Authentication & authorization (MVP)
- FR-AUTH-1 Email+password login, hashing, password reset, email verification.
- FR-AUTH-2 Optional MFA; **mandatory for platform Super Admin**.
- FR-AUTH-3 Rate limiting, secure session/token handling, logout-all, last-login visibility.
- FR-AUTH-4 17 default roles (Platform Super Admin → Parent/Guardian) + school-defined custom
  roles and permissions; module-level and record-level authorization (e.g., class teacher sees
  only assigned classes; parent sees only authorized children).
- FR-AUTH-5 Platform support access to school data: restricted, time-limited, explicitly
  granted, fully audited.

### 3.3 Platform Super Admin (MVP)
- FR-ADM-1 Dashboard: registered/active/trial schools, expired subscriptions, total students,
  employees, MRR, subscription revenue.
- FR-ADM-2 School onboarding, activation/suspension, impersonation-free support flow.
- FR-ADM-3 Subscription plan/limit/feature management; support tickets; system health;
  platform audit logs; tenant usage statistics.

### 3.4 School management (MVP)
- FR-SCH-1 School profile: name, logo, registration/affiliation details, UDISE code, address,
  contact, principal info.
- FR-SCH-2 Branch management, academic year configuration (April–March default, configurable),
  working days, holiday calendar, school timings.
- FR-SCH-3 Departments, designations, houses, classrooms, policies, document templates,
  notification preferences.

### 3.5 Academics (MVP)
- FR-ACA-1 Academic sessions, classes (1–12), sections, subjects, subject groups, streams
  (Science/Commerce/Humanities/school-defined for Classes 11–12 — **configurable, not hardcoded**).
- FR-ACA-2 Class teachers, subject teachers, teacher allocations, class capacity.
- FR-ACA-3 Roll number assignment (manual + bulk), compulsory/optional subjects.
- FR-ACA-4 Academic calendar; class promotion with preserved historical records;
  academic history per student.

### 3.6 Admissions (MVP)
- FR-ADM2-1 Lifecycle: Enquiry → Application → Document Verification → Assessment/Interview →
  Approval → Fee Collection → Enrollment. Online and offline enquiries.
- FR-ADM2-2 Configurable admission form fields and document requirements.
- FR-ADM2-3 Admission number generation; student & guardian capture; previous school details.
- FR-ADM2-4 Document uploads (validated); application status tracking; approve/reject with
  reasons.
- FR-ADM2-5 Admission fee generation; class/section allocation; student & parent account
  creation; admission register; admission reports; bulk admission via Excel.

### 3.7 Student Information System (MVP)
- FR-STU-1 Central profile: admission no., roll no., name, photo, DOB, gender, class/section,
  session, guardians, emergency contact, address, previous school, admission date, documents,
  status (Active/Inactive/Transferred/Withdrawn/Graduated).
- FR-STU-2 Linked histories: attendance, fee, examination, achievements, transport allocation,
  scholarship/concession.
- FR-STU-3 Promotion, section transfer, withdrawal, alumni, transfer certificate generation.
- FR-STU-4 Siblings linked to one parent account; data minimization — collect sensitive data
  only when necessary.

### 3.8 Attendance (MVP)
- FR-ATT-1 Student: daily/period-wise/bulk marking; Present/Absent/Late/Half-day/Approved
  leave/Holiday; correction requests with approval workflow.
- FR-ATT-2 Configurable percentage calculation excluding non-working days per school policy.
- FR-ATT-3 Monthly reports, Excel/PDF export, parent absence notifications.
- FR-ATT-4 Employee: check-in/out, manual marking, shifts, working hours, late/early/half-day/
  overtime, regularization, holiday/weekly-off, monthly summaries, payroll integration.
- FR-ATT-5 Optional biometric integration via adapter; biometric data not required by core.

### 3.9 Leave management (MVP)
- FR-LV-1 Configurable leave types (casual, sick, earned, maternity, paternity, comp-off, LWP,
  custom); allocation, accrual, balance, carry-forward rules.
- FR-LV-2 Application, multi-level approval, rejection, cancellation, holiday-aware calculation,
  leave calendar, encashment where applicable, payroll integration, reports.
- FR-LV-3 Prevent overlapping requests and negative balances.

### 3.10 Payroll (MVP)
- FR-PAY-1 Configurable salary components (basic, HRA, DA, transport/other allowances,
  incentives, bonuses, overtime, arrears) and deductions (EPF, ESI, TDS, PT, LWP, advance,
  loan recovery, custom).
- FR-PAY-2 Salary structure templates; employee assignment; effective-dated revisions.
- FR-PAY-3 Monthly processing: attendance-based calculation, preview, approval, locking,
  payment records, PDF payslips, bank payment export, reports, full & final settlement.
- FR-PAY-4 **No hardcoded statutory rates** — configurable, effective-dated rules; decimal
  arithmetic; deterministic, auditable, unit-tested calculations.

### 3.11 Fees & finance (MVP)
- FR-FEE-1 Fee categories (admission, tuition, annual, exam, transport, library, computer,
  activity, custom); class-wise and student-specific structures; monthly/quarterly/annual
  billing, installments, due dates, late fees.
- FR-FEE-2 Discounts, sibling concessions, scholarships, RTE-related arrangements.
- FR-FEE-3 Payments: cash, UPI, cheque, bank transfer, online gateway (Razorpay); partial and
  advance payments; outstanding balances; reminders.
- FR-FEE-4 Receipts (numbered), cancellation, refunds; collection reports; daily collection
  register; reconciliation.
- FR-FEE-5 Gateway webhook signature verification + idempotency; **never trust frontend-only
  success**; no duplicate receipts/payments; transactions auditable — reversal/adjustment
  entries, never silent deletion.

### 3.12 Examinations (Phase 5)
- FR-EXM-1 Configurable exam types, schedules, subject max/pass marks, theory/practical/internal/
  project marks; term-based, annual, periodic patterns — **board-configurable, no hardcoded
  single grading scheme**.
- FR-EXM-2 Grade configuration; marks entry + bulk import; verification; approval; publication.
- FR-EXM-3 Draft → Submitted → Approved → Published states; published results immutable except
  via approved correction with audit trail.
- FR-EXM-4 Report cards, student/subject/class performance analysis, promotion recommendations.

### 3.13 Timetable (Phase 5)
- FR-TT-1 Class & teacher timetables, subject/classroom allocation, period duration, breaks,
  teacher availability, substitutes, weekly view, printable.
- FR-TT-2 Conflict detection: no teacher, classroom or section double-booking.

### 3.14 Homework & learning (Phase 5)
- FR-HW-1 Homework/assignments with due dates, attachments, submissions, feedback, status;
  study materials; syllabus management and completion tracking. Lightweight for low bandwidth.

### 3.15 Parent & student portals (Phase 6)
- FR-PRT-1 Parent: multiple children, attendance, fee dues, online payment, receipts, results,
  report cards, homework, timetable, notices, leave requests, PTM appointments, teacher chat.
- FR-STU-2 portal: profile, attendance, timetable, homework, materials, exam schedule, published
  results, announcements.
- FR-PRT-2 Student-level authorization on **every** endpoint.

### 3.16 Communication (Phase 6)
- FR-COM-1 Announcements, circulars, push/email/SMS/WhatsApp notifications, fee reminders,
  attendance alerts, exam notifications, holiday notices.
- FR-COM-2 Notification templates, scheduling, delivery status, retries, per-user preferences;
  queued via background workers; official APIs + consent/template rules.
- FR-COM-3 Never send confidential student/employee data through insecure channels.

### 3.17 Certificates & documents (Phase 6)
- FR-DOC-1 ID cards (student/employee), transfer certificate, bonafide, character certificate,
  admission letter, fee receipt, report card, appointment/experience/relieving letters, payslips.
- FR-DOC-2 School-specific templates, logos, signatures, unique document reference numbers;
  authenticated or privacy-preserving verification.

### 3.18 Transport (Phase 7)
- FR-TRN-1 Vehicles, drivers, vehicle documents, routes, stops, student allocation, transport
  fees, maintenance, fuel, transport attendance, emergency contacts. GPS optional and
  access-restricted; child-privacy review required.

### 3.19 Library (Phase 7)
- FR-LIB-1 Categories, authors, publishers, ISBN, inventory, copies, barcode; memberships;
  issue/return/renewal; overdue fines; lost/damaged; reports.

### 3.20 Inventory (Phase 7)
- FR-INV-1 Assets (furniture, computers, lab/sports equipment, stationery), suppliers, purchase
  requests/orders, stock entries/issues, allocation, maintenance, reports.

### 3.21 Finance & accounting (Phase 4–7)
- FR-FIN-1 Income/expense categories, cashbook, bankbook, ledger, fee & payroll integration,
  vendor payments, expense approval, budget, reports, accounting export. Operational records
  first; double-entry only after requirements validated.

### 3.22 Front office (Phase 7)
- FR-FO-1 Visitor registration, gate passes, parent appointments, admission enquiries,
  correspondence in/out, complaints, helpdesk, PTM management.

### 3.23 Reports & analytics (MVP for basics)
- FR-RPT-1 Role dashboards (school: students, teachers, today's attendance, admissions, fee
  collection, dues, payroll, income/expense, upcoming exams/events).
- FR-RPT-2 Reports: strength, class-wise enrolment, admission/withdrawal registers, attendance,
  leave balances, service records, payroll, fee collection, outstanding, results, academic
  performance, transport, library, inventory, audit history.
- FR-RPT-3 Date/class/branch filters, server-side pagination, PDF/Excel/CSV export.
- FR-RPT-4 Configurable UDISE+/board exports as files; **no government portal integration
  claims** without verified authorized API.

### 3.24 AI features (Phase 9, optional)
- FR-AI-1 Natural-language report summaries, notice drafting, feedback drafting, question-paper
  assistance, policy search, school assistant. Human review mandatory; no identifiable student
  data to external AI without legal basis + school authorization; no autonomous high-impact
  decisions (admissions, grading, discipline, termination).

## 4. Non-functional requirements

| ID | Requirement | Target |
|---|---|---|
| NFR-1 | Availability | 99.5% monthly for core API (excl. planned maintenance) |
| NFR-2 | API latency | p95 < 500 ms for list endpoints with ≤100 rows (server-side paginated) |
| NFR-3 | Page load | First meaningful content < 3 s on 3G/low-end Android |
| NFR-4 | Concurrency | Support 200 concurrent users per instance; horizontal app scaling |
| NFR-5 | Data scale | 5,000 students / 300 staff per school; 500 schools per deployment initially |
| NFR-6 | Accessibility | WCAG 2.2 AA for core flows; keyboard navigable |
| NFR-7 | Languages | English + Hindi UI (100% of MVP strings) |
| NFR-8 | Security | OWASP ASVS L1 baseline; see SECURITY_POLICY.md |
| NFR-9 | Privacy | DPDP-aware; see PRIVACY_REQUIREMENTS.md |
| NFR-10 | Backup | Nightly encrypted DB backup, RPO ≤ 24 h, RTO ≤ 4 h |
| NFR-11 | Audit | All privileged/financial actions audit-logged with actor, IP, before/after |
| NFR-12 | Browser support | Last 2 versions Chrome/Firefox/Edge/Safari; Android Chrome ≥ 90 |

## 5. Subscription tiers

| Capability | Starter | Professional | Enterprise |
|---|---|---|---|
| Students, admissions, attendance, fees, basic reports | ✔ | ✔ | ✔ |
| HRMS, payroll, examinations, parent portal, timetable, communication | — | ✔ | ✔ |
| Multi-branch, transport, library, inventory, advanced reports, custom integrations | — | — | ✔ |
| Usage limits (students/staff/branches) & trial | Configurable per plan (server-enforced feature flags + limits) | | |

Prices are **configurable in the admin console**; commercial rates to be set after market
research review (docs/MARKET_RESEARCH.md).

## 6. Explicit non-goals (v1)

- Microservices architecture; native mobile apps (API-ready, app later); LMS/video classes;
  government portal integrations; double-entry accounting (deferred); AI-driven autonomous
  decisions; Aadhaar/biometric data collection.

## 7. Success metrics (first 12 months post-launch)

- ≥ 20 paying schools in Jaunpur district; ≥ 60% monthly active usage of fee & attendance
  modules; parent portal adoption ≥ 50% of guardians; support tickets < 5 per school/month;
  payment success rate > 95%; NPS ≥ 40.

## 8. Assumptions & risks

- Assumption: schools can pay annually in advance via UPI/card through Razorpay.
- Assumption: Hindi translations reviewed by a native speaker before GA.
- Risk: DPDP phased commencement obligations — mitigated by privacy-by-design + legal review.
- Risk: low-bandwidth UX — mitigated by payloads ≤ 50 KB for common lists, pagination, gzip.
- Risk: fee workflow disputes — mitigated by immutable receipts + audit trail + reconciliation.
