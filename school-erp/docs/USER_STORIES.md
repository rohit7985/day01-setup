# User Stories — School ERP & HRMS

**Version:** 0.1 (Phase 0 draft) · Date: 2026-12-19 · Status: **draft for review**
Related: `PRODUCT_REQUIREMENTS.md` (FR IDs — every story traces to one), `USER_ROLES_PERMISSIONS.md` (who), `WORKFLOWS.md` (how), `SRS.md` §3.1, `TESTING_STRATEGY.md` §2 (coverage).

**Format:** `US-<persona>-<n>` · *As a … I want … so that …* · **AC** = acceptance criteria (Given/When/Then, testable) · **FR** = traced requirement · **Phase** = delivery phase from `DEVELOPMENT_ROADMAP.md`.
**Priority:** `M` = MVP (must), `H` = high, `M+` = post-MVP, `L` = later. AC marked ✅ are automated-test candidates; every MVP story must have ≥1 automated test (`TESTING_STRATEGY.md` §5).

---

## 1. Platform Super Admin (P-SA) — FR-ADM-*, FR-TEN-*

**US-SA-1** As a platform super admin I want a dashboard of active/trial/expired schools, student & employee counts, MRR and support queue, so that I can run the business.
**AC:** ✅ numbers are tenant-aggregate queries with no PII exposure; ✅ data refresh ≤ 5 min; ✅ restricted to `platform.*` permissions.
**FR:** FR-ADM-1 · **Phase:** MVP · **P:** M

**US-SA-2** As a platform super admin I want to onboard a school (create tenant, assign plan, send owner invite), so that it can start its trial.
**AC:** ✅ created school is `onboarding` with default roles/settings/sequences seeded; ✅ duplicate slug/code rejected; ✅ invite expires in 7 days and is resendable; ✅ action is audit-logged.
**FR:** FR-ADM-2, FR-TEN-1 · **Phase:** MVP · **P:** M

**US-SA-3** As a platform super admin I want to suspend/activate a school with a mandatory reason, so that abuse or non-payment can be handled without deleting data.
**AC:** ✅ suspension blocks tenant logins and writes immediately; ✅ owner is notified; ✅ data remains exportable (no deletion on expiry); ✅ every action audited with reason.
**FR:** FR-TEN-5, FR-TEN-6 · **Phase:** MVP · **P:** M

**US-SA-4** As a platform super admin I want time-boxed, justified access to a school's data for support, so that I can debug issues without routine exposure of student PII.
**AC:** ✅ requires explicit grant + justification text; ✅ expires automatically; ✅ every read by that session is audit-logged and visible to the school owner; ✅ no bulk export via this path.
**FR:** FR-AUTH-5 · **Phase:** MVP · **P:** M

**US-SA-5** As a platform super admin I want to manage plans, limits and module feature flags per subscription, so that tiers are enforced by the server, not the UI.
**AC:** ✅ exceeding a limit blocks the specific action with a clear upgrade message; ✅ no partial writes; ✅ plan change takes effect immediately and is audited.
**FR:** FR-TEN-5 · **Phase:** MVP · **P:** M

---

## 2. School Owner / Principal (P-PR) — FR-SCH-*, FR-RPT-*

**US-PR-1** As a principal I want the setup wizard (session → classes → subjects → fee structures → payroll → holidays), so that the school can go live without a consultant.
**AC:** ✅ resumable; ✅ each step validated before advancing; ✅ completion flips school to `active`; ✅ skipping shows a persistent checklist.
**FR:** FR-SCH-1/2/3, FR-TEN-4 · **Phase:** MVP · **P:** M

**US-PR-2** As a principal I want a single dashboard: today's attendance %, fees collected vs due, leave requests pending, staff attendance, admissions pipeline, so that I can run the morning meeting from one screen.
**AC:** ✅ p95 < 2 s; ✅ all figures tenant-scoped; ✅ drill-down links respect the same permissions as the target page.
**FR:** FR-RPT-1 · **Phase:** MVP · **P:** M

**US-PR-3** As a principal I want to approve/reject leave and admission decisions from the dashboard or email deep link, so that I am not bottlenecked by being at my desk.
**AC:** ✅ deep link requires re-authentication; ✅ decision writes an audit row with reason; ✅ concurrent duplicate decision is rejected (idempotent).
**FR:** FR-LV-2, FR-ADM2-4 · **Phase:** MVP · **P:** H

**US-PR-4** As a principal I want reports (enrolment, attendance, fee collection, exam results, staff headcount) exportable to Excel/PDF, so that I can submit them to the management/trust.
**AC:** ✅ export requires `*.export` permission; ✅ job runs async with tenant stamp; ✅ numbers match on-screen totals exactly.
**FR:** FR-RPT-2/3/4 · **Phase:** MVP · **P:** M

**US-PR-5** As a principal I want the UDISE+ DCF-format export of student, staff and school-profile data, so that annual reporting stops being manual re-entry.
**AC:** ✅ columns match the MoE DCF layout (`REGULATORY_RAW.md` §B); ✅ mandatory-field gaps reported per row before download; ✅ Aadhaar column omitted unless the school explicitly enabled collection.
**FR:** FR-RPT-3 (extension), FR-STU-1 · **Phase:** 6 · **P:** H

---

## 3. Admin / Office Staff (P-OA) — FR-ADM2-*, FR-STU-*, FR-FO-*

**US-OA-1** As front-office staff I want to log an admission enquiry in 30 seconds (name, class, phone, source), so that walk-ins are never lost.
**AC:** ✅ ≤ 4 required fields; ✅ duplicate phone shows a warning with existing record; ✅ draft deletable within 30 days only.
**FR:** FR-ADM2-1 · **Phase:** MVP · **P:** M

**US-OA-2** As admissions staff I want to move an application through states with required reasons on rejection, so that the pipeline is auditable.
**AC:** ✅ illegal transitions blocked server-side; ✅ rejection requires reason; ✅ every transition audit-logged with actor.
**FR:** FR-ADM2-1/4 · **Phase:** MVP · **P:** M

**US-OA-3** As admissions staff I want bulk import of students from Excel/CSV with a validation preview, so that migration from paper/Excel is not re-typed.
**AC:** ✅ preview shows per-row errors with line numbers; ✅ commit is transactional per batch; ✅ no row silently dropped; ✅ unique-key conflicts reported.
**FR:** FR-ADM2-5 · **Phase:** MVP · **P:** M

**US-OA-4** As admin staff I want to generate a transfer certificate with dues check, so that withdrawals are not released with outstanding fees.
**AC:** ✅ TC blocked while dues exist unless an authorized write-off is recorded (audited); ✅ TC numbered, immutable once issued; ✅ student status updated to transferred/withdrawn.
**FR:** FR-STU-3 · **Phase:** MVP · **P:** H

**US-OA-5** As admin staff I want configurable admission form fields and document checklists, so that each school's process (and board) is supported without code changes.
**AC:** ✅ fields are settings-driven; ✅ missing required documents block submission; ✅ changes are versioned/audited.
**FR:** FR-ADM2-2 · **Phase:** MVP · **P:** H

**US-OA-6** As front-office staff I want visitor log, gate pass and complaint registers, so that the office has a single register instead of a paper diary.
**AC:** ✅ entries tenant-scoped; ✅ gate pass prints with number; ✅ search by date/name within permission.
**FR:** FR-FO-1 · **Phase:** 7 · **P:** L

---

## 4. Teacher (P-TC) — FR-ACA-*, FR-ATT-*, FR-HW-*, FR-EXM-*

**US-TC-1** As a class teacher I want to mark my section's attendance in under 2 minutes (bulk present, tap absentees), so that instruction time is not lost.
**AC:** ✅ default = all present, explicit absent taps; ✅ save is one request, idempotent; ✅ after cut-off it creates a correction request instead of overwriting; ✅ works on a 3G connection (payload ≤ 50 KB).
**FR:** FR-ATT-1 · **Phase:** MVP · **P:** M

**US-TC-2** As a subject teacher I want to see only my assigned sections/subjects, so that the screen shows no irrelevant classes and no unauthorized students.
**AC:** ✅ server-side scope (R-CT); ✅ direct URL to an unassigned section → 404/403; ✅ scope re-evaluated on every request.
**FR:** FR-ACA-2, FR-AUTH-4 · **Phase:** MVP · **P:** M

**US-TC-3** As a teacher I want to enter marks with validation against max marks and a submission step, so that results are deliberate and correct.
**AC:** ✅ values > max or < 0 rejected; ✅ absent/deferred codes supported; ✅ submission after cut-off requires a reason; ✅ published results never editable directly.
**FR:** FR-EXM-1/2 · **Phase:** 5 · **P:** M+

**US-TC-4** As a teacher I want to post homework/study material to my sections with attachments, so that parents see it in one place.
**AC:** ✅ audience derived server-side from assignment; ✅ attachments scanned/allowlisted; ✅ Hindi + English notice text.
**FR:** FR-HW-1 · **Phase:** 5 · **P:** L

**US-TC-5** As a teacher I want to request a correction for a wrongly marked attendance day with a reason, so that the register stays trustworthy.
**AC:** ✅ original row retained; ✅ approval by admin required; ✅ both rows visible in history with actor + reason.
**FR:** FR-ATT-1 · **Phase:** MVP · **P:** H

---

## 5. HR / Payroll (P-HR) — FR-LV-*, FR-PAY-*, FR-ATT-4*

**US-HR-1** As HR staff I want to configure leave types, accrual, carry-forward and encashment rules with effective dates, so that each school's policy is expressible without code.
**AC:** ✅ rules are effective-dated; ✅ balances never go negative on approval; ✅ policy changes never rewrite closed periods.
**FR:** FR-LV-1 · **Phase:** MVP · **P:** M

**US-HR-2** As an employee-facing approver I want multi-level leave approval with delegation, so that approvals continue during absence.
**AC:** ✅ routing by department/role config; ✅ delegation is time-boxed and audited; ✅ rejection requires reason; ✅ employee sees the state live.
**FR:** FR-LV-2 · **Phase:** MVP · **P:** M

**US-HR-3** As a payroll admin I want to run a monthly payroll **preview** showing per-employee computation ingredients, so that I can verify before anything is committed.
**AC:** ✅ statutory deductions come from effective-dated rules (EPF/ESI/PT/bonus/gratuity — never hardcoded, ADR-007); ✅ each item stores base/rate/days/formula-version; ✅ exceptions list (missing bank details, negative net) blocks approval until resolved or explicitly overridden with reason.
**FR:** FR-PAY-1/2 · **Phase:** MVP · **P:** M

**US-HR-4** As a payroll approver I want approval separate from preparation, so that no one approves their own run (segregation of duties).
**AC:** ✅ preparer ≠ approver enforced; ✅ approval makes the run immutable; ✅ after lock, corrections happen only via a linked adjustment run.
**FR:** FR-PAY-3 · **Phase:** MVP · **P:** M

**US-HR-5** As an employee I want my payslip and leave balance in a self-service view, so that I stop asking HR for basic information.
**AC:** ✅ payslip PDF matches stored amounts exactly; ✅ only the employee (or HR per R-CONF) can see it; ✅ download is audit-logged.
**FR:** FR-PAY-4, FR-LV-3 · **Phase:** MVP · **P:** H

**US-HR-6** As HR I want employee onboarding (profile, documents, salary structure, statutory fields) and employment-history append-only records, so that career history is never lost.
**AC:** ✅ history rows are never updated in place; ✅ document uploads validated and access-controlled; ✅ statutory identifiers excluded from exports/logs.
**FR:** FR-STU-4 (employee equivalent), FR-PAY-1 · **Phase:** MVP · **P:** M

**US-HR-7** As HR I want recruitment (job postings → applications → interviews → offer → convert to employee), so that hiring stops living in email.
**AC:** ✅ candidate retention window enforced; ✅ candidate PII access limited to hiring roles; ✅ conversion creates the employee record without re-keying.
**FR:** (recruitment scope in PRD HRMS) · **Phase:** 4 · **P:** M+

---

## 6. Accountant / Finance (P-AC) — FR-FEE-*, FR-FIN-*

**US-AC-1** As an accountant I want to define fee structures (type, amount, frequency, due date, late fee) with effective dates, so that fee changes apply prospectively and audibly.
**AC:** ✅ existing invoices unaffected by edits; ✅ concessions recorded as explicit audited rows, never silent discounts; ✅ amounts are `DECIMAL(12,2)`.
**FR:** FR-FEE-1 · **Phase:** MVP · **P:** M

**US-AC-2** As an accountant I want invoice generation (scheduled/ad-hoc) with sequential numbering, so that receipts and invoices reconcile.
**AC:** ✅ numbers race-safe via `number_sequences`; ✅ issued invoices immutable (void + reissue instead of edit); ✅ duplicates impossible via unique key.
**FR:** FR-FEE-2 · **Phase:** MVP · **P:** M

**US-AC-3** As an accountant I want online fee collection (UPI/card via Razorpay) with **webhook-confirmed** success, so that money state is never wrong.
**AC:** ✅ client redirect alone never marks success; ✅ invalid signature rejected; ✅ duplicate webhook is a no-op (idempotent by `gateway_payment_id`); ✅ reconciliation report lists mismatches.
**FR:** FR-FEE-3/4 · **Phase:** MVP · **P:** M

**US-AC-4** As an accountant I want to record cash/cheque/NEFT payments with a verification step, so that offline money enters the system truthfully.
**AC:** ✅ manual success above a configurable threshold needs a second approver; ✅ receipt numbered and immutable; ✅ full audit trail.
**FR:** FR-FEE-3 · **Phase:** MVP · **P:** M

**US-AC-5** As an accountant I want refunds, receipt cancellation and concession/waiver workflows instead of "delete", so that the financial trail is legally sound.
**AC:** ✅ no delete endpoint exists for payments/receipts; ✅ refund creates a linked row; ✅ cancellation sets timestamp + reason, row retained.
**FR:** FR-FEE-5 · **Phase:** MVP · **P:** M

**US-AC-6** As an accountant I want a daily collection report and defaulters list with one-click reminders, so that follow-up is systematic.
**AC:** ✅ figures match invoice/payment ledgers exactly; ✅ reminders go through W10 with per-tenant caps; ✅ export permission enforced.
**FR:** FR-FIN-1, FR-RPT-3 · **Phase:** MVP · **P:** H

---

## 7. Parent / Guardian (P-PG) — FR-TT-*, parent portal

**US-PG-1** As a parent I want one login that shows all my children (siblings linked), so that I do not manage separate accounts.
**AC:** ✅ R-PC scoping: only authorised children; ✅ linking requires verification (phone/OTP or admin approval); ✅ cross-family data never visible.
**FR:** FR-STU-4, FR-AUTH-4 · **Phase:** 6 · **P:** M+

**US-PG-2** As a parent I want to see attendance, fee dues and pay online, get receipts, and see report cards, so that I stop calling the office.
**AC:** ✅ payment success only after webhook; ✅ receipt downloadable and immutable; ✅ p95 < 500 ms lists; ✅ page usable on low-end Android in < 3 s (NFR-3).
**FR:** FR-ATT-3, FR-FEE-3, FR-EXM-3 · **Phase:** 6 · **P:** M+

**US-PG-3** As a parent I want absence and payment-reminder notifications in my language (en/hi), so that I act on time.
**AC:** ✅ templates exist in both languages; ✅ missing Hindi falls back to English and is flagged S3; ✅ opt-out preferences respected.
**FR:** FR-COM-1 · **Phase:** 6 · **P:** M+

**US-PG-4** As a parent I want to view and correct my contact details and withdraw consent, so that I control my family's data.
**AC:** ✅ withdrawal is as easy as granting; ✅ correction is audited with before/after; ✅ withdrawal restricts processing without destroying required records (`PRIVACY_REQUIREMENTS.md` §4).
**FR:** (PRV-3) · **Phase:** 6 · **P:** H

**US-PG-5** As a parent I want to see homework and school announcements, so that the notice board replaces WhatsApp forwards.
**AC:** ✅ only classes my child is in; ✅ attachments allowlisted; ✅ Hindi/English.
**FR:** FR-COM-2/3, FR-HW-1 · **Phase:** 6 · **P:** L

---

## 8. Student (P-ST) — student portal

**US-ST-1** As a student I want read-only access to my own attendance, timetable, fees-paid and report cards, so that I can plan without asking anyone.
**AC:** ✅ R-SELF: read-only, own records only; ✅ no student directory/search; ✅ no public posting; ✅ age-gated (`PRIVACY_REQUIREMENTS.md` §8).
**FR:** FR-AUTH-4 · **Phase:** 6 · **P:** L

**US-ST-2** As a student I want to submit homework/assignments online, so that submissions are timestamped and organised.
**AC:** ✅ late submission flagged per policy; ✅ file allowlist + size cap; ✅ teacher-only visibility.
**FR:** FR-HW-1 · **Phase:** 5 · **P:** L

---

## 9. Platform Engineer (P-EN) — NFRs

**US-EN-1** As an engineer I want every tenant model to fail an architecture test when the `BelongsToSchool` scope is missing, so that isolation can never silently regress.
**AC:** ✅ test enumerates models; ✅ CI red on violation.
**FR:** FR-TEN-7 · **Phase:** MVP · **P:** M

**US-EN-2** As an engineer I want an automated tenant-isolation suite over every read/write endpoint, so that cross-tenant leaks are impossible to ship.
**AC:** ✅ covers all routes automatically (route introspection); ✅ runs on every PR.
**FR:** FR-TEN-7 · **Phase:** MVP · **P:** M

**US-EN-3** As an engineer I want generated OpenAPI specs diffed in CI, so that the API documentation (`API_DOCUMENTATION.md`) never drifts.
**AC:** ✅ undocumented endpoint = CI failure; ✅ breaking change fails diff unless versioned.
**FR:** (NFR/API) · **Phase:** MVP · **P:** M

**US-EN-4** As an engineer I want seeded demo data (one school, classes, students, payroll, fees) so that demos and tests are deterministic.
**AC:** ✅ idempotent seed; ✅ no production PII; ✅ runs in < 60 s.
**FR:** (tooling) · **Phase:** MVP · **P:** M

---

## 10. Story ↔ phase summary

| Phase | Stories |
|---|---|
| MVP | US-SA-1..5, US-PR-1/2/4, US-OA-1..5, US-TC-1/2/5, US-HR-1..6, US-AC-1..6, US-EN-1..4 |
| 4 (HRMS+finance deepening) | US-HR-7, financial reporting extensions |
| 5 (exams/timetable) | US-TC-3, US-TC-4, US-PR-3 (exam leg) |
| 6 (portals/communication/documents) | US-PR-3 (deep-link leg), US-PR-5, US-PG-1..5, US-ST-1 |
| 7 (transport/library/inventory/front office) | US-OA-6, US-ST-2, later portal features |

**Coverage rule (from `TESTING_STRATEGY.md` §5):** a phase is "done" only when every MVP/`M` story in it has passing automated tests for its AC and no open S1/S2 bugs.
