# ER Diagrams — School ERP & HRMS

Version: 0.2 · Updated: 2026-12-23 (§1 matches the Phase 1 migrations)
Source of truth: these diagrams mirror docs/DATABASE_DESIGN.md and must be updated with every
schema migration. Column-level detail: docs/DATA_DICTIONARY.md.

Notation: PK = primary key, FK = foreign key, U = tenant-scoped unique. `school_id` FK shown
where it defines tenancy; all tenant tables carry it unless noted.

---

## 1. Tenancy, identity & RBAC

```mermaid
erDiagram
    schools ||--o{ school_branches : has
    schools ||--o{ school_memberships : has
    schools ||--o{ school_settings : has
    schools ||--o{ subscriptions : has
    subscription_plans ||--o{ subscriptions : plans
    subscription_plans ||--o{ plan_modules : gates
    users ||--o{ school_memberships : joins
    users ||--o{ personal_access_tokens : owns
    schools ||--o{ user_invitations : invites
    schools ||--o{ support_tickets : raises
    schools ||--o{ support_access_grants : opened_to
    subscriptions ||--o{ subscription_events : history
    users ||--o{ model_has_roles : holds
    roles ||--o{ model_has_roles : "given per school"
    roles ||--o{ role_has_permissions : contains
    permissions ||--o{ role_has_permissions : granted_via

    schools {
        bigint id PK
        varchar code U "unique school code"
        varchar slug U
        varchar name
        varchar logo_url
        varchar udise_code "nullable"
        varchar board_default "CBSE/ICSE/UP/other"
        varchar status "onboarding/active/suspended/archived"
        varchar locale "en|hi"
        varchar timezone "Asia/Kolkata"
    }
    school_branches {
        bigint id PK
        bigint school_id FK
        varchar name
        text address
        bool is_primary
    }
    school_settings {
        bigint id PK
        bigint school_id FK
        varchar key U "tenant+key unique"
        json value
    }
    subscription_plans {
        bigint id PK
        varchar code U "starter/professional/enterprise"
        varchar name
        decimal price_monthly INR
        decimal price_annual INR
        json limits "students/staff/branches"
        bool is_active
    }
    plan_modules {
        bigint id PK
        bigint plan_id FK
        varchar module_code "fees/payroll/..."
    }
    subscriptions {
        bigint id PK
        bigint school_id FK
        bigint plan_id FK
        varchar status "trial/active/past_due/expired/suspended"
        date trial_ends_at
        date current_period_start
        date current_period_end
        varchar billing_cycle "monthly/annual"
    }
    users {
        bigint id PK
        varchar name
        varchar email U "unique across the platform"
        varchar phone
        varchar password
        datetime email_verified_at
        varchar mfa_secret "encrypted, platform admins mandatory"
        datetime last_login_at
        varchar status "active/disabled"
        varchar locale
    }
    school_memberships {
        bigint id PK
        bigint user_id FK
        bigint school_id FK
        bigint primary_branch_id "nullable"
        varchar status "active/suspended"
        datetime joined_at
    }
    roles {
        bigint id PK
        bigint school_id "NULL = platform role"
        varchar name U "unique per school_id"
        varchar guard_name
        varchar display_name
    }
    permissions {
        bigint id PK
        varchar name U "e.g. fee.receipt.cancel"
        varchar module "tenant module grouping"
    }
    model_has_roles {
        bigint role_id FK
        bigint model_id FK "user"
        bigint school_id "0 = platform"
    }
    user_invitations {
        bigint id PK
        bigint school_id FK
        varchar email
        json role_ids
        char token_hash U
        datetime expires_at
    }
    subscription_events {
        bigint id PK
        bigint subscription_id FK
        varchar event "append-only"
    }
    support_tickets {
        bigint id PK
        bigint school_id FK
        varchar severity "S1..S4"
        varchar status
    }
    support_access_grants {
        bigint id PK
        bigint school_id FK
        json permissions "read-only"
        datetime expires_at
    }
```

## 2. Academics, students, admissions & student attendance

Matches the Phase 2 migrations (`2026_12_24_000001` to `000003`).

```mermaid
erDiagram
    schools ||--o{ academic_sessions : has
    academic_sessions ||--o{ classes : contains
    classes ||--o{ sections : divides
    classes ||--o{ class_subjects : teaches
    subjects ||--o{ class_subjects : assigned
    streams ||--o{ class_subjects : optional_scope
    sections ||--o{ student_enrollments : hosts
    academic_sessions ||--o{ student_enrollments : scopes
    students ||--o{ student_enrollments : has
    students ||--o{ student_documents : owns
    students ||--o{ student_guardians : linked
    guardians ||--o{ student_guardians : linked
    students ||--o{ consent_records : has
    guardians ||--o{ consent_records : gives
    academic_sessions ||--o{ student_imports : receives
    admission_applications ||--o{ admission_events : records
    admission_applications ||--o{ student_documents : carries
    schools ||--o{ admission_document_requirements : asks_for
    student_enrollments ||--o{ student_attendances : marked
    student_enrollments ||--o{ attendance_corrections : corrected
    subjects |o--o{ teacher_assignments : covers
    streams |o--o{ sections : groups
    schools ||--o{ holidays : observes
    sections ||--o{ teacher_assignments : class_teacher
    users ||--o{ teacher_assignments : teaches
    schools ||--o{ admission_enquiries : receives
    admission_enquiries ||--o{ admission_applications : converts
    academic_sessions ||--o{ admission_applications : targets
    admission_applications ||--o| students : enrolls_into
    number_sequences ||--o{ students : numbering

    academic_sessions {
        bigint id PK
        bigint school_id FK
        varchar name U "e.g. 2026-27"
        date start_date
        date end_date
        varchar status "draft/current/closed"
        bigint current_for_school U "generated, one current per school"
    }
    classes {
        bigint id PK
        bigint school_id FK
        bigint academic_session_id FK
        varchar name U "Class 1..12 per session"
        tinyint numeric_level "1-12"
    }
    sections {
        bigint id PK
        bigint school_id FK
        bigint class_id FK
        bigint stream_id FK "nullable"
        varchar name U "A/B/C per class"
        smallint capacity "nullable"
        varchar room "nullable"
    }
    streams {
        bigint id PK
        bigint school_id FK
        varchar name U "per school"
    }
    subjects {
        bigint id PK
        bigint school_id FK
        varchar name U "per school"
        varchar name_hi
        varchar code U "per school, nullable"
        varchar group_name "e.g. Languages"
    }
    class_subjects {
        bigint id PK
        bigint school_id FK
        bigint class_id FK
        bigint subject_id FK
        bigint stream_id FK "nullable = every stream"
        bool is_compulsory
    }
    teacher_assignments {
        bigint id PK
        bigint school_id FK
        bigint section_id FK
        bigint subject_id FK "nullable = class teacher"
        bigint user_id FK
        date from_date
        date to_date "nullable, ended rows kept"
        varchar active_key U "generated while open"
    }
    students {
        bigint id PK
        bigint school_id FK
        varchar admission_number U "per school"
        varchar first_name
        varchar middle_name "nullable"
        varchar last_name "nullable"
        date dob
        varchar gender
        varchar blood_group "nullable"
        varchar photo_path "nullable, private"
        varchar mobile "nullable, own phone"
        varchar city "with the other address columns"
        varchar status "active/inactive/transferred/withdrawn/graduated"
        date admitted_on
        date left_on "nullable"
        varchar leaving_reason "nullable"
    }
    student_enrollments {
        bigint id PK
        bigint school_id FK
        bigint student_id FK
        bigint academic_session_id FK
        bigint class_id FK
        bigint section_id FK
        smallint roll_no U "per section, nullable"
        varchar entry_type "new/promoted/retained"
        date starts_on
        date ends_on "nullable, left during the year"
        bigint promoted_from_id FK "nullable"
    }
    guardians {
        bigint id PK
        bigint school_id FK
        varchar name
        varchar mobile
        varchar email "nullable"
    }
    student_guardians {
        bigint id PK
        bigint school_id FK
        bigint student_id FK
        bigint guardian_id FK
        varchar relation "father/mother/guardian/other"
        bool is_primary
        bool is_emergency_contact
        bigint primary_for U "generated, one main guardian"
    }
    consent_records {
        bigint id PK
        bigint school_id FK
        bigint student_id FK
        bigint guardian_id FK
        varchar purpose
        varchar notice_version
        datetime granted_at
        datetime withdrawn_at "nullable, row kept"
        varchar active_key U "generated while open"
    }
    student_documents {
        bigint id PK
        bigint school_id FK
        bigint student_id FK "nullable"
        bigint application_id FK "nullable"
        bigint requirement_id FK "nullable"
        varchar title
        varchar file_path "schools/{id}/..."
        bigint verified_by "nullable"
        datetime verified_at "nullable"
    }
    student_imports {
        bigint id PK
        bigint school_id FK
        bigint academic_session_id FK
        varchar file_path "nullable, cleared after use"
        varchar status "previewed/running/done/failed/expired"
        int total_rows
        int valid_rows
        int created_rows
    }
    admission_enquiries {
        bigint id PK
        bigint school_id FK
        bigint academic_session_id FK
        tinyint class_level
        varchar source "walk_in/phone/website/referral/other"
        varchar child_name
        varchar guardian_name
        varchar mobile
        date follow_up_on "nullable"
        varchar status "open/converted/closed"
    }
    admission_applications {
        bigint id PK
        bigint school_id FK
        bigint enquiry_id FK "nullable"
        bigint academic_session_id FK
        varchar application_no U "per school"
        tinyint class_level
        varchar first_name "child, with dob, gender, address"
        varchar guardian_name "with relation, mobile, email"
        varchar status "draft..enrolled"
        varchar decision_reason
        bigint student_id FK "after enrolment"
    }
    admission_document_requirements {
        bigint id PK
        bigint school_id FK
        varchar name U "per school"
        tinyint from_level
        tinyint to_level
        bool is_mandatory
    }
    admission_events {
        bigint id PK
        bigint school_id FK
        bigint application_id FK
        varchar from_status "nullable"
        varchar to_status
        varchar remarks
    }
    student_attendances {
        bigint id PK
        bigint school_id FK
        bigint enrollment_id FK
        bigint section_id FK "the section on that day"
        date date U "per enrolment"
        varchar status "present/absent/late/half_day/on_leave"
        bigint marked_by
    }
    attendance_corrections {
        bigint id PK
        bigint school_id FK
        bigint enrollment_id FK
        date date
        varchar from_status "nullable"
        varchar to_status
        varchar reason
        varchar status "pending/approved/rejected"
        bigint requested_by
        bigint decided_by "another person"
        varchar pending_key U "generated while pending"
    }
    number_sequences {
        bigint id PK
        bigint school_id FK
        varchar scope "admission/invoice/receipt/tc"
        varchar period_key "2026-27"
        bigint last_value "SELECT FOR UPDATE"
    }
```

## 3. Employees, attendance, leave & payroll

```mermaid
erDiagram
    schools ||--o{ departments : has
    schools ||--o{ designations : has
    departments ||--o{ employees : employs
    designations ||--o{ employees : titles
    employees ||--o{ employment_history : appends
    employees ||--o{ employee_documents : owns
    employees ||--o{ employee_attendances : logs
    employees ||--o{ leave_requests : files
    leave_types ||--o{ leave_requests : typed
    leave_types ||--o{ leave_ledger : accrues
    employees ||--o{ leave_ledger : balance
    shifts ||--o{ employee_attendances : governs
    salary_structures ||--o{ structure_components : contains
    salary_components ||--o{ structure_components : component
    employee_salary_structures ||--o{ employees : assigned
    salary_structures ||--o{ employee_salary_structures : template
    payroll_runs ||--o{ payroll_items : contains
    payroll_items ||--o| employees : for
    payroll_items ||--o| salary_components : component
    payroll_runs ||--o{ payslips : issues
    employees ||--o{ payslips : receives

    departments {
        bigint id PK
        bigint school_id FK
        varchar name U
    }
    designations {
        bigint id PK
        bigint school_id FK
        varchar name U
        int hierarchy_level
    }
    employees {
        bigint id PK
        bigint school_id FK
        varchar employee_number U
        bigint user_id FK "self-service login"
        bigint department_id FK
        bigint designation_id FK
        bigint reporting_manager_id FK "employees"
        varchar employment_type "permanent/contractual/temp/parttime/visiting"
        varchar status "probation/confirmed/resigned/exited"
        date joining_date
        date confirmation_date
        date contract_end_date
        text bank_details_enc "encrypted"
        varchar pf_number "encrypted"
        varchar esi_number "encrypted"
    }
    employment_history {
        bigint id PK
        bigint employee_id FK
        date effective_date
        varchar event "join/promotion/transfer/confirmation/exit"
        json details "before/after snapshot"
        bigint changed_by FK
    }
    shifts {
        bigint id PK
        bigint school_id FK
        varchar name
        time start_time
        time end_time
        decimal grace_minutes
    }
    employee_attendances {
        bigint id PK
        bigint school_id FK
        bigint employee_id FK
        date attendance_date
        bigint shift_id FK
        datetime check_in
        datetime check_out
        varchar status "present/absent/late/halfday/leave/holiday/weeklyoff"
        decimal hours_worked
        decimal overtime_hours
        varchar source "manual/biometric_adapter"
        varchar regularization_status "none/pending/approved"
    }
    leave_types {
        bigint id PK
        bigint school_id FK
        varchar code U "CL/SL/EL/ML/PL/COMP/LWP/CUSTOM"
        varchar name
        varchar name_hi
        bool is_paid
        bool counts_in_payroll "LWP style"
        int annual_entitlement
        int max_carry_forward
        bool encashment_allowed
        json accrual_rule "monthly/annual/none"
    }
    leave_requests {
        bigint id PK
        bigint school_id FK
        bigint employee_id FK
        bigint leave_type_id FK
        date from_date
        date to_date
        decimal total_days "holiday-aware"
        text reason
        varchar status "pending/approved/rejected/cancelled"
        bigint decided_by FK
        datetime decided_at
        text decision_comment
    }
    leave_approvals {
        bigint id PK
        bigint leave_request_id FK
        int level
        bigint approver_id FK
        varchar status "pending/approved/rejected"
        datetime decided_at
    }
    leave_ledger {
        bigint id PK
        bigint school_id FK
        bigint employee_id FK
        bigint leave_type_id FK
        varchar period_year "e.g. 2026-27"
        varchar entry_type "entitled/carry_forward/availed/adjustment"
        decimal days
        text note
        bigint leave_request_id FK "nullable"
    }
    holidays {
        bigint id PK
        bigint school_id FK
        varchar name
        varchar name_hi
        date starts_on
        date ends_on
        varchar type "national/religious/school/optional/working_day"
    }
    salary_components {
        bigint id PK
        bigint school_id FK
        varchar code U "BASIC/HRA/DA/EPF/TDS/..."
        varchar name
        varchar type "earning/deduction"
        bool is_statutory
        json rule "rate/formula, configurable"
        date effective_from
        date effective_to "NULL=open"
    }
    salary_structures {
        bigint id PK
        bigint school_id FK
        varchar name U
        varchar status "active/archived"
    }
    structure_components {
        bigint id PK
        bigint structure_id FK
        bigint component_id FK
        decimal default_value
        varchar computation "fixed/percent_of_basic/formula"
        varchar formula "e.g. 50% of BASIC"
    }
    employee_salary_structures {
        bigint id PK
        bigint school_id FK
        bigint employee_id FK
        bigint structure_id FK
        date effective_from
        date effective_to "NULL=current"
        decimal basic_salary
        json component_amounts
        text revision_reason
        bigint approved_by FK
    }
    payroll_rules {
        bigint id PK
        varchar code "EPF/ESI/TDS/PT"
        decimal employer_rate
        decimal employee_rate
        decimal wage_ceiling
        date effective_from
        date effective_to
        text jurisdiction_note "e.g. applicability, UP PT"
        bool is_active
    }
    payroll_runs {
        bigint id PK
        bigint school_id FK
        int period_year
        int period_month
        varchar status "draft/previewed/approved/paid/locked"
        decimal gross_total
        decimal deduction_total
        decimal net_total
        bigint processed_by FK
        bigint approved_by FK
        datetime locked_at
    }
    payroll_items {
        bigint id PK
        bigint payroll_run_id FK
        bigint employee_id FK
        bigint salary_component_id FK
        decimal amount
        json computation "auditable ingredients"
        varchar status "default/adjusted"
    }
    payslips {
        bigint id PK
        bigint school_id FK
        bigint payroll_run_id FK
        bigint employee_id FK
        varchar payslip_number U
        decimal net_pay
        varchar pdf_path
        datetime issued_at
    }
```

## 4. Fees & finance

```mermaid
erDiagram
    schools ||--o{ fee_types : defines
    fee_types ||--o{ fee_structure_items : priced_in
    fee_structures ||--o{ fee_structure_items : contains
    fee_structures ||--o{ student_fee_assignments : applied_to
    students ||--o{ student_fee_assignments : receives
    student_fee_assignments ||--o{ fee_invoices : generates
    fee_invoices ||--o{ fee_invoice_items : itemises
    fee_types ||--o{ fee_invoice_items : typed
    fee_invoices ||--o{ payment_allocations : settled_by
    payments ||--o{ payment_allocations : allocates
    payments ||--o{ fee_receipts : receipted
    payments ||--o{ refunds : partially_refunds
    schools ||--o{ income_categories : defines
    schools ||--o{ expense_categories : defines
    income_categories ||--o{ cashbook_entries : posts
    expense_categories ||--o{ cashbook_entries : posts
    bank_accounts ||--o{ bankbook_entries : posts

    fee_types {
        bigint id PK
        bigint school_id FK
        varchar code U "tuition/admission/transport/..."
        varchar name
        varchar category "tuition/transport/one_time/other"
        bool is_refundable
    }
    fee_structures {
        bigint id PK
        bigint school_id FK
        bigint academic_session_id FK
        bigint class_id FK
        varchar name U
        varchar billing_frequency "monthly/quarterly/annual"
        varchar status "draft/active/archived"
        date effective_from
    }
    fee_structure_items {
        bigint id PK
        bigint fee_structure_id FK
        bigint fee_type_id FK
        decimal amount
        int due_day "1-28"
        int installment_count
        decimal late_fee_per_day
        int grace_days
    }
    student_fee_assignments {
        bigint id PK
        bigint school_id FK
        bigint student_enrollment_id FK
        bigint fee_structure_id FK
        json overrides "student-specific amounts"
        varchar status "active/released"
    }
    fee_invoices {
        bigint id PK
        bigint school_id FK
        bigint student_enrollment_id FK
        bigint student_fee_assignment_id FK
        varchar invoice_number U
        date due_date
        decimal total_amount
        decimal paid_amount "cached, rebuilt from allocations"
        decimal balance_amount
        varchar status "draft/issued/partially_paid/paid/overdue/void"
        datetime issued_at
    }
    fee_invoice_items {
        bigint id PK
        bigint fee_invoice_id FK
        bigint fee_type_id FK
        varchar period_label "Apr 2026"
        decimal amount
        decimal discount
        decimal late_fee
        decimal net_amount
    }
    payments {
        bigint id PK
        bigint school_id FK
        varchar payment_number U
        varchar mode "cash/upi/cheque/bank/online"
        decimal amount
        varchar status "pending/success/failed/refunded"
        varchar gateway "razorpay"
        varchar gateway_order_id
        varchar gateway_payment_id U "idempotency anchor"
        varchar cheque_number
        date value_date
        bigint received_by FK "users"
        datetime received_at
        text reversal_reason "for reversals"
    }
    payment_allocations {
        bigint id PK
        bigint payment_id FK
        bigint fee_invoice_id FK
        decimal amount
        varchar type "allocation/reversal"
    }
    fee_receipts {
        bigint id PK
        bigint school_id FK
        varchar receipt_number U
        bigint payment_id FK
        varchar pdf_path
        datetime issued_at
        datetime cancelled_at
        bigint cancelled_by FK
        text cancellation_reason
    }
    refunds {
        bigint id PK
        bigint school_id FK
        bigint payment_id FK
        decimal amount
        varchar status "requested/processed/rejected"
        text reason
        bigint processed_by FK
        datetime processed_at
    }
    fee_concessions {
        bigint id PK
        bigint school_id FK
        varchar scope "student/invoice_item"
        bigint scope_id
        varchar type "percent/amount/sibling/rte/scholarship"
        decimal value
        text reason
        bigint approved_by FK
    }
    cashbook_entries {
        bigint id PK
        bigint school_id FK
        date entry_date
        varchar type "income/expense"
        bigint income_category_id FK
        bigint expense_category_id FK
        decimal debit
        decimal credit
        text narration
        varchar source "fee/payroll/manual"
        bigint source_id "polymorphic ref"
        bigint recorded_by FK
    }
    bank_accounts {
        bigint id PK
        bigint school_id FK
        varchar bank_name
        varchar account_number_enc "encrypted"
        varchar ifsc
        varchar status "active/closed"
    }
```

## 5. Examinations, timetable & homework

```mermaid
erDiagram
    academic_sessions ||--o{ examinations : holds
    examinations ||--o{ exam_subjects : assesses
    classes ||--o{ exam_subjects : of_class
    subjects ||--o{ exam_subjects : subject
    exam_subjects ||--o{ marks : records
    students ||--o{ marks : scored_by
    examinations ||--o{ report_cards : issues
    students ||--o{ report_cards : receives
    academic_sessions ||--o{ grading_scales : uses
    grading_scales ||--o{ grade_bands : defines
    sections ||--o{ timetables : scheduled
    timetables ||--o{ timetable_slots : contains
    school_periods ||--o{ timetable_slots : slot
    assignments ||--o{ assignment_submissions : submitted_in
    students ||--o{ assignment_submissions : submits

    examinations {
        bigint id PK
        bigint school_id FK
        bigint academic_session_id FK
        varchar name U "Half Yearly 2026"
        varchar exam_type "term/annual/periodic/unit"
        date from_date
        date to_date
        varchar status "draft/scheduled/conducted/submitted/approved/published"
    }
    exam_subjects {
        bigint id PK
        bigint examination_id FK
        bigint class_id FK
        bigint subject_id FK
        bigint stream_id FK "nullable"
        varchar exam_mode "theory/practical/internal/project"
        int max_marks
        int pass_marks
        date exam_date
        time start_time
        varchar venue
    }
    marks {
        bigint id PK
        bigint school_id FK
        bigint exam_subject_id FK
        bigint student_enrollment_id FK
        decimal marks_obtained
        varchar status "draft/submitted/verified"
        bigint entered_by FK
        bigint verified_by FK
        datetime updated_at
    }
    grading_scales {
        bigint id PK
        bigint school_id FK
        bigint academic_session_id FK
        varchar name U "school/board configured"
        varchar board_context "CBSE/ICSE/UP/custom"
        bool is_default
    }
    grade_bands {
        bigint id PK
        bigint grading_scale_id FK
        decimal min_percent
        decimal max_percent
        varchar grade "e.g. A1"
        decimal grade_point "nullable"
    }
    report_cards {
        bigint id PK
        bigint school_id FK
        bigint examination_id FK
        bigint student_enrollment_id FK
        decimal total_marks
        decimal percentage
        varchar grade
        int rank_in_class
        varchar status "draft/approved/published"
        varchar pdf_path
        datetime published_at
        bigint approved_by FK
    }
    result_corrections {
        bigint id PK
        bigint school_id FK
        bigint report_card_id FK
        text reason
        varchar status "requested/approved/rejected/applied"
        bigint requested_by FK
        bigint decided_by FK
        json before_after "audit snapshot"
    }
    school_periods {
        bigint id PK
        bigint school_id FK
        bigint academic_session_id FK
        int period_no
        varchar name "Period 1/Morning Assembly"
        time start_time
        time end_time
        varchar kind "class/break/lunch"
    }
    timetables {
        bigint id PK
        bigint school_id FK
        bigint academic_session_id FK
        bigint section_id FK
        varchar status "draft/published"
        bigint published_by FK
    }
    timetable_slots {
        bigint id PK
        bigint timetable_id FK
        bigint school_period_id FK
        varchar day_of_week "mon..sat"
        bigint class_subject_id FK
        bigint employee_id FK "teacher"
        bigint classroom_id FK
    }
    substitutions {
        bigint id PK
        bigint school_id FK
        bigint timetable_slot_id FK
        date substitute_date
        bigint original_teacher_id FK
        bigint substitute_teacher_id FK
        varchar status "planned/completed"
    }
    assignments {
        bigint id PK
        bigint school_id FK
        bigint section_id FK
        bigint class_subject_id FK
        bigint teacher_id FK "employees"
        varchar title
        text description
        date due_date
        varchar status "draft/published/closed"
        json attachments "lightweight files"
    }
    assignment_submissions {
        bigint id PK
        bigint assignment_id FK
        bigint student_id FK
        datetime submitted_at
        json files
        text feedback
        varchar grade
        varchar status "submitted/late/returned/accepted"
    }
    study_materials {
        bigint id PK
        bigint school_id FK
        bigint class_subject_id FK
        varchar title
        json files
        varchar audience "section/class"
        bigint section_id FK
    }
    syllabus_topics {
        bigint id PK
        bigint class_subject_id FK
        int sequence
        varchar topic
        varchar status "pending/taught"
        date taught_on
        bigint taught_by FK
    }
```

## 6. Communication, documents, transport, library, inventory, platform

```mermaid
erDiagram
    schools ||--o{ announcements : publishes
    schools ||--o{ notification_templates : defines
    notification_templates ||--o{ notifications : instantiates
    notifications ||--o{ notification_recipients : delivered_to
    notifications ||--o{ messages : thread_body
    schools ||--o{ documents : issues
    document_templates ||--o{ documents : renders
    schools ||--o{ audit_logs : records
    schools ||--o{ support_tickets : raises
    schools ||--o{ export_jobs : queues

    announcements {
        bigint id PK
        bigint school_id FK
        varchar title
        text body "en/hi per locale variant"
        varchar audience "all/staff/parents/class"
        json audience_filters
        datetime published_at
        bool is_pinned
        bigint created_by FK
    }
    notification_templates {
        bigint id PK
        bigint school_id FK
        varchar code U "fee_reminder/absence_alert"
        varchar channel "email/sms/whatsapp/push"
        varchar subject
        text body_en
        text body_hi
        json variables
    }
    notifications {
        bigint id PK
        bigint school_id FK
        bigint template_id FK
        varchar type
        varchar channel
        text payload "no confidential PII in SMS/WhatsApp"
        varchar status "queued/sending/sent/partial/failed"
        datetime scheduled_at
        datetime sent_at
        int attempts
        bigint created_by FK
    }
    notification_recipients {
        bigint id PK
        bigint notification_id FK
        varchar recipient_type "user/student/employee/guardian"
        bigint recipient_id
        varchar address "masked in logs"
        varchar status "pending/delivered/failed/bounced"
        datetime delivered_at
        text error
    }
    documents {
        bigint id PK
        bigint school_id FK
        varchar type "tc/bonafide/idcard/payslip/receipt"
        varchar entity_type "student/employee"
        bigint entity_id
        varchar reference_no U "verifiable ref"
        varchar file_path "schools/{id}/..."
        varchar status "issued/revoked"
        bigint issued_by FK
        datetime issued_at
        bigint template_id FK
    }
    audit_logs {
        bigint id PK
        bigint school_id FK "nullable=platform action"
        bigint actor_user_id FK
        varchar actor_ip
        varchar action "login/fee.refund/publish_result/..."
        varchar entity_type
        bigint entity_id
        json before
        json after
        datetime created_at "append-only, no updates/deletes"
    }
    support_tickets {
        bigint id PK
        bigint school_id FK
        varchar subject
        text description
        varchar priority "low/medium/high/urgent"
        varchar status "open/ack/in_progress/resolved/closed"
        bigint raised_by FK
        bigint assigned_to FK "platform admin"
        datetime resolved_at
    }
    export_jobs {
        bigint id PK
        bigint school_id FK
        varchar type "attendance/fees/udise/..."
        json params
        varchar status "queued/running/done/failed"
        varchar file_path
        bigint requested_by FK
        datetime completed_at
        text error
    }
    vehicles {
        bigint id PK
        bigint school_id FK
        varchar registration_number U
        varchar model
        int capacity
        date insurance_expiry
        date fitness_expiry
        varchar status "active/maintenance/retired"
    }
    routes {
        bigint id PK
        bigint school_id FK
        varchar code U
        varchar name
        bigint vehicle_id FK
        bigint driver_employee_id FK "employees"
        decimal monthly_fee
    }
    route_stops {
        bigint id PK
        bigint route_id FK
        int sequence
        varchar stop_name
        time arrival_time
    }
    transport_allocations {
        bigint id PK
        bigint school_id FK
        bigint student_id FK
        bigint route_id FK
        bigint route_stop_id FK
        date from_date
        date to_date "NULL=active"
        varchar status "active/released"
    }
    books {
        bigint id PK
        bigint school_id FK
        varchar isbn
        varchar title
        bigint author_id FK
        bigint publisher_id FK
        bigint category_id FK
        int total_copies
    }
    book_copies {
        bigint id PK
        bigint book_id FK
        varchar barcode U
        varchar status "available/issued/lost/damaged"
    }
    library_memberships {
        bigint id PK
        bigint school_id FK
        varchar member_type "student/employee"
        bigint member_id
        varchar status "active/suspended"
        int max_books
    }
    issue_records {
        bigint id PK
        bigint school_id FK
        bigint book_copy_id FK
        bigint membership_id FK
        date issued_on
        date due_on
        date returned_on
        decimal fine_amount
        varchar status "issued/returned/overdue/lost"
    }
    inventory_items {
        bigint id PK
        bigint school_id FK
        varchar code U
        varchar name
        varchar category "furniture/computer/lab/sports/stationery"
        varchar unit
        decimal reorder_level
    }
    stock_ledgers {
        bigint id PK
        bigint school_id FK
        bigint item_id FK
        varchar direction "in/out"
        decimal quantity
        decimal unit_cost
        varchar source "purchase/issue/adjustment"
        bigint source_id
        bigint recorded_by FK
        date entry_date
    }
    purchase_orders {
        bigint id PK
        bigint school_id FK
        bigint supplier_id FK
        varchar po_number U
        date po_date
        decimal total_amount
        varchar status "draft/approved/received/cancelled"
    }
```

---

## 7. Diagram maintenance rules

- Update this file **in the same commit** as any schema migration.
- Only relationships and attributes meaningful for review belong here; full column lists live in
  docs/DATA_DICTIONARY.md.
- CI lint job validates Mermaid syntax (mmdc or mermaid-cli) to prevent broken diagrams.
