# Database Design — School ERP & HRMS

Version: 0.2 · Updated: 2026-12-23 · DBMS: MySQL 8.4 LTS (InnoDB, utf8mb4)
Related: docs/DECISIONS.md (ADR-002 tenancy, ADR-007 money), docs/ER_DIAGRAM.md, docs/DATA_DICTIONARY.md

---

## 1. Design principles

1. **Normalization to 3NF** where appropriate; deliberate denormalization only for
   performance-critical read paths (e.g., cached balances) with a documented rebuild path.
2. **Tenant column on every tenant-owned table**: `school_id BIGINT UNSIGNED NOT NULL
   REFERENCES schools(id)` — enforced by a `BelongsToSchool` global scope (ADR-002).
   Platform-level tables (subscription plans, audit of platform actions) omit it.
3. **Tenant-scoped uniqueness**: all unique constraints that involve business identifiers include
   `school_id` (e.g., `UNIQUE(school_id, admission_number)`).
4. **Foreign keys everywhere** for owned relations; `ON DELETE` behaviour chosen per relation:
   RESTRICT for financial/historical records, CASCADE only for pure child rows (e.g., invoice
   items of a draft invoice), SET NULL for optional references.
5. **No silent deletes of financial or historical data.** Completed fees, payments, payroll runs,
   marks and published results are immutable or reversed via linked adjustment records.
   Soft delete (`deleted_at`) only for genuinely discardable master data (e.g., draft
   enquiries) — never as a substitute for legally required erasure (see PRIVACY_REQUIREMENTS.md).
6. **Money**: `DECIMAL(12,2)` for INR amounts; `DECIMAL(8,2)` for rates/percentages; never FLOAT.
   Counts/quantities `INT`; hours `DECIMAL(5,2)`.
7. **Dates**: `DATE` for calendar dates; `DATETIME` (UTC) for instants; academic sessions use
   explicit `start_date`/`end_date`. All display in Asia/Kolkata.
8. **Effective dating** for rules that change over time (salary revisions, payroll rules, leave
   policies, fee structures): `effective_from` / `effective_to` (NULL = open).
9. **Audit fields** on every table: `created_at`, `updated_at`; `created_by`/`updated_by` on
   business-critical tables. Append-only `audit_logs` for privileged actions (ADR-011).
10. **Every migration must be reversible** (`down()` implemented and reviewed).

## 2. Entity overview (by domain)

| Domain | Core tables |
|---|---|
| Tenancy | `schools`, `school_branches`, `school_settings`, `subscription_plans`, `plan_modules`, `subscriptions`, `subscription_events` |
| Identity/RBAC | `users`, `school_memberships`, `user_invitations`, spatie `roles` (+`school_id`), `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `password_resets`, `personal_access_tokens` |
| Academics | `academic_sessions`, `classes`, `sections`, `streams`, `subjects`, `class_subjects`, `teacher_assignments`, `number_sequences` |
| Students | `students`, `guardians`, `student_guardians`, `student_enrollments`, `consent_records`, `student_documents`, `student_imports` |
| Admissions | `admission_enquiries`, `admission_applications`, `admission_document_requirements`, `admission_events` |
| Employees/HR | `departments`, `designations`, `employees`, `employment_history`, `employee_documents`, `job_postings`, `candidates`, `interviews`, `performance_reviews`, `trainings`, `training_participants`, `exit_records` |
| Attendance | `shifts`, `student_attendances`, `attendance_corrections`, `employee_attendances` |
| Leave | `leave_types`, `leave_requests`, `leave_approvals`, `leave_ledger`, `holidays` |
| Payroll | `salary_components`, `salary_structures`, `structure_components`, `employee_salary_structures`, `payroll_rules`, `payroll_runs`, `payroll_items`, `payslips`, `payroll_payments` |
| Fees | `fee_types`, `fee_structures`, `fee_structure_items`, `student_fee_assignments`, `fee_invoices`, `fee_invoice_items`, `payments`, `payment_allocations`, `fee_receipts`, `refunds`, `fee_concessions` |
| Exams | `examinations`, `exam_subjects`, `exam_schedules`, `marks`, `grading_scales`, `grade_bands`, `report_cards`, `result_corrections` |
| Timetable | `school_periods`, `timetables`, `timetable_slots`, `substitutions` |
| Homework | `assignments`, `assignment_submissions`, `study_materials`, `syllabus_topics` |
| Communication | `announcements`, `notification_templates`, `notifications`, `notification_recipients`, `conversations`, `messages` |
| Documents | `document_templates`, `documents` |
| Transport | `vehicles`, `drivers`, `routes`, `route_stops`, `transport_allocations`, `vehicle_maintenance`, `fuel_expenses`, `transport_attendances` |
| Library | `book_categories`, `authors`, `publishers`, `books`, `book_copies`, `library_memberships`, `issue_records`, `library_fines` |
| Inventory | `suppliers`, `inventory_items`, `stock_ledgers`, `purchase_requests`, `purchase_orders`, `asset_allocations`, `maintenance_records` |
| Finance | `income_categories`, `expense_categories`, `bank_accounts`, `cashbook_entries`, `bankbook_entries`, `vendor_payments`, `budgets` |
| Front office | `visitors`, `gate_passes`, `appointments`, `complaints`, `correspondence` |
| Platform | `audit_logs`, `support_tickets`, `support_access_grants`, `export_jobs`, `system_health_checks` |

~110 tables total; full column-level detail in docs/DATA_DICTIONARY.md.

## 3. Tenancy model (ADR-002)

```
users ──< school_memberships >── schools ──< school_branches
  │                                  │
  │ (platform admin: no membership) │
  └── roles (school_id NULL = platform role, or school_id = school-scoped role)
```

- **Tenant resolution:** `school_id` used by a request comes from the membership record selected
  in session/token context, validated against `school_memberships.status = active`. A
  `school_id` in the request body/query is accepted only as a *selector* that must match an
  active membership; otherwise 403.
- **Scope enforcement:** `SchoolScope` global scope applied through `BelongsToSchool` trait;
  cross-tenant reads must throw in tests if the trait is forgotten (arch test).
- **Background jobs:** every queued job stores `school_id` and re-establishes tenant context in
  `handle()` before touching data; payload never trusts a model id alone — it re-checks the
  school binding.
- **Cache:** keys prefixed `school:{id}:…`; **files:** `schools/{id}/…` on private disk with
  policy-checked signed URLs; **exports/reports:** row-level scoped queries + tenant metadata on
  the file.
- **Cross-cutting FKs:** `students.school_id` exists even though reachable via enrollment —
  keeps isolation joins cheap and indexes tenant-local.

## 4. Key relationships & cardinalities (selected)

- schools 1—N academic_sessions 1—N classes 1—N sections; sections N—1 class.
- students 1—N student_enrollments N—1 sections (per session); one enrollment per
  (student, session) — enforced by `UNIQUE(student_id, academic_session_id)`.
- students N—N guardians via student_guardians (with `relation`, `is_primary`, `is_emergency_contact`).
- classes N—N subjects via class_subjects (adds `is_compulsory`, `stream_id`);
  teacher_assignments link section and subject → user, without a subject for the class teacher (ADR-016).
- employees 1—N employment_history (append-only), 1—N payroll_items via payroll_runs.
- fee_invoices 1—N fee_invoice_items; payments N—N invoices via payment_allocations;
  fee_receipts 1—1 payment (per receipt issue; cancellations recorded, row retained).
- examinations 1—N exam_subjects 1—N marks (per enrollment, per marks-type);
  report_cards 1 per (enrollment, examination).
- audit_logs append-only, indexed by (school_id, created_at, entity_type, entity_id).

## 5. Tenant-scoped unique constraints (examples)

| Table | Unique key |
|---|---|
| schools | `code`, `slug` |
| students | `(school_id, admission_number)` |
| student_enrollments | `(student_id, academic_session_id)`, `(section_id, roll_no)` |
| student_guardians | `(student_id, guardian_id)`, `(primary_for)` ← one main guardian |
| consent_records | `(active_key)` ← one open consent per purpose |
| admission_applications | `(school_id, application_no)` |
| student_attendances | `(enrollment_id, date)` |
| attendance_corrections | `(pending_key)` ← one open request per student and day |
| employees | `(school_id, employee_number)` |
| fee_invoices | `(school_id, invoice_number)` |
| fee_receipts | `(school_id, receipt_number)` |
| payments | `(school_id, gateway_payment_id)` ← idempotency anchor (ADR-007) |
| payroll_runs | `(school_id, period_year, period_month)` |
| payslips | `(school_id, payslip_number)` |
| academic_sessions | `(school_id, name)`, `(current_for_school)` |
| sections | `(class_id, name)` |
| subjects | `(school_id, name)`, `(school_id, code)` |
| teacher_assignments | `(active_key)` ← one class teacher per section |
| classes | `(school_id, academic_session_id, name)` |
| users | `email` (one account across schools) |
| school_memberships | `(school_id, user_id)` |
| subscriptions | `school_id` (one current subscription; history in `subscription_events`) |
| user_invitations | `token_hash` |
| roles | `(school_id, name)` |

`number_sequences(school_id, scope, period_key, last_value)` provides race-safe numbering
(admission no., invoice no., receipt no., TC no.) via `SELECT … FOR UPDATE`.

## 6. Indexing strategy

- Composite indexes lead with `school_id` for every tenant-filtered access path:
  `idx(school_id, date)`, `idx(school_id, status, created_at)`, etc.
- Covering indexes for hot lists: `student_attendances(school_id, date, section_id, status)`,
  `fee_invoices(school_id, status, due_date)`, `leave_requests(school_id, status, from_date)`.
- FK columns are indexed (MySQL requires it for cascade checks; also used in joins).
- JSON columns (`school_settings.value`, `payroll_items.computation`, form responses) are
  **not** used as primary query filters; hot filters get real columns.
- `students` search uses the `(school_id, first_name, last_name)` index and the admission number;
  avoid fulltext on PII-heavy tables unless needed.
- Query monitoring: slow-query log in staging; Laravel query log in dev; N+1 prevented by eager
  loading + larastan/phpstan rules in CI.

## 7. Money & computation storage (ADR-007)

- All amounts `DECIMAL(12,2)`. Percentage/rates `DECIMAL(8,2)`.
- `payroll_items.computation JSON` stores the deterministic ingredient snapshot (base, rate,
  days, formula version) so any payslip can be re-derived and audited.
- `payments` are immutable after `status = success`; corrections use `refunds` /
  `payment_allocations` reversals. Receipt cancellation sets `cancelled_at` + reason; row kept.
- Gateway webhooks upsert by `gateway_payment_id` unique key → duplicate delivery is a no-op.

## 8. State machines (authoritative)

| Entity | States |
|---|---|
| admission_enquiry | open → converted / closed; closed → open |
| admission_application | draft → submitted → verified → (assessed) → approved / rejected → enrolled; withdrawn before enrolment. `fee_pending` joins in Phase 3 |
| attendance_correction | pending → approved / rejected |
| student_import | previewed → running → done / failed; previewed → expired |
| student.status | active, inactive, transferred, withdrawn, graduated |
| leave_request | draft → pending → approved / rejected / cancelled |
| payroll_run | draft → previewed → approved → paid → locked |
| fee_invoice | draft → issued → partially_paid → paid / overdue / void |
| payment | pending → success / failed → (refunded) |
| examination | draft → scheduled → conducted → results_submitted → approved → published |
| report_card | draft → approved → published (immutable; corrections via result_corrections) |
| subscription | trial → active → past_due → expired → suspended (grace read-only) |
| school | onboarding → active → suspended → offboarding → archived |

Transitions are enforced in Action classes (never in controllers) and covered by tests.

## 9. Data lifecycle

- **Historical preservation:** promotions create *new* `student_enrollments`; prior rows are
  never updated away. Employment changes append to `employment_history`.
- **Retention:** operational data retained while subscription active + export period; erasure
  workflows per PRIVACY_REQUIREMENTS.md (anonymize vs delete decided per record class).
- **Backups:** nightly `mysqldump` (encrypted) + binlog/PITR where available; restore runbook
  in DEPLOYMENT_GUIDE.md.

## 10. Migration conventions

- One migration per business change; named `create_<table>_table` / `add_*_to_*`.
- Every migration implements `down()`.
- Enum-like columns use `VARCHAR` + CHECK constraints or lookup tables (school-configurable
  values must not be MySQL ENUMs).
- Schema changes to high-traffic tables follow expand → migrate → contract to avoid downtime.

## 11. ER diagrams

Mermaid ER diagrams per domain live in **docs/ER_DIAGRAM.md** (kept in sync with migrations).
