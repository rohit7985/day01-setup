# User Roles & Permissions (RBAC Specification)

Project: School ERP & HRMS — Multi-tenant SaaS for Indian private schools
Status: Phase 0 (Planning) — awaiting approval
Last updated: 2026-12-18
Anchored on: docs/DECISIONS.md (ADR-006, ADR-002, ADR-011, ADR-014) and docs/PRODUCT_REQUIREMENTS.md (FR-AUTH-1..5, FR-TEN-7)

This document is the executable RBAC spec. Future AI coding sessions must implement exactly
what is written here and must not introduce permissions, roles or scopes not defined here
without amending this document first.

---

## 1. Model overview

Four gates must **all** pass before any action succeeds (ADR-006):

1. **Platform role** — `school_id = NULL` roles (only Platform Super Admin today).
2. **School role** — tenant-scoped role(s) for the authenticated user's membership.
3. **Record scope** — Laravel Policy check on the concrete record (class-teacher, parent-child, self).
4. **Subscription feature gate** — module feature flag from the school's plan (ADR-014), enforced
   server-side, never only in the UI.

```mermaid
flowchart TD
    A[HTTP request /api/v1/...] --> B[Auth: Sanctum token]
    B --> C[Membership middleware<br/>resolve school_id from membership]
    C --> D[Feature middleware<br/>subscription flag for module]
    D --> E[Permission middleware<br/>permission string on route]
    E --> F[Policy authorize<br/>record-level scope]
    F --> G[Query scope<br/>SchoolScope + role scope]
    G --> H[Handler runs]
    E -->|fail| X[403 JSON: error code, no data leak]
    F -->|fail| X
    D -->|fail| X2[402/403: feature_not_in_plan]
    C -->|no membership| X3[404/403: school not found]
```

**Denial by default:** every route declares its required permission explicitly; a route with no
declared permission is rejected at boot by an architectural test (see §9).

## 2. The 17 default roles

Scope legend: **platform** = cross-tenant; **school** = one tenant; **record** = limited to
records the user is assigned to (own classes, own children, self).

| # | Role | Slug | Scope | Description |
|---|---|---|---|---|
| 1 | Platform Super Admin | `platform_super_admin` | platform | SaaS operator: school onboarding, activation/suspension, plans, support tickets, system health, platform audit. MFA mandatory (FR-AUTH-2). |
| 2 | School Owner | `school_owner` | school | Business owner: fees, finance, reports, subscription, branding, school settings. Sees financials, not day-to-day academics entry. |
| 3 | School Admin | `school_admin` | school | Office head: configures academics, admissions, students, attendance, exams, timetables, documents; operational day-to-day management. |
| 4 | Principal | `principal` | school | Academic head: academics, exams, discipline, staff oversight, approvals (leave, expenses above threshold), reports. |
| 5 | Vice Principal | `vice_principal` | school | Deputises for Principal: same academic/exam powers, no subscription or finance approval rights. |
| 6 | HR Manager | `hr_manager` | school | Employees, leave, payroll structures, appraisals, exits, employee documents. Confidential HR data owner. |
| 7 | Accountant | `accountant` | school | Fee collection, receipts, cashbook, ledger, expense/vendor payments, payroll payment export. Financial data owner. |
| 8 | Admission Officer | `admission_officer` | school | Enquiries → application → verification → enrolment; admission fee collection, admission register. |
| 9 | Class Teacher | `class_teacher` | record | Own assigned class/section: attendance, homework, parent communication, class student profiles, marks entry for own class. |
| 10 | Subject Teacher | `subject_teacher` | record | Own assigned subjects/classes: marks entry, homework, period attendance, limited student profiles. |
| 11 | Examination Controller | `examination_controller` | school | Exam types/schedules/marks workflow, verification, approval, publication, report cards, exam analysis. |
| 12 | Librarian | `librarian` | school | Book inventory, memberships, issue/return/renewal, fines, library reports. |
| 13 | Transport Manager | `transport_manager` | school | Vehicles, drivers, routes, student allocation, transport fees, transport attendance, vehicle documents. |
| 14 | Receptionist | `receptionist` | school | Front-desk: enquiries, visitor log (Front Office module, Phase 7), student lookup, notices. Minimal data exposure. |
| 15 | Non-Teaching Employee | `non_teaching_employee` | record | Self-service: own attendance, own leave, own payslip, own documents, notices. |
| 16 | Student | `student` | record | Self-service portal: profile, attendance, timetable, homework, exam schedule, published results, announcements (FR-STU-2 portal). |
| 17 | Parent/Guardian | `parent_guardian` | record | Only authorised children (FR-STU-4 siblings): attendance, dues, payments, receipts, results, homework, notices, leave requests (FR-PRT-1). |

Roles 1 is seeded platform-wide; roles 2–17 are seeded **per school** on tenant creation
(`school_id` NOT NULL, per ADR-006). Role names are localisable and renameable per school;
slugs are immutable.

## 3. Permission naming convention

Format: `<entity>.<action>` — lowercase, dot-separated, singular entity, imperative action.
Optional record-scope suffix for self/child data: `<entity>.<action>.self` / `.child`.

- Allowed actions: `view`, `create`, `update`, `delete` (soft), `export`, `approve`, `reject`,
  `publish`, `cancel`, `run`, `manage`, `send`, `verify`, `issue`, `entry`, `mark`.
- `manage` = view + create + update + delete for that entity; never grant `manage` where a
  narrower action set suffices.
- Permissions are **platform-defined strings** (ADR-006) — schools assign them to their roles
  but cannot invent new strings. Custom *roles* are school-defined; custom *permissions* are not.
- Financially or irreversibly destructive actions always get their own narrow string
  (e.g. `fee.receipt.cancel`, `result.publish`, `payroll.lock`) so they can be granted to one
  role only.

## 4. Permission catalogue (by module)

Legend for §5 matrix: **M** = manage (all actions), **V** = view/export only,
**S** = scoped (self / own children / own classes only), **—** = denied.

### 4.1 School (school profile & settings)
`school.view` `school.update` `school.branding.update` `school.settings.view` `school.settings.update`
`branch.view` `branch.create` `branch.update`
`academic_session.manage` `holiday_calendar.manage` `timing.manage` `department.manage`
`designation.manage` `house.manage` `classroom.manage` `policy.manage`
`document_template.manage`

**People and access (added in Phase 1):** `member.view` `member.manage` `role.view` `role.manage`

### 4.2 Academics
`academic_structure.view` `class.manage` `section.manage` `subject.manage`
`subject_group.manage` `stream.manage` `roll_number.assign` `class_teacher.assign`
`subject_teacher.assign` `academic_calendar.manage` `promotion.run` `homework.manage`

### 4.3 Admissions
`enquiry.view` `enquiry.create` `enquiry.convert` `application.view` `application.create`
`application.update` `application.approve` `application.reject` `admission_document.verify`
`admission.enroll` `admission.bulk_import` `admission_register.view`

### 4.4 Students
`student.view` `student.create` `student.update` `student.deactivate` `student.transfer`
`student.sibling_link` `student.document.upload` `student.export`
`student.view.self` `student.view.child` (record-scoped variants)

### 4.5 Employees
`employee.view` `employee.create` `employee.update` `employee.exit`
`employee.document.manage` `appraisal.manage` `employee.confidential.view`
(salary structure, appraisal, medical/HR documents — see §6.4)

### 4.6 Attendance
`attendance.view` `attendance.mark` `attendance.correct`
`attendance.correct.approve` `attendance.export`
`employee_attendance.view` `employee_attendance.mark` `employee_attendance.regularize.approve`
`attendance.view.self` `attendance.view.child`

### 4.7 Leave
`leave.type.manage` `leave.view_all` `leave.approve` `leave.reject` `leave.balance.adjust`
`leave.export` `leave.request.self` `leave.request.child` `leave.view.self`

### 4.8 Payroll
`payroll.structure.manage` `payroll.view` `payroll.run` `payroll.approve` `payroll.lock`
`payroll.payment_export` `payslip.view.self` `payslip.generate` `settlement.run`
`payroll.export`
Note: `payroll.view` exposes salary structures and per-employee amounts (HR/Owner only);
Accountant holds `payroll.payment_export` + aggregate totals only (§6.4).

### 4.9 Fees
`fee_structure.manage` `fee_concession.manage` `fee_invoice.generate` `fee.payment.record`
`fee.receipt.view` `fee.receipt.void` `fee.receipt.cancel` `fee.refund.process`
`fee.reminder.send` `fee.collection.view` `fee.export` `fee.view.child`

### 4.10 Finance
`finance.view` `cashbook.view` `ledger.view` `expense.create` `expense.approve`
`vendor_payment.process` `budget.manage` `finance.export`

### 4.11 Examinations
`exam_type.manage` `exam_schedule.manage` `marks.entry` `marks.bulk_import`
`marks.verify` `marks.approve` `result.publish` `result.correct` `report_card.generate`
`exam_analysis.view` `result.view.self` `result.view.child`

### 4.12 Timetable
`timetable.view` `timetable.manage` `timetable.publish` `timetable.export`
`timetable.view.self`

### 4.13 Communication
`announcement.create` `announcement.publish` `notification.send`
`notification.template.manage` `message.thread.view` `message.send`
`message.send.child` (parent → own child's teachers)

### 4.14 Library
`book.manage` `membership.manage` `library.issue_return` `library.fine.manage`
`library.report.view` `library.issue.view.self`

### 4.15 Transport
`vehicle.manage` `vehicle_document.manage` `route.manage` `driver.manage`
`transport.allocate` `transport_fee.manage` `transport_attendance.mark`
`transport.report.view`

### 4.16 Inventory
`asset.manage` `supplier.manage` `purchase_request.create` `purchase_request.approve`
`stock.manage` `maintenance.record` `inventory.report.view`

### 4.17 Reports
`report.view_basic` `report.view_financial` `report.view_hr`
`report.export` `report.udise_export` (configurable file export only — ADR-015)

### 4.18 Subscriptions (platform + owner)
School: `subscription.view` `subscription.manage` `support_ticket.view` `support_ticket.create`
Platform only, never assignable to a school role: `platform.dashboard` `platform.schools.view|create|suspend|resume`
`platform.plans.view|update` `platform.subscriptions.view|update` `platform.support.grant`
`platform.tickets.view|update` `platform.audit.view` `platform.health.view`

### 4.19 Audit
`audit.view` `audit.export` (platform Super Admin + School Owner only)

### 4.20 Documents (certificates, ID cards, payslips — FR-DOC-1)
`document.view` `document.issue` `document.void` `document.verify`
`document.template.manage` `document.download` (always policy-checked signed URL — ADR-009)

## 5. Role × module permissions matrix

| Role | Sch | Acad | Adm | Stu | Emp | Att | Leave | Pay | Fees | Fin | Exm | TT | Com | Lib | Trn | Inv | Rpt | Sub | Aud | Doc |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Platform Super Admin | V¹ | — | — | S² | S² | S² | — | — | — | — | — | — | — | — | — | — | V³ | M | M | — |
| School Owner | M | V | V | V | V | V | V | V | M | M | V | V | V | V | V | V | M | M | V | V |
| School Admin | M | M | M | M | V | M | M | V | M | V | M | M | M | V | V | V | M | V | V | M |
| Principal | V | M | V | M | V | V | M | — | V | V | M | M | M | V | V | V | M | — | V | M |
| Vice Principal | V | M | V | M | V | V | M | — | — | — | M | M | M | V | V | V | M | — | V | M |
| HR Manager | — | V | — | — | M | M | M | M | — | — | — | V | V | — | — | — | V | — | V | M |
| Accountant | V | — | V | V | V | V | — | P⁴ | M | M | — | — | V | — | V | V | M | — | V | M |
| Admission Officer | V | V | M | M | — | V | — | — | V⁵ | — | — | — | V | — | — | — | V | — | — | M |
| Class Teacher | — | S | — | S | — | S | S⁶ | — | — | — | S | S | S | — | — | — | S | — | — | — |
| Subject Teacher | — | S | — | S | — | S | S⁶ | — | — | — | S | S | S | — | — | — | S | — | — | — |
| Exam Controller | — | V | — | V | — | V | — | — | — | — | M | V | M | — | — | — | M | — | — | M |
| Librarian | — | — | — | V | V | — | — | — | — | — | — | — | V | M | — | — | V | — | — | V |
| Transport Manager | — | — | — | V | V | V | — | — | V⁷ | — | — | — | M | — | M | — | V | — | — | M |
| Receptionist | — | V⁹ | M⁸ | V | — | — | — | — | — | — | — | — | V | — | — | — | — | — | — | V |
| Non-Teaching Emp. | — | — | — | — | — | S | S | S | — | — | — | — | V | — | — | — | — | — | — | S |
| Student | — | S | — | S | — | S | — | — | — | — | S | S | V | S | — | — | — | — | — | S |
| Parent/Guardian | — | S | — | S | — | S | S | — | S | — | S | S | V | — | — | — | — | — | — | S |

¹ School onboarding/activation/suspension records only. ² Time-limited support grant (§6.5).
³ Platform aggregates only. ⁴ `payroll.payment_export` + totals, no structures (§6.4).
⁵ Admission fee recording only. ⁶ View own class leave requests, cannot approve.
⁷ Transport fee structure view for reconciliation. ⁸ Enquiry stage only (Front Office ships Phase 7). ⁹ Years and classes, because an enquiry names both.

**Where this table and the code differ, the code is stricter** (`RoleCatalogue`, 2026-12-23): only the Owner
holds audit permissions (§4.19), and only HR and the Owner hold payroll view permissions (§6.4).
Permission lists: `PermissionCatalogue`. R-SUP and R-CT are live; R-PC, R-SELF and R-EXM arrive with their
modules in Phases 5 and 6.

Feature gates overlay this matrix: e.g. a Starter-plan school gets 403 `feature-not-enabled`
for `payroll.*` regardless of role (ADR-014).

## 6. Record-level authorization rules

### 6.1 Class-teacher scoping (R-CT)
A user holding `*.entry`/`attendance.mark` etc. with **S** scope may act only on rows where the
student's class/section is in the user's active `TeacherAllocation` (class teacher → whole
class; subject teacher → only their subject's marks/homework for that class). Deny if the
allocation is for a different academic session.

**Built in Phase 2 (`StudentAccess`):** the rule applies when the permission comes only from a teacher role.
Teachers see the students and attendance of every section they teach in the running year; only the class
teacher marks a day or asks for a correction. A student outside those sections is `404`. A person who may
neither change nor export student records (librarian, transport manager, receptionist) sees name, class,
number and the main guardian's name and phone, not the full record.

### 6.2 Parent-child scoping (R-PC)
`parent_guardian` records resolve through `GuardianStudentLink` (FR-STU-4). Every
child-scoped permission (`*.child`) authorises only students linked to the authenticated
guardian **with `is_authorised = true`** (separated/divorced-guardian flags respected).
Sibling accounts share one login; switching child is a UI concern only — the API always
filters by `student_id IN (authorised ids)` server-side.

### 6.3 Student self-access (R-SELF)
`student` role may access only rows whose `student_id` equals the caller's linked student id.
Self permissions never accept a client-supplied student id; where a route includes a student
param, the Policy must compare it to the caller's own id (404, not 403, to avoid enumeration).

### 6.4 Accountant vs HR confidentiality separation (R-CONF)
- **HR Manager** can read/write `employee.*`, `payroll.structure.*`, `appraisal.*`,
  `employee.confidential.view`. HR has **no** access to `fee.*`, `ledger.*`, `cashbook.*`,
  `expense.*` (matrix shows —).
- **Accountant** can read/write `fee.*`, `finance.*` and hold `payroll.payment_export`
  (net-pay totals + bank file) but **not** `payroll.view` (structures/per-employee breakdown),
  **not** `payslip.*`, **not** `appraisal.*`, **not** `employee.confidential.view`.
- Salary amounts appear in finance reports only as aggregate cost per month unless the reader
  also holds `payroll.view`.
- Payslip download is `payslip.view.self` for the employee; HR/Accountant use
  `payslip.generate` (queued job, audited) when explicitly required.

### 6.5 HR cannot modify exam results (R-EXM)
No HR role grants any of `marks.*`, `result.*`, `report_card.*`. Additionally a hard
architectural test asserts these permission strings are absent from `hr_manager` and all
HR-adjacent custom roles derived from it. Published results are immutable except via
`result.correct` with audit trail (FR-EXM-3).

### 6.6 Platform support access (R-SUP)
FR-AUTH-5 rules — all must hold:
1. **Explicit grant** — Platform Super Admin selects a school, a permission scope subset and a
   reason (ticket id); a `SupportGrant` row is created (`granted_by`, `school_id`,
   `permissions[]`, `expires_at` ≤ 24 h, `reason`).
2. **Time-limited** — checked on every request; expired grant ⇒ automatic 403. No renewal
   without a new explicit grant.
3. **Audited** — every request under a support grant writes an audit row (actor, school,
   route, before/after). Grant create/revoke also audited.
4. **Read-only (Phase 1):** a grant covers only `school.view`, `school.settings.view`, `branch.view`, `member.view`,
   `role.view`, `subscription.view`, `support_ticket.view`. Every write is refused.
5. **No impersonation** — FR-ADM-2: support never becomes the school user; responses carry
   `X-Support-Grant` metadata shown in the support UI banner.

### 6.7 Rule → implementation map

| Rule | Enforced by | Primary test |
|---|---|---|
| R-CT | `StudentAccess` query + open `teacher_assignments` | Pest: teacher of Class 5 cannot mark Class 6 |
| R-PC | `GuardianStudentLink` filter in Policy + query scope | Pest: parent A gets 404 for parent B's child |
| R-SELF | Policy id comparison, 404 on mismatch | Pest: student A `GET /students/{B}` ⇒ 404 |
| R-CONF | Permission strings absent from role seeds | Pest: HR cannot `GET /payroll/structures` |
| R-EXM | Architectural test on role seeds | Pest: `hr_manager` has zero exam write perms |
| R-SUP | `SupportGrant` middleware + audit listener | Pest: expired grant ⇒ 403, audit row exists |

## 7. Custom roles, assignment, and Spatie mapping (ADR-006)

### 7.1 Custom role creation rules
- Only `role.manage` holders (Owner, School Admin) may create roles; name unique per school. The 16 default
  school roles can be viewed but not redefined, and only the Owner may put `audit.*` or `subscription.manage` on a role.
- A custom role may only be granted permissions from the **platform catalogue** (§4); UI shows
  the catalogue grouped by module with subscription-locked modules greyed (still server-enforced).
- Custom roles cannot be created with slug prefixes `platform_` (reserved).
- A role with zero permissions is rejected; a role that would include `audit.export` or
  `subscription.manage` requires Owner (not Admin) confirmation.
- Roles are deletable only when unassigned; deletion is audited.

### 7.2 Role assignment rules
- One user may hold **multiple school roles** per school; effective permissions = union.
- Assignable by: School Owner (any role except `platform_super_admin`), School Admin (any
  except `school_owner`). Principal may assign class/subject-teacher roles within their school.
- Platform Super Admin may assign only platform roles and never a school role directly —
  school roles belong to the tenant (except via R-SUP grants).
- Teacher allocations (class/subject) are **assignments, not roles**: granted via Academics
  (`class_teacher.assign`) and drive R-CT scoping.
- Guardian↔student links are created by Admission Officer at enrolment and editable by School
  Admin; they are data, not roles (R-PC).
- Changing a person's roles takes effect on their next request, because permissions are read from the
  database each time (ADR-006). Suspending a person or a school ends their sessions there at once.

### 7.3 Database mapping to Spatie laravel-permission
- `roles`: `id`, `name`, `slug` (unique with `school_id`), `school_id` (NULL for platform),
  `is_system` (seeded 17), `guard_name = 'web'` / `'sanctum'` as configured once.
- `permissions`: platform-seeded catalogue rows, `school_id` NULL always (permissions are not
  tenant-owned).
- `role_has_permissions`, `model_has_roles` — `model_has_roles` includes `school_id` so that
  the same user in two schools gets different roles (school membership rows in
  `school_memberships` remain the source of truth for ADR-002 membership checks).
- Use Spatie's `HasRoles` on `User`; scope helpers: `SchoolRole::forSchool($schoolId)`.
- Caching: Spatie's shared permission cache is **not** used for checks (ADR-006, amended 2026-12-23).

## 8. API enforcement pattern (middleware → policy → scope)

Route definition order is fixed:

```php
// routes/api.php — every /api/v1 route follows this shape
Route::middleware(['auth:sanctum', 'school.membership', 'feature:examinations'])
    ->prefix('v1')->group(function () {
        Route::get('/students/{student}/results', [ResultController::class, 'show'])
            ->middleware('permission:result.view.child'); // explicit, no wildcard routes
        Route::patch('/marks/{mark}', [MarksController::class, 'update'])
            ->middleware('permission:marks.entry')
            ->can('update', 'mark');                     // policy = record scope
    });
```

1. **`school.membership`** — resolves `school_id` from the authenticated user's membership;
   ignores/rejects any client-supplied tenant id unless membership matches (ADR-002).
   Attaches `request->school()`; injects tenant id into the audit context.
2. **`feature:<module>`** — checks the subscription feature flag (ADR-014); fails with
   `403 feature_not_in_plan`.
3. **`permission:<string>`** — Spatie `role_or_permission` middleware; fails 403 with a stable
   error code (`permission_denied`) and **no** information about which role would be needed.
4. **Policy (`can`)** — record-level: class-teacher, parent-child, self, R-CONF exclusions.

```php
// app/Policies/AttendancePolicy.php
public function update(User $user, AttendanceRecord $record): bool
{
    if (! $user->can('attendance.mark')) return false;          // gate 3
    if ($user->hasPermissionTo('attendance.mark')) {            // unscoped grant (admin)
        return $record->school_id === $user->school_id;         // gate 1 (tenant)
    }
    return TeacherAllocation::covers($user, $record->class_section_id); // R-CT
}
```

Query scope (final gate, also the default for list endpoints):

```php
// always in controllers/queries — never trust id from request alone
$query = AttendanceRecord::query()->forSchool($request->school()->id)
    ->when($user->hasRole('class_teacher'), fn ($q) => $q->forTeacherClasses($user))
    ->when($user->hasRole('parent_guardian'), fn ($q) => $q->forAuthorisedChildren($user));
```

**Rules:** controllers stay thin; any Service/Action touching money or records re-checks the
permission (defence in depth for queued jobs — jobs re-derive tenant + permission context,
ADR-008); exports/PDF/signed-URL endpoints go through the same policy as their source record
(ADR-009); no endpoint may rely on hiding a button in the UI.

## 9. Denial-by-default & bypass attempts to test

**Denial-by-default rules**
- Routes with no `permission:` middleware fail an architectural (Pest) test — CI is red.
- `Gate::before` returns `false` for all users except platform role holders; there is no
  superuser wildcard inside tenant routes.
- Unknown permission strings in a role grant are rejected at write time (allow-list against
  the catalogue).
- 403 responses return `{error: {code, message}}` only — never role names, permission lists,
  or row data. Record-scope misses return **404** (no existence oracle).
- Client-supplied `school_id`, `role`, `permissions` in payloads are stripped (not in
  `$fillable` / validated out).

**Bypass attempts to test (extend in TESTING_STRATEGY.md)**

| # | Attempt | Expected defence |
|---|---|---|
| B1 | IDOR: swap `{id}` to another school's student | `SchoolScope` + policy ⇒ 404 |
| B2 | Pass `?school_id=other` in query/body | Ignored; membership-derived id wins |
| B3 | Add `role=school_admin` to profile-update payload | Field not mass-assignable; 422 |
| B4 | Parent requests non-linked child (`student_id` param) | R-PC filter ⇒ 404 |
| B5 | Student requests another student's result | R-SELF ⇒ 404 |
| B6 | Class teacher marks attendance for unassigned class | R-CT policy ⇒ 403/404 |
| B7 | HR calls `PATCH /marks/{id}` | No `marks.*` in role ⇒ 403; architectural test |
| B8 | Accountant downloads payslip of an employee | No `payslip.*` ⇒ 403 |
| B9 | Teacher hits export endpoint bypassing UI filter | Export uses same policy + scope |
| B10 | Direct MinIO/S3 path guess for a document | Private ACL + policy-checked signed URL |
| B11 | Expired support grant replay | `SupportGrant` expiry check ⇒ 403 + audit row |
| B12 | Webhook/queue payload with forged school id | Job re-derives tenant; signature verified (ADR-007) |
| B13 | Starter-plan school calling `payroll.*` | `feature:` middleware ⇒ 403 `feature_not_in_plan` |
| B14 | Stale permission cache after role revocation | Cache flush on write + logout-all |
| B15 | Bulk Excel import rows referencing foreign school ids | Row-level tenant validation; whole file rejected |
| B16 | Wildcard route (`/{entity}/{id}`) missing permission | Architectural test fails CI |

---

Related: docs/PRODUCT_REQUIREMENTS.md §3.2, docs/DECISIONS.md ADR-006/002/011/014,
docs/SECURITY_POLICY.md (controls), docs/TESTING_STRATEGY.md (test suites).
