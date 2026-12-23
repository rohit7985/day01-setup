# Data Dictionary — School ERP & HRMS

**Version:** 0.2 · Updated: 2026-12-23 (§1–5 and the student tables of §7 match the migrations; the rest is design) · DBMS: MySQL 8.4 (InnoDB, `utf8mb4`, `utf8mb4_0900_ai_ci`)
Related: `DATABASE_DESIGN.md` (conventions, state machines, unique keys), `ER_DIAGRAM.md` (Mermaid ERs — keep in sync), `SRS.md` §3.4, `PRIVACY_REQUIREMENTS.md` §2 (data classes).

> **Status:** design-level dictionary produced in Phase 0 from the domain model. **Authoritative for
> column names, types and constraints once migrations exist** — every Phase 1 migration must be
> matched by an update here and in `ER_DIAGRAM.md` in the same PR. Types below are intended types;
> exact `DEFAULT`, `NULL` and collation decisions are made in the migration and recorded here.

---

## 0. Conventions (from `DATABASE_DESIGN.md` §1)

- **Tenant column:** `school_id BIGINT UNSIGNED NOT NULL REFERENCES schools(id)` on every tenant table (bold in tables below). Platform tables omit it.
- **IDs:** `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`; external references use explicit `*_number` / `code` columns.
- **Money:** `DECIMAL(12,2)` (INR). **Rates/percentages:** `DECIMAL(8,2)`. **Hours:** `DECIMAL(5,2)`. Never `FLOAT`.
- **Booleans:** `TINYINT(1)`. **Counts:** `INT`. **Dates:** `DATE`. **Instants:** `DATETIME` stored UTC.
- **Status/enum-like:** `VARCHAR(32)` + application validation (or lookup table) — never MySQL `ENUM` for school-configurable values.
- **Every table:** `created_at`, `updated_at`; business-critical tables also `created_by`, `updated_by`.
- **Soft delete:** `deleted_at TIMESTAMP NULL` **only** on discardable masters (draft enquiries, notification templates) — never on financial/historical rows.
- **Money/historical immutability:** rows marked **immutable** have no UPDATE path in application code (architecture test).
- **Effective dating:** `effective_from DATE NOT NULL`, `effective_to DATE NULL` (NULL = open) on rule tables.
- **Type legend:** `PK` primary key · `FK` foreign key · `U` unique · `IX` index · `NN` not null.

**Naming:** tables plural snake_case; join tables named `a_b`; boolean prefixes `is_`/`can_`; state columns named `status` unless a workflow-specific name is clearer (`state`).

---

## 1. Tenancy & platform

### `schools` *(platform root; no `school_id`)*
Tenant master. Data class D10.
| Column | Type | Notes |
|---|---|---|
| id | PK | |
| code | VARCHAR(16) NN U | human-readable tenant code |
| slug | VARCHAR(64) NN U | subdomain/tenant identifier (FR-TEN-1) |
| name, name_hi | VARCHAR(255) | name_hi for Hindi documents |
| logo_path, primary_color, secondary_color | VARCHAR/JSON | branding (FR-TEN-2) |
| board | VARCHAR(32) | `cbse` / `up_board` / `icse` / `state_other` — drives grading/report formats |
| udise_code | VARCHAR(11) NULL U | UDISE+ code (`REGULATORY_RAW.md` §B) |
| affiliation_no, registration_no | VARCHAR(64) NULL | CBSE/registration details (FR-SCH-1) |
| address_line1/2, city, state, district, pin_code | VARCHAR | |
| contact_email, contact_phone, website | VARCHAR | |
| lat, lng | DECIMAL(10,7) NULL | DCF 1.9 requires decimal degrees |
| status | VARCHAR(32) NN | `onboarding, active, suspended, offboarding, archived` (§8 state machine) |
| established_on | DATE NULL | |
| principal_name, principal_phone | VARCHAR(255), VARCHAR(20) NULL | |
| suspension_reason | VARCHAR(500) NULL | shown to the platform team |
IX: `uk(code)`, `uk(slug)`, `ix(status)`

### `school_branches`
Multi-branch (Enterprise, FR-TEN-3). **`school_id`** FK NN.
`name`, `code`, address fields, `udise_code` NULL, `is_primary TINYINT(1)`, `status`. U: `(school_id, code)`.

### `school_settings`
Tenant key/value configuration (FR-TEN-4).
**`school_id`** · `key VARCHAR(128)`, `value JSON`, `updated_by NULL`. Allowed keys and their rules live in `SettingsCatalogue`. U: `(school_id, key)`.
Not a primary query filter (hot filters get real columns — `DATABASE_DESIGN` §6).

### `subscription_plans` *(platform)*
`code` U, `name`, `tier ENUM-ish` (`starter|professional|enterprise`), modules in `plan_modules`, `limits JSON` (students/staff/branches), `price_monthly`, `price_annual DECIMAL(12,2) NULL` (NULL = not set yet), `trial_days`, `grace_days`, `is_active`, `sort_order`. Prices configurable in admin console (PRD §5).

### `plan_modules` *(platform)*
`plan_id FK`, `module_code VARCHAR(64)`, `is_enabled TINYINT(1)`. U: `(plan_id, module_code)`. Source for the feature-gate middleware (ADR-014).

### `subscriptions`
**`school_id`** FK NN **U** (one row per school; history in `subscription_events`) · `price DECIMAL(12,2) NULL` agreed for this school · `plan_id FK` · `status` (`trial, active, past_due, expired, suspended`) · `started_at`, `trial_ends_at`, `current_period_start`, `current_period_end`, `grace_ends_at` · `billing_cycle` (`monthly|annual`) · `cancelled_at NULL`. IX: `(school_id, status)`, `(status, current_period_end)`.

### `subscription_events` *(append-only)*
**`school_id`** · `subscription_id FK` · `event VARCHAR(32)` (`created, renewed, upgraded, downgraded, past_due, expired, suspended, resumed`) · `payload JSON` · `actor_type` (`system|platform_admin|owner`) · `actor_id NULL`. **Immutable.**

### `audit_logs` *(platform row, tenant-scoped content; append-only — NFR-11)*
| Column | Type | Notes |
|---|---|---|
| id | PK | |
| school_id | BIGINT UNSIGNED NULL | NULL = platform action |
| actor_user_id | BIGINT UNSIGNED NULL | NULL = system |
| actor_type | VARCHAR(24) | `user, system, platform, support` (`job, webhook` later) |
| action | VARCHAR(64) | e.g. `payroll_run.approve` |
| entity_type, entity_id | VARCHAR(64), BIGINT | |
| before_json, after_json | JSON NULL | redacted diff (no secrets/PII beyond need) |
| ip_address, user_agent | VARCHAR | |
| correlation_id | CHAR(36) | links to request logs |
| created_at | DATETIME | **no updated_at — append-only** |
IX: `(school_id, created_at)`, `(school_id, entity_type, entity_id)`, `(actor_user_id, created_at)`.
**No UPDATE/DELETE API exists** (arch test SEC-10).

### `support_tickets` *(platform + tenant views)*
**`school_id`** · `raised_by_user_id` · `subject`, `body` · `severity` (`S1…S4` per `TESTING_STRATEGY.md` §8) · `status` (`open, pending, resolved, closed`) · `resolution_note NULL` · `resolved_at`.

### `support_access_grants` *(R-SUP)*
**`school_id`** · `granted_to_user_id FK` · `granted_by` · `permissions JSON` (read-only list) · `justification VARCHAR(500)` · `expires_at` (≤ 24 h) · `revoked_at NULL`. IX: `(granted_to_user_id, school_id, expires_at)`.

### `export_jobs` *(not created — exports run inside the request, ADR-017)*
**`school_id`** · `requested_by_user_id` · `type VARCHAR(64)` (`students_xlsx, udise_dcf, payroll_pdf, …`) · `filters JSON` · `status` (`queued, running, done, failed`) · `file_path`, `file_expires_at`, `row_count`, `error`. IX: `(school_id, status, created_at)`. Stamped with tenant + actor (PRV-8).

### `system_health_checks` *(not created — health is checked live; history if needed in Phase 8)*
`check VARCHAR(64)` (`db, redis, storage, queue, scheduler`), `status`, `latency_ms`, `detail JSON`, `checked_at`. IX: `(check, checked_at)`.

### `number_sequences`
Race-safe numbering (admission and application numbers now; invoice, receipt, TC, payslip later): **`school_id`** · `scope VARCHAR(32)` · `period_key VARCHAR(16)` (e.g. `2026`) · `last_value INT`. **U: `(school_id, scope, period_key)`.** Updated with `SELECT … FOR UPDATE` only.

---

## 2. Identity, RBAC & auth

### `users`
Platform identity (a user may belong to several schools). Data class D9.
| Column | Type | Notes |
|---|---|---|
| id | PK | |
| name | VARCHAR(125) | |
| email | VARCHAR(255) U | unique across the platform |
| phone | VARCHAR(15) NULL | |
| password | VARCHAR(255) | Argon2id hash (SEC-A-1) |
| email_verified_at | DATETIME NULL | |
| mfa_secret, mfa_enabled | TEXT/TINYINT | encrypted at rest; required for platform admin (FR-AUTH-2) |
| mfa_recovery_codes | TEXT NULL | list of SHA-256 hashes, each usable once |
| mfa_last_step | BIGINT NULL | stops a code being used twice |
| last_login_at, last_login_ip | DATETIME/VARCHAR | |
| status | VARCHAR(16) | `active, disabled` (invited people are in `user_invitations` until they join) |
| locale | CHAR(5) | `en` / `hi` (ADR-010) |
U: `(email)`. One person, one account, several schools (decided 2026-12-23, `DECISIONS.md`).

### `user_invitations`
**`school_id`** · `name`, `email`, `phone NULL` · `role_ids JSON` · `token_hash CHAR(64) NULL U` (SHA-256) · `expires_at` · `last_sent_at`, `accepted_at`, `revoked_at NULL` · `invited_by NULL`. IX: `(school_id, email)`.

### `school_memberships`
**`school_id`** · `user_id FK` · `status` (`active, invited, suspended`) · `primary_branch_id NULL` · `invited_by NULL` · `joined_at`. **U: `(school_id, user_id)`.** *This row is the only legitimate source of tenant context* (ADR-002).

### `roles` *(spatie, tenant-scoped)*
`school_id BIGINT UNSIGNED NULL` — **NULL = platform role**, otherwise tenant role (ADR-006). `name` (fixed slug), `display_name`, `description`, `is_system`, `guard_name`. **U: `(school_id, name, guard_name)`**.
`permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` = spatie tables (extended with `school_id` on `model_has_roles`/`role_has_permissions` where needed for tenant filtering).

### `password_resets` / `personal_access_tokens`
Standard Laravel: `email|token_hash`, `created_at`; tokens: `tokenable_type/id`, `name`, `token` (hashed), `abilities`, `last_used_at`, `expires_at`, `active_school_id NULL` (the school this session is in), `ip_address`. Tokens revoked on password/role change (SEC-A-4).

### `login_attempts`
Not created: counters live in the cache; failures and successes are in `audit_logs`.

---

## 3. Academics

Matches migration `2026_12_24_000001` (ADR-016). All tables carry `created_at`, `updated_at`.

### `academic_sessions`
**`school_id`** · `name VARCHAR(32)` (e.g. `2026-27`) · `start_date`, `end_date DATE` · `status` (`draft, current, closed`) · `current_for_school` (generated: `school_id` while current, else NULL) · `created_by`. **U: `(school_id, name)`, `(current_for_school)`** — the database allows one current year per school. Years may not overlap (Action + test).

### `classes`
**`school_id`** · `academic_session_id FK` · `name VARCHAR(32)` (`Class 1`…`Class 12`, may be renamed) · `numeric_level TINYINT` (1–12, ordering and promotion). **U: `(school_id, academic_session_id, name)`**.

### `sections`
**`school_id`** · `class_id FK` · `stream_id FK NULL` · `name VARCHAR(16)` (`A`, `B`) · `capacity SMALLINT NULL` · `room VARCHAR(32) NULL`. **U: `(class_id, name)`**. The class teacher is the open `teacher_assignments` row without a subject.

### `streams`
**`school_id`** · `name VARCHAR(64)` (`Science`, `Commerce`, `Humanities`, school-defined — **configurable, not hardcoded**, FR-ACA-1). **U: `(school_id, name)`**. Shared by all years.

### `subjects`
**`school_id`** · `name VARCHAR(64)` · `name_hi VARCHAR(64) NULL` · `code VARCHAR(16) NULL` · `group_name VARCHAR(64) NULL` (e.g. Languages). **U: `(school_id, name)`, `(school_id, code)`**. Shared by all years.

### `class_subjects`
**`school_id`** · `class_id FK` · `subject_id FK` · `stream_id FK NULL` (NULL = every stream) · `stream_key` (generated: `stream_id` or 0) · `is_compulsory TINYINT(1)`. **U: `(class_id, subject_id, stream_key)`**. Marks columns arrive with examinations (Phase 5).

### `teacher_assignments`
**`school_id`** · `section_id FK` · `subject_id FK NULL` (NULL = class teacher) · `user_id FK` · `from_date`, `to_date NULL` · `active_key` (generated while `to_date` is NULL) · `assigned_by`. **U: `(active_key)`** — one class teacher per section, one open row per teacher and subject. Ended rows are kept. Drives R-CT scoping.

### `holidays`
**`school_id`** · `name`, `name_hi NULL` · `starts_on`, `ends_on DATE` (same day for one day) · `type` (`national, religious, school, optional, working_day`). `optional` leaves the school open; `working_day` opens a weekly day off. **U: `(school_id, starts_on, name)`**. Used by attendance % and leave day counts (FR-ATT-2).

### `school_periods`
**`school_id`** · `name` (`Period 1`) · `start_time`, `end_time TIME` · `ordinal TINYINT` · `break_type NULL`. **U: `(school_id, ordinal)`** (Phase 5 timetable).

---

## 4. Students & guardians

Matches migration `2026_12_24_000002` (ADR-017). There are no Aadhaar, category, disability or income columns;
UDISE+ fields come with the export in Phase 4. All tables carry `created_at`, `updated_at`.

### `students`
**`school_id`** NN · core profile (data class D1).
| Column | Type | Notes |
|---|---|---|
| id, **school_id** | PK, FK | |
| admission_number | VARCHAR(32) NN | **U: `(school_id, admission_number)`**; allocated from `number_sequences` or typed |
| first_name, middle_name, last_name | VARCHAR(100) | only `first_name` is required |
| dob | DATE NN | |
| gender | VARCHAR(16) NN | `male, female, transgender, other` |
| blood_group | VARCHAR(8) NULL | |
| photo_path | VARCHAR(255) NULL | private storage; needs the `photo` consent; never used for recognition (PRV-1) |
| mobile, email | VARCHAR(20), VARCHAR(255) NULL | the student's own; parents are in `guardians` |
| address_line1, address_line2, city, state, pin_code | VARCHAR NULL | |
| previous_school_name | VARCHAR(255) NULL | |
| status | VARCHAR(16) NN | `active, inactive, transferred, withdrawn, graduated` |
| admitted_on | DATE NN | |
| left_on, leaving_reason | DATE, VARCHAR(255) NULL | withdrawal register |
| created_by | BIGINT NULL | |
IX: `(school_id, status)`, `(school_id, first_name, last_name)`, `(school_id, dob)`. Never deleted by the app.

### `guardians`
**`school_id`** · `name` · `mobile VARCHAR(20)` NN · `email NULL`. IX: `(school_id, mobile)`. The same name and phone is the same guardian, which is how siblings are found (FR-STU-4).

### `student_guardians`
**`school_id`** · `student_id FK` · `guardian_id FK` · `relation` (`father, mother, guardian, other`) · `is_primary`, `is_emergency_contact TINYINT(1)` · `primary_for` (generated: `student_id` while primary). **U: `(student_id, guardian_id)`, `(primary_for)`** — one main guardian per student. Sign-in for parents is added in Phase 6.

### `student_enrollments`
**`school_id`** · `student_id FK` · `academic_session_id FK` · `class_id FK` · `section_id FK` · `roll_no SMALLINT NULL` · `entry_type` (`new, promoted, retained`) · `starts_on DATE` · `ends_on DATE NULL` (left during the year) · `promoted_from_id FK NULL` · `created_by`.
**U: `(student_id, academic_session_id)`, `(section_id, roll_no)`.** IX: `(school_id, academic_session_id, class_id)`. Promotion adds a row; the earlier year's row is not changed.

### `consent_records`
**`school_id`** · `student_id FK` · `guardian_id FK` (who agreed) · `purpose` (keys in `ConsentRecord`) · `notice_version` · `granted_at` · `withdrawn_at NULL` · `recorded_by`, `withdrawal_recorded_by` · `active_key` (generated while open). **U: `(active_key)`** — one open consent per student and purpose. Withdrawn rows are kept (PRV register).

### `student_documents`
**`school_id`** · `student_id FK NULL` · `application_id FK NULL` (papers move to the student on enrolment) · `requirement_id FK NULL` · `title VARCHAR(100)` · `file_path`, `mime`, `size_bytes` · `uploaded_by` · `verified_by`, `verified_at NULL`. IX: `(school_id, student_id)`. File rules per ADR-009 / SEC-I-5.

### `student_imports`
**`school_id`** · `academic_session_id FK` · `file_path NULL` (cleared with the file) · `status` (`previewed, running, done, failed, expired`) · `total_rows`, `valid_rows`, `created_rows` · `created_by`. IX: `(school_id, status, created_at)`. Holds counts only, never the rows.

---

## 5. Admissions

Matches migration `2026_12_24_000002`.

### `admission_enquiries`
**`school_id`** · `academic_session_id FK` · `class_level TINYINT` · `source` (`walk_in, phone, website, referral, other`) · `child_name`, `dob NULL` · `guardian_name`, `mobile`, `email NULL` · `notes TEXT NULL` · `follow_up_on DATE NULL` · `status` (`open, converted, closed`) · `created_by`.
IX: `(school_id, status, follow_up_on)`, `(school_id, mobile)`.

### `admission_applications`
**`school_id`** · `enquiry_id FK NULL` · `academic_session_id FK` · `application_no` · `class_level TINYINT` · child: `first_name, middle_name, last_name, dob, gender`, address fields, `previous_school_name` · guardian: `guardian_name, guardian_relation, mobile, email` · `status` (`draft, submitted, verified, assessed, approved, rejected, withdrawn, enrolled`) · `decision_reason`, `decided_by`, `decided_at NULL` · `student_id FK NULL` (after enrolment) · `created_by`.
**U: `(school_id, application_no)`.** IX: `(school_id, status, created_at)`. `fee_pending` joins with fees (Phase 3).

### `admission_document_requirements`
**`school_id`** · `name` · `from_level`, `to_level TINYINT` · `is_mandatory TINYINT(1)`. **U: `(school_id, name)`**. Drives the checklist (FR-ADM2-2).

### `admission_events` *(append-only)*
**`school_id`** · `application_id FK` · `from_status NULL`, `to_status` · `remarks` · `actor_user_id` · `created_at`. IX: `(school_id, application_id)`.

---

## 6. Employees & HR

### `departments` / `designations`
**`school_id`** · `name`, `code NULL`, `is_teaching TINYINT(1)`, `head_employee_id NULL`, `sort_order`. U: `(school_id, name)`.

### `employees`
**`school_id`** NN (data class D5).
| Column | Type | Notes |
|---|---|---|
| id, **school_id** | PK, FK | |
| employee_number | VARCHAR(32) | **U: `(school_id, employee_number)`** |
| user_id FK NULL | linked login (self-service) | |
| first_name, last_name, name | VARCHAR | |
| dob, gender | DATE/VARCHAR | DCF 3.x |
| mobile, email | VARCHAR | |
| department_id, designation_id | FK | |
| is_teaching TINYINT(1) | drives UDISE Section 3 split | |
| date_of_joining, date_of_joining_school | DATE | DCF 3.3.12/13 |
| employment_type | VARCHAR(16) | `regular, contract, part_time, temporary` (DCF "Nature of Appointment") |
| date_of_exit NULL, exit_reason NULL | | |
| highest_qualification | VARCHAR(64) NULL | DCF 3.3.x |
| social_category | VARCHAR(16) NULL | DCF |
| is_cwsn, cwsn_impairment | | DCF disability |
| aadhaar_number | VARCHAR(12) NULL | **non-mandatory per UDISE DCF**; same controls as students |
| bank_account_number, bank_ifsc | VARCHAR NULL | encrypted; masked everywhere except payroll/accountant role |
| pf_number, uan_number, esic_number | VARCHAR NULL | statutory ids — excluded from logs/exports by default |
| photo_path, status (`active, on_leave, exited`), deleted_at | | |
IX: `(school_id, status)`, `(school_id, department_id)`; U: `(school_id, employee_number)`.

### `employment_history` *(append-only)*
**`school_id`** · `employee_id FK` · `effective_from DATE` · `effective_to DATE NULL` · `department_id`, `designation_id`, `employment_type`, `reporting_to_id NULL` · `change_reason` · `created_by`. **Never updated in place** (W6/FR history rule).

### `employee_documents`
**`school_id`** · `employee_id FK` · `type` (`offer, appointment, qualification, id_proof, other`) · `title`, `file_path`, `mime`, `expires_on DATE NULL` (expiry reminders).

### `job_postings`, `candidates`, `interviews` *(Phase 4)*
`job_postings`: **`school_id`**, `title`, `description`, `department_id`, `status` (`draft, open, on_hold, closed`), `opened_on`, `closed_on`.
`candidates`: **`school_id`**, `name`, `mobile`, `email`, `resume_path`, `source`, `status` (`applied, screened, interview, offered, hired, rejected`), `job_posting_id`, `created_at` — **retention 12 months** (PRV/D7).
`interviews`: **`school_id`**, `candidate_id`, `interviewer_employee_id`, `scheduled_at`, `outcome`, `feedback`.

### `performance_reviews` *(Phase 4)*
**`school_id`** · `employee_id` · `period_from`, `period_to` · `rating DECIMAL(4,2) NULL` · `goals JSON`, `self_review`, `manager_review` · `status` (`draft, submitted, approved`).

### `trainings`, `training_participants`
**`school_id`** · training: `title`, `from_date`, `to_date`, `provider`, `cost DECIMAL(12,2)`, `status`; participants: `training_id`, `employee_id`, `status`, `feedback_score`.

### `exit_records`
**`school_id`** · `employee_id` · `resignation_date`, `last_working_day`, `reason`, `full_and_final DECIMAL(12,2) NULL`, `clearance_status JSON`, `gratuity_payable DECIMAL(12,2) NULL`, `generated_payslip_id NULL`. **No physical delete of the employee** (D5 retention).

---

## 7. Attendance

### `shifts`
**`school_id`** · `name`, `start_time`, `end_time`, `grace_minutes`, `work_hours DECIMAL(5,2)`, `is_flexible TINYINT(1)`.

### `student_attendances`
Matches migration `2026_12_24_000003`.
**`school_id`** · `enrollment_id FK` · `section_id FK` (the section on that day) · `date DATE` · `status` (`present, absent, late, half_day, on_leave`) · `marked_by`.
**U: `(enrollment_id, date)`** · IX: `(school_id, date, section_id, status)`. An unmarked student has no row. There is no lock column: a day is locked once the school's cut-off has passed, and then only an approved correction changes a row. Period-wise marking comes with the timetable (Phase 5).

### `attendance_corrections`
**`school_id`** · `enrollment_id FK` · `date DATE` · `from_status NULL` (never marked) · `to_status` · `reason` · `status` (`pending, approved, rejected`) · `requested_by` · `decided_by`, `decided_at`, `decision_note NULL` · `pending_key` (generated while pending). **U: `(pending_key)`** — one open request per student and day. IX: `(school_id, status, created_at)`. The person who asked cannot decide. Rows are kept.

### `employee_attendances`
**`school_id`** · `employee_id` · `date` · `shift_id NULL` · `check_in`, `check_out DATETIME NULL` · `worked_hours DECIMAL(5,2)` · `late_minutes`, `early_leave_minutes` · `overtime_hours DECIMAL(5,2)` · `status` (`present, absent, half_day, on_leave, holiday, weekly_off, overtime`) · `is_regularized TINYINT(1)`, `regularization_reason NULL` · `source` (`manual, device, import`).
**U: `(employee_id, date)`** · feeds payroll proration (W6).

---

## 8. Leave

### `leave_types`
**`school_id`** · `code`, `name`, `name_hi` · `unit` (`day, half_day`) · `is_paid TINYINT(1)` · `annual_entitlement DECIMAL(5,2)` · `accrual_freq` (`none, monthly, quarterly`) · `max_consecutive NULL` · `carry_forward_limit NULL` · `encashable TINYINT(1)` · `requires_document TINYINT(1)` · `applies_to` (`teaching, non_teaching, all`) · `effective_from`, `effective_to` · `is_active`. U: `(school_id, code)`.

### `leave_requests`
**`school_id`** · `employee_id` · `leave_type_id` · `from_date`, `to_date`, `days DECIMAL(5,2)` · `half_day_part NULL` · `reason` · `document_path NULL` · `status` (`draft, pending, approved, rejected, cancelled`) · `current_level TINYINT` (multi-level) · `submitted_at`, `decided_at`.
IX: `(school_id, status, from_date)`.

### `leave_approvals` *(append-only)*
**`school_id`** · `leave_request_id` · `level TINYINT` · `approver_user_id` · `decision` (`approved, rejected, delegated, returned`) · `remarks` · `delegated_to NULL`, `delegation_expires_at NULL` · `created_at`.

### `leave_ledger` *(append-only, the balance source of truth)*
**`school_id`** · `employee_id` · `leave_type_id` · `period_key VARCHAR(16)` · `delta DECIMAL(6,2)` (+ credit / − debit) · `reason` (`accrual, application, cancellation, encashment, manual_adjustment`) · `reference_type/id` · `effective_date` · `created_by`. **Balances = SUM(delta)** — no mutable "balance" column (prevents drift; tested).

### `holidays` — see §3.

---

## 9. Payroll

### `salary_components`
**`school_id`** · `code`, `name`, `name_hi` · `type` (`earning, deduction, employer_cost`) · `frequency` (`monthly, per_day, ad_hoc`) · `calculation_type` (`fixed, percent_of_base, formula`) · `formula TEXT NULL` (safe expression over named inputs) · `is_statutory TINYINT(1)` (EPF/ESI/PT/bonus/gratuity components) · `is_taxable` · `is_active` · `effective_from/to`. U: `(school_id, code)`.

### `salary_structures` / `structure_components`
`salary_structures`: **`school_id`** · `code`, `name` · `effective_from/to` · `is_default`.
`structure_components`: `structure_id` · `component_id` · `value DECIMAL(12,2)` (fixed) · `percent DECIMAL(8,2)` · `sort_order`. U: `(structure_id, component_id)`.

### `employee_salary_structures`
**`school_id`** · `employee_id` · `structure_id` · `overrides JSON` (per-component fixed values) · `effective_from` · `effective_to NULL` · `approved_by`, `approved_at`. **U: `(employee_id, effective_from)`** (overlapping ranges prevented in Action + test).

### `payroll_rules` *(effective-dated, tenant-configurable — ADR-007; **no hardcoded statutory rates**)*
**`school_id`** · `code VARCHAR(32)` (`epf_employee_rate, epf_employer_eps_rate, epf_admin_rate, epf_wage_ceiling, esi_employee_rate, esi_employer_rate, esi_wage_ceiling, professional_tax_slab, bonus_min_pct, bonus_max_pct, bonus_salary_ceiling, gratuity_ceiling, gratuity_days_per_year, …`) · `value_decimal DECIMAL(12,4) NULL` · `value_json JSON NULL` (slabs) · `unit` (`percent, inr, days, boolean`) · `effective_from` · `effective_to NULL` · `source_note VARCHAR(255)` (citation, e.g. EPFO rate sheet URL) · `is_default TINYINT(1)` · `updated_by`.
**U: `(school_id, code, effective_from)`.** Seeded from verified research (`REGULATORY_RAW.md` §D) as *defaults a school may override*.

### `payroll_runs`
**`school_id`** · `period_year INT`, `period_month TINYINT` · `status` (`draft, previewed, approved, paid, locked`) · `prepared_by`, `approved_by`, `paid_at`, `locked_at` · `employee_count` · `gross_total`, `deduction_total`, `net_total` (all `DECIMAL(12,2)`, stored totals for reporting) · `rule_snapshot JSON` (rules used at compute time).
**U: `(school_id, period_year, period_month)`** · **immutable from `approved`** (state machine §8).

### `payroll_items`
**`school_id`** · `payroll_run_id` · `employee_id` · `component_id` · `amount DECIMAL(12,2)` (signed by type) · `computation JSON` — **ingredients snapshot: base, rate, days, formula_version, rule codes+values used** · `is_statutory`.
**U: `(payroll_run_id, employee_id, component_id)`.** Recomputable/auditable (W6).

### `payslips`
**`school_id`** · `payroll_run_id` · `employee_id` · `payslip_number` · `period_year, period_month` · `gross, total_deductions, net` · `file_path` (generated PDF) · `issued_at` · `data_hash CHAR(64)` (integrity check of rendered content).
**U: `(school_id, payslip_number)`** · **immutable once issued.**

### `payroll_payments`
**`school_id`** · `payroll_run_id` · `employee_id NULL` (NULL = run-level) · `mode` (`bank_file, cash, upi, cheque`) · `reference` · `amount DECIMAL(12,2)` · `paid_at` · `bank_file_path NULL` · `recorded_by`. **U: `(payroll_run_id, employee_id, reference)`** to make double-pay impossible.

---

## 10. Fees & finance

### `fee_types`
**`school_id`** · `code`, `name`, `name_hi` · `category` (`tuition, transport, lab, exam, admission, other`) · `is_refundable` · `is_active`.

### `fee_structures` / `fee_structure_items`
`fee_structures`: **`school_id`** · `name`, `academic_session_id`, `class_id` (or `applies_to` scope) · `effective_from/to` · `status` (`draft, active, retired`).
`fee_structure_items`: `fee_structure_id` · `fee_type_id` · `amount DECIMAL(12,2)` · `frequency` (`one_time, monthly, quarterly, term, annual`) · `due_day TINYINT` · `late_fee_amount`, `late_fee_daily DECIMAL(12,2)` · `sort_order`. U: `(fee_structure_id, fee_type_id, frequency)`.

### `student_fee_assignments`
**`school_id`** · `student_id` · `enrollment_id` · `fee_structure_id` · `assigned_from` · `assigned_to NULL` · `assigned_by`. U: `(enrollment_id, fee_structure_id)`.

### `fee_concessions`
**`school_id`** · `student_id` · `fee_type_id NULL` · `type` (`percent, fixed`) · `value DECIMAL(12,2)` · `reason` · `approved_by` · `valid_from/to` · `is_active`. **Explicit and audited — never a silent discount.**

### `fee_invoices`
**`school_id`** · `student_id`, `enrollment_id` · `invoice_number` · `issue_date`, `due_date` · `subtotal`, `concession_total`, `late_fee`, `total` (`DECIMAL(12,2)`) · `amount_paid` (cached, rebuilt from allocations) · `status` (`draft, issued, partially_paid, paid, overdue, void`) · `void_reason NULL`, `voided_by NULL` · `session_month NULL`.
**U: `(school_id, invoice_number)`** · IX: `(school_id, status, due_date)` · **`issued` rows immutable (void + reissue)**.

### `fee_invoice_items`
**`school_id`** · `invoice_id` · `fee_type_id` · `description` · `period_label` · `amount DECIMAL(12,2)` · `concession_applied DECIMAL(12,2)`. Cascade-delete allowed **only** while parent is `draft`.

### `payments`
**`school_id`** NN (data class D4 — **money truth**).
| Column | Type | Notes |
|---|---|---|
| id, **school_id** | PK, FK | |
| receipt_no / payment_number | VARCHAR(32) | U `(school_id, payment_number)` |
| mode | VARCHAR(16) | `online, cash, cheque, neft, upi, card` |
| gateway | VARCHAR(16) NULL | `razorpay` |
| gateway_payment_id | VARCHAR(64) NULL | **U `(school_id, gateway_payment_id)` — webhook idempotency anchor (ADR-007)** |
| gateway_order_id, gateway_signature | VARCHAR NULL | signature stored for verification evidence |
| amount, currency (`INR`) | DECIMAL(12,2), CHAR(3) | |
| status | VARCHAR(16) | `pending, success, failed, refunded` |
| paid_at DATETIME NULL, failed_reason NULL | | |
| recorded_by_user_id NULL | | manual entry |
| is_verified, verified_by NULL | | second-approver control for large manual entries (W7.6) |
| raw_webhook JSON NULL | | redacted payload for audit |
| **created_at/updated_at; no delete path** | | refunds are separate rows |
IX: `(school_id, status, paid_at)`.

### `payment_allocations`
**`school_id`** · `payment_id` · `invoice_id` · `amount DECIMAL(12,2)` · `is_reversal TINYINT(1)` · `created_at`. **U: `(payment_id, invoice_id, is_reversal, id)`** (allow reversal pairs); sums drive invoice status.

### `fee_receipts`
**`school_id`** · `payment_id` · `receipt_number` · `issued_at` · `file_path` · `cancelled_at NULL`, `cancelled_by NULL`, `cancel_reason NULL` · `data_hash`. **U: `(school_id, receipt_number)`** · **immutable; cancellation retains the row** (never a delete).

### `refunds`
**`school_id`** · `payment_id` · `amount DECIMAL(12,2)` · `reason` · `status` (`requested, approved, processed, failed`) · `gateway_refund_id NULL` · `approved_by`, `processed_at`. **U: `(payment_id, gateway_refund_id)`** — idempotent webhook handling for refunds too.

### Finance module (Phase 4–7)
`income_categories`, `expense_categories` (**`school_id`**, `code, name, is_active`); `bank_accounts` (**`school_id`**, `name, bank, account_no_enc, ifsc, opening_balance, is_active`); `cashbook_entries` / `bankbook_entries` (**`school_id`**, `account_id, entry_date, direction, amount, category_id, reference_type/id, narration, created_by` — append-only once posted); `vendor_payments` (**`school_id`**, `vendor_name, amount, mode, reference, paid_at, category_id`); `budgets` (**`school_id`**, `category_id, period_year, period_month, amount, variance_threshold`).

---

## 11. Examinations (Phase 5)

`examinations`: **`school_id`** · `name`, `academic_session_id`, `class_id` · `from_date, to_date` · `total_marks` · `pass_marks` · `grading_scale_id` · `status` (`draft, scheduled, conducted, results_submitted, approved, published`).
`exam_subjects`: **`school_id`** · `examination_id`, `subject_id`, `max_marks`, `pass_marks`, `exam_date`, `start_time`, `duration_minutes`, `room` · U `(examination_id, subject_id)`.
`exam_schedules`: **`school_id`** · `examination_id`, `section_id`, `subject_id`, `slot_start`, `slot_end`, `room` (timetable-aware clash check in Phase 5).
`marks`: **`school_id`** · `exam_subject_id`, `enrollment_id`, `marks_obtained DECIMAL(6,2) NULL`, `status_code` (`absent, deferred, withheld`), `entered_by`, `submitted_at`, `is_final TINYINT(1)` · U `(exam_subject_id, enrollment_id)` · **immutable after `is_final`** (corrections via `result_corrections`).
`grading_scales` / `grade_bands`: **`school_id`** · scale: `name, is_default, min_marks_basis`; bands: `scale_id, grade, min_pct, max_pct, remark` — **school-configurable** (no hardcoded grading).
`report_cards`: **`school_id`** · `enrollment_id`, `examination_id`, `data JSON` (rendered snapshot), `file_path`, `status` (`draft, approved, published`), `published_at`, `data_hash` · U `(enrollment_id, examination_id)` · **immutable when published**.
`result_corrections` *(append-only)*: **`school_id`** · `marks_id`, `old_value`, `new_value`, `reason`, `approved_by`, `created_at`.

---

## 12. Timetable & homework (Phase 5)

`timetables`: **`school_id`** · `academic_session_id`, `section_id`, `version`, `status` (`draft, published`) · `effective_from`.
`timetable_slots`: **`school_id`** · `timetable_id`, `day_of_week TINYINT`, `period_id`, `subject_id`, `employee_id`, `room` · U `(timetable_id, day_of_week, period_id)`.
`substitutions`: **`school_id`** · `date`, `period_slot_id`, `original_employee_id`, `substitute_employee_id`, `reason`, `status` (`pending, confirmed`) · `created_by`.
`assignments` (homework): **`school_id`** · `section_id`, `subject_id`, `title`, `description`, `due_date`, `max_marks NULL`, `created_by`, `attachment_path NULL`, `status` (`draft, published, closed`).
`assignment_submissions`: **`school_id`** · `assignment_id`, `enrollment_id`, `submitted_at`, `file_path`, `marks DECIMAL(6,2) NULL`, `feedback`, `is_late TINYINT(1)` · U `(assignment_id, enrollment_id)`.
`study_materials`, `syllabus_topics`: **`school_id`** scoped masters with `section/subject` links.

---

## 13. Communication & documents (Phase 6)

`announcements`: **`school_id`** · `title`, `body`, `audience JSON` (resolved scopes), `channels JSON`, `published_at`, `expires_at`, `created_by`, `status` (`draft, scheduled, published, archived`).
`notification_templates`: **`school_id`** · `code`, `channel`, `subject_template`, `body_template`, `locale` (`en|hi`), `is_active` · U `(school_id, code, channel, locale)`.
`notifications`: **`school_id`** · `template_code`, `channel`, `subject`, `body` (rendered), `payload JSON`, `status` (`queued, sent, failed`), `sent_at`.
`notification_recipients`: **`school_id`** · `notification_id`, `recipient_type` (`user, guardian, employee, student`), `recipient_id`, `address_masked`, `delivery_status`, `delivered_at`, `error` · U `(notification_id, recipient_type, recipient_id)`.
`conversations` / `messages`: **`school_id`** · conversation: `subject, is_group, context_type/id`; message: `conversation_id, sender_type/id, body, attachment_path, created_at` — **messages age out at 24 months** (D8).
`document_templates`: **`school_id`** · `code` (`tc, bonafide, id_card, payslip, receipt, report_card`), `name`, `engine` (`blade_dompdf`), `body`, `locale`, `version`, `is_default`.
`documents`: **`school_id`** · `template_code`, `entity_type`, `entity_id`, `data JSON`, `file_path`, `document_number`, `issued_by`, `issued_at`, `data_hash`, `status` (`generated, issued, cancelled`).

---

## 14. Transport, library, inventory, front office (Phase 7)

**Transport:** `vehicles` (**`school_id`**, `reg_no` U `(school_id, reg_no)`, `model`, `capacity`, `insurance_expiry`, `fitness_expiry`, `status`); `drivers` (**`school_id`**, `name, mobile, license_no, license_expiry`); `routes` (**`school_id`**, `code, name, start_point, end_point, monthly_fee DECIMAL(12,2)`, `status`); `route_stops` (**`school_id`**, `route_id, stop_name, arrival_time, ordinal`); `transport_allocations` (**`school_id`**, `student_id, route_id, stop_id, from_date, to_date, fee_structure_id`); `vehicle_maintenance`/`fuel_expenses` (**`school_id`**, `vehicle_id, date, amount, vendor, odometer, notes`); `transport_attendances` (**`school_id`**, `student_id, date, direction (to/from), boarded TINYINT`).

**Library:** `book_categories`, `authors`, `publishers` (**`school_id`** masters); `books` (**`school_id`**, `isbn, title, author_id, publisher_id, category_id, edition, total_copies`); `book_copies` (**`school_id`**, `book_id, accession_no U (school_id, accession_no), status (available, issued, lost, damaged)`); `library_memberships` (**`school_id`**, `member_type (student, employee), member_id, max_books, fine_per_day`); `issue_records` (**`school_id`**, `copy_id, member_id, issued_at, due_at, returned_at, status`); `library_fines` (**`school_id`**, `issue_record_id, amount, paid TINYINT`).

**Inventory:** `suppliers` (**`school_id`**, `name, gstin, contact, gst_rate`); `inventory_items` (**`school_id`**, `code U, name, unit, reorder_level, unit_cost`); `stock_ledgers` (**`school_id`**, `item_id, date, in_qty, out_qty, balance_qty, reference_type/id, unit_cost` — append-only); `purchase_requests` / `purchase_orders` (**`school_id`**, `status (draft, submitted, approved, received, cancelled)`, `amount`); `asset_allocations` (**`school_id`**, `item_id, assigned_to, assigned_on, returned_on, condition`); `maintenance_records` (**`school_id`**, `asset_id, date, cost, vendor, notes`).

**Front office:** `visitors` (**`school_id`**, `name, mobile, purpose, in_time, out_time, badge_no`); `gate_passes` (**`school_id`**, `pass_no U, person, item, issued_to, issued_at, returned_at, status`); `appointments` (**`school_id`**, `visitor_name, mobile, with_user_id, scheduled_at, status`); `complaints` (**`school_id`**, `raised_by, category, description, status, assigned_to, resolved_at`); `correspondence` (**`school_id`**, `direction (in/out), ref_no, date, subject, file_path, category`).

---

## 15. Cross-cutting column reference

| Column pattern | Meaning | Appears in |
|---|---|---|
| `school_id` | tenant scoping (ADR-002) | all tenant tables |
| `*_number` | human-facing unique id from `number_sequences` | admission, invoice, receipt, TC, payslip, gate pass |
| `status` | workflow state (see `DATABASE_DESIGN.md` §8) | all stateful entities |
| `effective_from/to` | effective-dated rule/history row | rules, salary structures, leave types, employment history |
| `*_at` | UTC instant, displayed Asia/Kolkata | all |
| `file_path` | private object key `schools/{id}/…` (ADR-009) | documents, photos, exports |
| `data_hash` | integrity hash of rendered document content | payslips, receipts, report cards, documents |
| `created_by/updated_by` | actor user id | business-critical tables |
| `deleted_at` | soft delete (discardable masters only) | enquiries, templates, disabled accounts |
| `is_*` booleans | flags (UDISE DCF mapping in §4/§6) | students, employees, fee structures |

---

## 16. Sync obligations (definition of done for schema changes)
A migration PR is incomplete without: (1) this dictionary updated for the table/column, (2) `ER_DIAGRAM.md` diagram updated if a relationship changed, (3) `DATABASE_DESIGN.md` §2/§5 updated if tables/unique keys were added, (4) isolation-suite coverage for the new model, (5) `PRIVACY_REQUIREMENTS.md` §2 updated if a **new personal-data class** is introduced.
