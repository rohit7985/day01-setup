# Workflows — School ERP & HRMS (business process specifications)

**Version:** 0.2 · Updated: 2026-12-23 · Status: **draft for review**
Related: `PRODUCT_REQUIREMENTS.md` (FR IDs), `DATABASE_DESIGN.md` §8 (state machines), `USER_ROLES_PERMISSIONS.md` (actors), `SRS.md` §3.1, `USER_STORIES.md`.

**How to read:** each workflow lists actors, trigger, preconditions, the step sequence, state transitions, the data written, the audit requirement, and the failure/edge cases. State machines here are **authoritative** and must match `DATABASE_DESIGN.md` §8 — if they disagree, that is a doc bug to fix before Phase 1.

**Notation:** `→` next step; `[BR]` business rule; `[AUDIT]` append-only audit row required; `[403]` denial expected.

---

## W1 — School onboarding (tenant provisioning)

**Actors:** Platform super admin → School owner (admin).
**Trigger:** School signs up (trial) or a plan is sold. **Precondition:** platform is deployed.

1. Platform admin creates `schools` row → status `onboarding` `[AUDIT]` (platform-level, no `school_id` on the row itself).
2. System creates: default `school_settings`, `number_sequences`, plan/subscription row (`trial`), default roles from the seed (`USER_ROLES_PERMISSIONS.md` §2).
3. Owner invite email → owner sets password (+ MFA prompt) → first login.
4. **Setup wizard (ordered, resumable):** academic session → classes/sections → subjects → fee structures → employee departments/designations → payroll components → holiday calendar → notification templates (en+hi).
5. Data import step: students (CSV with preview/validation), employees, fee assignments. `[BR]` import is transactional per batch; rejected rows are reported with line numbers, never silently dropped.
6. Owner marks setup complete → school status `active` `[AUDIT]`.
**Edge cases:** invite expiry (7 days, resend); trial length configurable per plan; wizard abandoned → dashboard shows a "resume setup" checklist; setup completion is idempotent.
**Built in Phase 1:** steps 1–3 and 6, invitation expiry and resend, and the resumable setup checklist (profile, settings, logo, people). Step 4 grows as each module ships; step 5 (imports) starts in Phase 2.
**States:** `onboarding → active`. (Later: `suspended → offboarding → archived`, W12.)

---

## W2 — Academic session & promotion

**Actors:** School admin, Class teacher (assign), System.
**Trigger:** New session starts / annual promotion cycle.

1. Admin creates `academic_sessions` (name, start/end) `[BR]` years may not overlap; only one may be `current`. Starting a year closes the running one, which cannot be reopened (ADR-016).
2. Admin creates classes/sections **for the new session** (they are session-scoped), or copies them from another year. Teachers are assigned again.
3. **Promotion run:** pick a class of the running year → the system proposes the same section one class up, and passing out for the last class → a person reviews every student (moves up, repeats, passes out, decide later) → confirms. Pass criteria join the proposal once examinations exist (Phase 5).
4. Each promoted student gets a **new** `student_enrollments` row in the new session; the old row is never updated (history preserved, `DATABASE_DESIGN.md` §9) `[AUDIT]`.
5. Roll numbers are given afterwards, one by one or in name order for a section, with uniqueness `(section_id, roll_no)`.
**Edge cases:** student retained → a new enrolment in the same class of the next year, `entry_type = retained`; transferred out → `status = transferred` + TC workflow (W9); session closed → all writes to its classes, sections and teachers are refused `[409]`.
**States:** session `draft → current → closed`.

---

## W3 — Admission enquiry → application → enrolment

**Actors:** Front office/Admissions, Admin/Principal (approve), Parent (submit), System.
**Trigger:** Walk-in, call, or website/parent-portal form.

1. `admission_enquiries` created (source, child name, class sought, contact) with the year, class and an optional follow-up date. `[BR]` An enquiry that leads nowhere is closed with its history, not deleted (ADR-017).
2. Enquiry → `admission_applications` (state `draft`); documents uploaded (allowlist, I-5).
3. Submit → `submitted` → staff verification (documents, DOB proof) → `verified` → assessment/interview (if configured) → `assessed`.
4. Decision: `approved` / `rejected` (reason mandatory for rejection) `[AUDIT]`.
5. Approved → a section is chosen → `enrolled`. The fee step (`fee_pending`: invoice, payment, W7) joins here in Phase 3.
6. Enrolment creates `students` + `student_enrollments` for the current session, allocates admission number from `number_sequences` (race-safe, `SELECT … FOR UPDATE`) `[AUDIT]`.
7. **Without an application:** the office adds a student directly, or imports an Excel file: download the template → upload → every row is checked and faults are listed by row → confirm → the rows without faults are admitted together in the background, or none of them; faulty rows are left out and stay listed `[AUDIT]`.
**Edge cases:** duplicate detection by name and date of birth or parent phone (warning, not auto-merge); all mandatory papers must be checked before `verified`; the class cannot change after that; cancelled after payment → refund path (W7.6).
**States:** `draft → submitted → verified → (assessed) → approved|rejected → enrolled`; `withdrawn` at any point before enrolment.

---

## W4 — Student attendance (daily)

**Actors:** Class teacher (mark), Admin (approve correction), System.
**Trigger:** each school day. Period-wise marking comes with the timetable (Phase 5).

1. Class teacher or office opens section × date → marks present/absent/late/half-day/on leave, one by one or the rest at once `[BR]` attendance for a **future** date is rejected.
2. Save → `student_attendances` rows upserted for (enrolment, date) `[AUDIT]`; a changed mark records the old and new value.
3. Cut-off (default 23:59 Asia/Kolkata of the next day, 0 to 14 days by setting) → day locked; later changes are requests in `attendance_corrections` with a reason. Someone other than the person who asked approves or rejects; the request keeps the old and the new mark `[AUDIT]`.
4. Absences trigger guardian notification (W10) subject to the school's notification settings — Phase 6.
**Edge cases:** holiday/non-working day → no rows, server and UI refuse; closed year → no corrections; correction rejected → original stands; offline capture (Phase 7) syncs with client-generated timestamps validated against server time window.
**States:** day `open → locked` (per section/date).

---

## W5 — Leave management (employees)

**Actors:** Employee (apply), Approver (line manager), HR (admin, override), System.
**Trigger:** Employee request.

1. Employee selects leave type + dates → system shows **live balance** from `leave_ledger` and overlapping-request warnings `[BR]` balance can't go negative on approval.
2. Submit → `pending`; auto-routed to approver per department/role config (with HR as fallback).
3. Approver: `approve` / `reject` (reason mandatory) / send back → `leave_approvals` rows appended `[AUDIT]`.
4. On approval: `leave_ledger` debited (effective-dated policy used for accrual rules), employee calendar marked, notification sent.
5. Cancellation: employee can cancel while `pending`; approved leave is cancelled only by HR (which credits the ledger back) `[AUDIT]`.
6. HR manual adjustment (encashment, LWP conversion) writes a ledger entry with source = manual, never an edit of history.
**Edge cases:** overlapping requests → blocked; half-day units; holidays/weekly offs excluded per policy; approver absent → delegate (time-boxed) or HR fallback; balance exhaustion → "loss of pay" suggestion, not silent approval.
**States:** `draft → pending → approved|rejected|cancelled`.

---

## W6 — Monthly payroll run

**Actors:** HR/Payroll admin, Finance/Accountant (approve), System (compute), Approver.
**Trigger:** Month close. **Precondition:** salary structures effective for the period, attendance/LWP synced, no open corrections.

1. **Setup:** effective-dated `payroll_rules` and `employee_salary_structures` are read *as of the period* (ADR-007) — later edits never rewrite a closed run.
2. `payroll_runs` created (`draft`) for (school, year, month) — unique `(school_id, period_year, period_month)` prevents double runs.
3. **Preview (`previewed`):** compute per employee — components from structure, proration from join/exit dates and LWP, statutory deductions using the *rule snapshot* (EPF/ESI/PT/bonus/gratuity are **configurable, effective-dated**, never hardcoded — ADR-007, `MARKET_RESEARCH.md` §4). Each `payroll_items.computation` stores the ingredient snapshot (base, rate, days, formula version).
4. Review screen: totals, exceptions (missing bank details, negative net, over-ceiling), per-employee drill-down. `[BR]` editing an item after preview returns the run to `draft` and recomputes.
5. **Approve** (segregation of duties: preparer ≠ approver) → `approved` `[AUDIT]` — run becomes **immutable**.
6. **Pay:** mark paid / upload bank transfer file / record gateway payout → `paid`; `payslips` generated (numbered from `number_sequences`), `payroll_payments` linked.
7. **Lock** (after statutory filing window) → `locked`; even admin cannot edit — corrections go through a **reversal/adjustment run** in the next period.
**Edge cases:** mid-period salary revision → effective-dated, applies from its date only; re-run blocked after `approved`; partial payment → per-employee payment status, run stays `paid` with an exceptions list; statutory rate change mid-year → new rule row with `effective_from`, historical runs unchanged (this is why nothing is hardcoded).
**States:** `draft → previewed → approved → paid → locked`.

---

## W7 — Fees: structure → invoice → payment → receipt

**Actors:** Admin/Accountant (configure, invoice), Parent/student (pay), Gateway (Razorpay), System, Accountant (refund).
**Trigger:** Schedule (monthly/annual/term) or ad-hoc charge.

1. **Structure:** `fee_structures` + `fee_structure_items` (type, amount, frequency, due date, late-fee rule) `[BR]` effective-dated; changes affect future invoices only.
2. **Assign:** students get `student_fee_assignments` (with `fee_concessions` applied — concession rows are explicit, audited, never a silent discount).
3. **Invoice:** generate `fee_invoices` (`draft → issued`) with numbered sequence; items immutable once `issued`; invoice edits = void + reissue (state `void` retained).
4. **Payment attempt:** create Razorpay order (amount in INR, decimal-safe) → parent completes checkout → **client callback is not trusted** (ADR-007).
5. **Confirmation:** gateway webhook (signed, timestamped, replay-guarded) → upsert by unique `gateway_payment_id` (idempotent — duplicate delivery is a no-op) → `payments` `pending → success`; allocations applied across invoices (`payment_allocations`) → invoice states `partially_paid / paid`; `fee_receipts` issued (numbered, immutable).
   `[AUDIT]` on every state change; webhook failure → retry queue + alert; reconciliation job matches gateway statements vs `payments` and reports mismatches.
6. **Offline/cash/cheque:** accountant records a manual payment → status `pending` until marked verified by a second approver (configurable) `[BR]` manual success never auto-trusted for large amounts.
7. **Refund/void:** `refunds` rows only (no deletion, no negative-edit of `payments`); receipt cancellation sets `cancelled_at` + reason, row kept `[AUDIT]`.
8. **Delinquency:** overdue detection → dunning notifications (W10), concession/waiver workflow (approver + audit), no auto-void of unpaid invoices.
**States:** invoice `draft → issued → partially_paid → paid / overdue / void`; payment `pending → success|failed → refunded`.

---

## W8 — Examination & results

**Actors:** Exam admin, Subject teacher (marks), Principal (approve), System, Parent/student (view).
**Trigger:** Exam scheduled.

1. Create `examinations` (`draft`) with schedule, subjects, max marks, pass rules, grading scale reference.
2. `exam_schedules` published → `scheduled`; timetable-aware clash check (Phase 5).
3. Teachers enter `marks` per subject/enrollment — draft until submission; entry validated against max marks; late entry after cut-off requires `result_corrections`-style reason `[AUDIT]`.
4. Submit → `results_submitted` → moderation/duplicate check (toppers' recheck, outlier detection) → principal `approve` → `approved`.
5. Publish → `published`; `report_cards` generated per enrollment (immutable once published).
6. **Post-publish correction** only via `result_corrections` (reason, approver, before/after) `[AUDIT]` — original marks never overwritten.
**Edge cases:** absent/deferred marks codes; re-exam creates a linked exam, not an edit; result publication gated on fee dues only if the school enables that rule (default off — no punitive defaults).
**States:** exam `draft → scheduled → conducted → results_submitted → approved → published`; report_card `draft → approved → published`.

---

## W9 — Transfer certificate (TC) & withdrawal

**Actors:** Admin, Accountant (dues check), System.
**Trigger:** Parent request / withdrawal decision.

1. Request captured → system computes **pending dues** (invoices unpaid + advances + library/transport dues).
2. `[BR]` TC cannot be issued while dues remain unless an authorized approver records an explicit write-off (audited).
3. Generate TC document (numbered, `document_templates`) → student `status = transferred|withdrawn`, enrollment closed, parent portal read-only.
4. Fee refunds (advance payments) follow W7.7; records retained (never deleted) per `PRIVACY_REQUIREMENTS.md` §5.
**Built in Phase 2:** a student can be recorded as transferred, withdrawn or inactive with a date and reason, and can return; this fills the withdrawal register. The dues check (Phase 3) and the certificate (Phase 6) are not built.
**States:** student `active → transferred|withdrawn` (terminal except admin reopen with audit).

---

## W10 — Communication & notifications

**Actors:** Any permitted staff (compose), System (send), Guardian/student (receive), Admin (configure).
**Trigger:** Announcement, alert, receipt, attendance absence, leave decision, payment reminder.

1. Compose with audience selector **derived from server-side scopes** (class, section, role) — the audience is resolved by the backend, never trusted from the client `[BR]`.
2. Channel selection per template: in-app always; email/SMS/WhatsApp if configured. `[BR]` templates exist in en + hi (NFR-7); missing translation falls back to English and is flagged as S3 (`TESTING_STRATEGY.md` §8).
3. Send → `notifications` + `notification_recipients` (per-recipient delivery status); retries with backoff; bounces recorded.
4. Cost control: per-tenant monthly message counters and cap alert (SMS is a visible cost — `MARKET_RESEARCH.md` §2.3).
5. **Parent/student replies** (Phase 6) are moderated per school policy; direct unmonitored staff↔student channels are off by default (`PRIVACY_REQUIREMENTS.md` §8).
**Edge cases:** recipient already withdrawn consent → skipped and counted; template variable missing → send blocked with a clear error, not a half-rendered message.

---

## W11 — Platform: subscription, limits, suspension

**Actors:** Platform super admin, System (scheduler), School owner.
**Trigger:** Trial expiry, payment failure, non-payment, admin action.

1. Subscription states `trial → active → past_due → expired → suspended`.
2. Payment success (webhook, idempotent) → extend period `[AUDIT]`.
3. `past_due` → grace period (configurable) → reminders → **graceful degrade**: school keeps read-only access to its data + export; writes blocked after expiry (`DECISIONS`/PRD: "grace read-only").
4. Limit enforcement (students/staff/branches per plan) — server-side feature flags + counters; exceeding a hard limit blocks the specific action with an upgrade path, never partial data corruption.
5. Suspension for abuse/security → immediate, with tenant notification and export window before `offboarding`.
6. **Offboarding:** export bundle offered (CSV/JSON), then `archived`; retention/erasure per `PRIVACY_REQUIREMENTS.md` §5.
**Built in Phase 1:** states and dates, hourly transitions, read-only after expiry, plan modules, the branch limit, suspend and resume with a reason. Online payment (step 2) comes in Phase 3; reminders in Phase 6; offboarding exports in Phase 8.
**States:** `trial → active → past_due → expired → suspended`; school `onboarding → active → suspended → offboarding → archived`.

---

## W12 — Audit, support & incident workflows

**W12.1 Audit:** every privileged/financial action writes `audit_logs` (actor, school, IP, entity, before/after diff) — append-only, no API to edit/delete, retention 24 months.
**W12.2 Support ticket:** in-app or email → triage (S1–S4 per `TESTING_STRATEGY.md` §8) → resolve → CSAT. Platform support access to tenant data requires the R-SUP elevation with justification `[AUDIT]` (`USER_ROLES_PERMISSIONS.md` §6.6).
**W12.3 Incident:** per `SECURITY_POLICY.md` §10 — detect → contain → assess → notify (schools; then Data Principals/Board path in `PRIVACY_REQUIREMENTS.md` §9) → recover → post-mortem ≤ 7 days.
**W12.4 Export jobs:** request → permission check → scoped query → file to private storage → short-lived signed URL → expiry; every export stamped with tenant, actor, row count `[AUDIT]`.

---

## Workflow ↔ FR / test traceability

| Workflow | PRD FRs (representative) | Primary tests |
|---|---|---|
| W1 | FR-TEN-*, FR-AUTH-* | Tenant seed idempotency, invite expiry |
| W2 | FR-ACA-* | History preserved on promotion |
| W3 | FR-ADM-* | Admission number race, duplicate warning |
| W4 | FR-ATT-* | Cut-off lock, correction audit |
| W5 | FR-LV-* | Balance never negative |
| W6 | FR-PAY-* | Immutability after approve, rule snapshot recompute |
| W7 | FR-FEE-* | Webhook idempotency, no silent financial delete |
| W8 | FR-EXM-* (Phase 5) | Published results immutable |
| W9 | FR-DOC-*/FR-STU-* | Dues gate, no record deletion |
| W10 | FR-COM-* (Phase 6) | Audience derived server-side |
| W11 | FR-TEN-* | Grace read-only, limit enforcement |
| W12 | FR-AUD-*, NFR-11 | Append-only audit arch test |
