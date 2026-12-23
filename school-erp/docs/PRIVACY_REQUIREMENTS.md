# Privacy Requirements — School ERP & HRMS

**Version:** 0.2 · Updated: 2026-12-23 · Status: **draft for review**
Related: `PRODUCT_REQUIREMENTS.md` (NFR-9), `SECURITY_POLICY.md`, `DECISIONS.md` (ADR-011, ADR-012), `docs/research/_parts/DPDP.md`, `docs/research/REGULATORY_RAW.md` §A.

> **This document is a product/engineering requirements spec, not legal advice, and it makes no
> claim that the product, its customers, or its operator is "DPDP-compliant".** Every statutory
> statement below is tagged with its evidence level. A qualified Indian data-protection lawyer
> must review this document and the consent notice text before GA (open item in `DECISIONS.md`).

---

## 1. Roles and scope

| Party | Role under DPDP vocabulary | Consequence |
|---|---|---|
| The **school** (tenant) | **Data Fiduciary** for students, parents, guardians, employees, job applicants | Determines purpose; owns consent; answers data-principal requests |
| **Our platform** (operator) | **Data Processor** on the school's written instructions | No secondary use of school data; no processing beyond documented instructions; must help the school meet its duties |
| **Parents/students/staff** | **Data Principals** | Hold the rights in §4 |
| Sub-processors (hosting, email/SMS/WhatsApp, payment gateway, error tracking, export storage) | Sub-processors | Disclosed, listed in §7, contracted, minimised |

**Scope:** all personal data processed by the product — students, guardians, employees/candidates, users, visitors, and platform-level account data. **Out of scope:** data the school keeps entirely outside the product.

### Evidence for the role assignment
`[VERIFIED - DPDP Act ss.2, 7, 8, 10, 12; commencement G.S.R. 843(E) 13-11-2025 — see research/_parts/DPDP.md]`. The processor/fiduciary split is an **engineering interpretation** of those sections `[ASSUMPTION/UNVERIFIED — requires counsel review]`.

---

## 2. Data inventory (what we process, and why)

| # | Data class | Examples | Source | Sensitivity | Default retention |
|---|---|---|---|---|---|
| D1 | Student identity & profile | Name, DOB, gender, parents' names, address, PIN, mobile, email, blood group, photo | School entry / admission form | High (child data) | Life of enrollment + school-configured export window |
| D2 | Student category flags | Social category, BPL/EWS, CWSN + impairment, minority, mother tongue, RTE-12C flag, Aadhaar *(disabled by default)* | School entry | **Special/high** | Same as D1; Aadhaar = not collected by default (§3.1) |
| D3 | Academic records | Enrollments, attendance, marks, grades, report cards, discipline/behaviour notes | System-generated | High | Life of enrollment (immutable history) |
| D4 | Fee & payment data | Invoices, receipts, allocations, gateway reference ids, amounts | System + Razorpay | High (financial) | Statutory/accounting window — school-configurable, default 8 years `[ASSUMPTION]` |
| D5 | Employee & HR data | Employee profile, employment history, salary structure, payslips, leave, appraisal, exit | School entry | High | Employment + statutory window |
| D6 | Payroll computation | Component-wise amounts, statutory contributions, `computation` JSON snapshots | System | **Highly sensitive** | Employment + statutory window; access = HR/payroll roles only |
| D7 | Candidate data | CV, interview notes, scores | Applicant/school | High | 12 months from last activity, then delete `[ASSUMPTION — configurable]` |
| D8 | Communication content | Announcements, conversations, message bodies, attachments | Users | High | 24 months rolling (configurable) |
| D9 | Auth & audit data | Email/phone, password hash, tokens, IP, user agent, `audit_logs` rows | System | Medium | Token lifetime + 12 months; audit log 12–24 months (see §6) |
| D10 | Platform account data | Platform admin identity, subscription/payment for the school | School/owner | Medium | Account life + 12 months |
| D11 | Device/telemetry | Error reports (stack traces), performance timings | System | Low–medium (may embed PII accidentally) | 30 days rolling; **PII scrubbing mandatory** (§5.4) |

**In the database since Phase 1:** D9 — name, email, phone (optional), password hash, two-step secret (encrypted),
last sign-in time and IP, session device and IP, audit rows. D10 — school contact details, principal's name and
phone (optional), and for invitations the invited person's name, email and phone. Automatic deletion of old audit rows and invitations is **not** built (§5.1).

**In the database since Phase 2:** D1 — students: name, date of birth, gender, blood group (optional), photo
(only with consent), mobile, email, address, previous school, admission number, dates of joining and leaving.
Guardians: name, mobile, email, relation. Admission enquiries and applications: the same fields, before a child
joins. Uploaded documents and Excel import files (the import file is deleted once processed, or after one day).
D3 — enrolments and daily attendance. Consent records (§3.2).
**Deliberately not collected yet:** every D2 field, guardian occupation and income. They have no use until the
UDISE+ export exists; the columns arrive with it. There is no Aadhaar column at all.

Nothing else may be collected. New data classes require an update to this table **before** the migration that adds the columns (enforced in review: "privacy inventory check").

---

## 3. Collection rules (privacy by design)

### 3.1 What we refuse to collect
1. **No Aadhaar numbers by default.** The UDISE+ DCF lists Aadhaar as a field but states it is **non-mandatory** `[VERIFIED - MoE UDISE DCF 2025-26, §3.3.9 note, REGULATORY_RAW §B]`. Our schema supports it only behind a per-tenant setting that is **off**, shows an explicit warning, restricts read access to a named role, **excludes it from exports, logs, search indexes and audit payloads**, and supports erasure. Product default = never shown in the admission form.
2. **No biometrics, no facial recognition, no photo-based attendance.** (Also a PRD non-goal.) Incumbents market face recognition (Edunext `[VENDOR-CLAIM]`); we do not.
3. **No behavioural tracking or targeted advertising directed at children.** `[VERIFIED - DPDP Act s.13, research/_parts/DPDP.md]` → no ad SDKs, no marketing pixels on student/parent surfaces, no cross-site profiling, ever.
4. **No health data beyond** blood group and CWSN/impairment flag needed for UDISE and duty-of-care. No medical records.
5. **No third-party analytics on PII.** Aggregated, non-identifying product analytics only, opt-out for tenants.

### 3.2 Lawful basis & consent capture
- The **school** captures guardian consent for students (and for children's data) through a consent artefact stored per student: `granted_at`, `version` of the notice text, `purposes[]`, `withdrawn_at`. `[VERIFIED - DPDP Act ss.6–7]`
- Consent must be **freely given, specific, clear, unconditional, informed, and an unambiguous affirmative action** — so: unticked-by-default checkboxes, no bundling with admission, one purpose per checkbox, Hindi + English notice (NFR-7).
- **Built in Phase 2** (`consent_records`): one row per student and purpose, with the guardian who agreed, who
  recorded it, the notice version, and the dates given and withdrawn. Purposes: `school_record`, `photo`, `messages`,
  `publicity`. A photo can be stored only while `photo` is active; withdrawing it deletes the photo. The school
  records what the guardian said; guardians doing it themselves comes with the portal (Phase 6).
  `[ASSUMPTION — the notice text and the purposes need review by counsel (Q3)]`
- **Notice text** is versioned; consent records point at the exact version so a later notice change never rewrites history.
- Withdrawal must be as easy as giving consent (a self-serve action in the parent/student portal) → sets `withdrawn_at`, raises a processing-restriction flag, and starts the §4.3 workflow.
- Platform-level processing instructions (as processor) are recorded in the school's subscription terms.

### 3.3 Purpose limitation
Each collection point declares its purpose in code (`purpose` enum on the field/form definition). A purpose not listed in §2 is a spec change, not a code change. Marketing use of school data is prohibited (§3.1.3).

### 3.4 Data minimisation & quality
- Forms show only fields relevant to the school's board/UDISE config (a UP Board primary school should not see stream selectors).
- Address/free-text fields are validated; users can correct their own profile data (§4.2).
- Bulk import shows a preview with row-level validation before commit (also fixes the "CSV friction" complaint — `MARKET_RESEARCH.md` §2.5).

---

## 4. Data-principal rights (product features)

| Right | Product capability | Notes |
|---|---|---|
| **4.1 Access** | Self-serve export (student/guardian sees their own record; staff sees per permission) + "export my school's data" for the school owner (CSV/JSON) | Portability is a differentiator — no incumbent publishes export terms `[ASSUMPTION/UNVERIFIED]` |
| **4.2 Correction** | Inline edit of self-service fields; correction request → approver → write, with `audit_logs` before/after (NFR-11) | Academic/marks corrections follow `result_corrections`, never silent overwrite |
| **4.3 Erasure** | School-initiated erasure request workflow: classify record (§5), execute delete **or** anonymize, write an erasure certificate | Financial/payroll rows are **anonymized, not deleted**, where law/audit requires retention |
| **4.4 Grievance** | In-app grievance ticket to the school + platform-level escalation; SLA clock; all in `support_tickets` with audit | School is first responder; platform escalates |
| **4.5 Consent management** | View current consents, withdraw, re-grant; guardian manages child consents | Withdrawal ≠ deletion; triggers restriction + notice to the school |

**Service levels `[ASSUMPTION — to be confirmed by counsel]`:** requests acknowledged in ≤ 7 days, fulfilled in ≤ 30 days; the UI shows the deadline and counts it down. If the statute prescribes different timelines, the config value changes — the workflow does not.

---

## 5. Retention, deletion and anonymization

### 5.1 Retention schedule (defaults; per-tenant configurable where marked)
| Data | Default | Action at expiry |
|---|---|---|
| Admission enquiries not enrolled | 12 months | Delete (soft-delete only for a 30-day undo window) |
| Candidate data | 12 months | Delete |
| Communication messages | 24 months | Delete |
| Attendance/academic history | Life of enrollment | Retain (school's record) |
| Fee/payroll/financial | 8 years `[ASSUMPTION]` | Anonymize personal identifiers, keep amounts & references |
| Audit logs | 24 months | Retain (security requirement) |
| Telemetry/errors | 30 days | Delete |
| Backups | 35 days rolling | Age out naturally; erasure does **not** rewrite backups — documented in §5.3 |

### 5.2 Erasure decision matrix (per record class)
**DELETE** = rows with no statutory/audit value (enquiry, candidate, message, telemetry, draft documents).
**ANONYMIZE** = financial, payroll, attendance and published-result rows: replace identifiers with a salted one-way token (`person_ref`), keep amounts and dates. Reversibility is deliberately impossible.
**RESTRICT** = when consent is withdrawn but retention still applies: freeze the row, hide it from all screens except the approver's, keep it in the audit chain.

### 5.3 Backups & "erasure" honesty
Erasure is applied to live data immediately. Backups age out on the schedule in §5.1; **we state this honestly in the notice** rather than claiming immediate global deletion. Restoring a backup older than an erasure request re-runs the erasure job against restored rows (runbook in `DEPLOYMENT_GUIDE.md`).

### 5.4 Log & export hygiene
- Logs never contain names, addresses, phone numbers, amounts tied to a person, or tokens. Structured logging with a redaction layer; tested (`TESTING_STRATEGY.md` §2 privacy cases).
- Exports carry a header with tenant id, row count, purpose, actor and timestamp; large exports run as jobs into private storage with short-lived signed URLs (ADR-009).
- Screenshots/PDFs of payslips and reports exclude unrelated PII (no full-table dumps).

---

## 6. Security controls that are privacy controls
(Details, owners and control IDs live in `SECURITY_POLICY.md`; listed here because they *are* privacy requirements.)
1. Tenant isolation: server-derived `school_id`, never client-supplied (ADR-002) — a cross-tenant read is a privacy breach by construction.
2. Encryption in transit (TLS 1.2+) and at rest (disk/volume encryption + encrypted backups).
3. Encryption of the most sensitive columns at rest where feasible (payroll computation, identity documents) — `[ASSUMPTION]` feasibility reviewed in Phase 1.
4. Access control: least privilege, role-based (Spatie) + record-level rules R-CT/R-PC/R-SELF/R-CONF (`USER_ROLES_PERMISSIONS.md` §6).
5. MFA for platform admins and school owners (required at GA for platform admins; optional-but-promoted for schools).
6. Session hygiene: short-lived Sanctum tokens, revocation on password change/role change, device list.
7. Audit: every privileged/financial action with actor, IP, before/after (NFR-11) — audit rows themselves are PII and covered by §6 retention.
8. Penetration test before GA and annually; findings tracked to closure (`SECURITY_POLICY.md` §8).

---

## 7. Sub-processors & transfers
| Function | Data shared | Notes |
|---|---|---|
| Cloud hosting (India region preferred) | All data at rest | `[ASSUMPTION]` region pinned to India; confirm in Phase 1 |
| Razorpay (payments) | Amount, order id, gateway reference, school | No card data touches our servers (ADR-007: gateway confirmation only) |
| Email/SMS/WhatsApp providers | Recipient address/number + message body | Template-level PII minimisation; no bulk PII in URL query strings |
| Error tracking | Stack traces with scrubbing (§5.4) | PII scrubbing is a release gate |
| Backup storage | Encrypted dumps | Same region as primary |

Requirements: written processor terms, documented sub-processor list published to tenants, **advance notice of changes**, no sub-processor used for advertising, and a right for schools to object. `[ASSUMPTION/UNVERIFIED — contract templates pending counsel]`
**Cross-border transfer:** default posture is **no international transfer of personal data**; any exception requires an ADR + tenant notice.

---

## 8. Children's data (the highest-risk class)
1. Parent/guardian consent artefact required before the student record becomes active (§3.2).
2. Student self-access (R-SELF) is **age-gated and read-only**: no messaging to unknown recipients, no profile discovery/search of other students, no ability to post publicly.
3. No tracking, profiling, or advertising to children `[VERIFIED - DPDP Act s.13]`.
4. Student photos are optional, never used for recognition, excluded from any public gallery by default.
5. Communication between staff and students is mediated by the school's moderation settings (Phase 6) — no direct unmonitored channels.

---

## 9. Breach response (privacy side)
| Step | Owner | Timing |
|---|---|---|
| Detect & contain (revoke tokens, isolate tenant, preserve logs) | On-call (platform) | Immediately, ≤ 1 h |
| Assess scope: which tenants, which data classes, how many principals | Security lead | ≤ 24 h `[ASSUMPTION]` |
| Notify affected schools (as fiduciaries) with facts + mitigations | Platform | Without undue delay `[VERIFIED - DPDP Act s.8(6) requires notification to the Board and each affected Data Principal; exact mechanics per Rules 2025 — research/_parts/DPDP.md]` |
| Support school → Data Principal + Board notifications | Platform | Per applicable timeline; we supply the data and templates |
| Post-mortem + control fixes | Engineering | ≤ 7 days |

A full incident runbook lives in `DEPLOYMENT_GUIDE.md` §Incident Response; the *privacy obligations* are specified here.

---

## 10. Requirements register (testable IDs)

| ID | Requirement | Verify in |
|---|---|---|
| PRV-1 | No Aadhaar/biometric collection paths exist unless the tenant setting is explicitly enabled, and enabled fields are excluded from exports/logs/audit | Pest feature test + arch test |
| PRV-2 | Consent artefact (versioned) exists for every active child student; absence blocks parent-portal features | Feature test |
| PRV-3 | Consent withdrawal sets restriction within one request and hides data from all non-approver screens | Feature test |
| PRV-4 | Erasure workflow produces delete/anonymize per §5.2 and emits an erasure certificate row | Feature test |
| PRV-5 | Financial/payroll rows are never physically deleted by erasure | Feature test (negative) |
| PRV-6 | Logs and error reports contain no PII fields (automated scrubbing test with canary values) | Unit + integration |
| PRV-7 | Cross-tenant read attempts return 403/404, never data (PRD isolation suite) | Tenant isolation suite |
| PRV-8 | Export jobs are tenant-scoped, expire, and require permission `*.export` | Feature test |
| PRV-9 | Notice text versioned; consent rows reference a stored version | Migration + feature test |
| PRV-10 | Retention jobs delete/anonymize on schedule with a dry-run mode and metrics | Scheduled-job test |
| PRV-11 | Audit logs are append-only (no update/delete path) | Arch test |
| PRV-12 | No ad/analytics tracker on student/parent routes (static check on bundle) | Frontend test |

---

## 11. Open items (block GA)
1. Counsel review of this document, the consent notice, and the processor terms (`DECISIONS.md` open question).
2. Confirm DPDP Rules 2025 notification timelines for breach/erasure — replace §4/§9 `[ASSUMPTION]` markers.
3. Decide hosting region and confirm India residency.
4. Confirm retention defaults (§5.1) against any sector/accounting requirements the schools cite.
5. UP-specific consent language in Hindi — native review (PRD §8).
