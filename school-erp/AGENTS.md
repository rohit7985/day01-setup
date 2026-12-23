# AGENTS.md — Working Agreement for This Repository

**Purpose:** how humans and AI agents must work in `school-erp/` so the codebase stays consistent,
safe, and honest. Read this before touching anything. Companion: `README.md` (what this is),
`docs/DEVELOPMENT_ROADMAP.md` (what phase we're in), `docs/DECISIONS.md` (why it's built this way).

---

## 1. Phase gate (currently: Phase 1 — foundation, built and awaiting approval)

- **No Phase 2 work** (academics, students, admissions, attendance) until the owner approves Phase 1.
  Fixes and improvements to Phase 1 are welcome.
- **No remote pushes, no force-push, no file deletions, no history rewrites** without explicit
  approval.
- Planning-document edits are welcome: keep cross-references intact (see §5).
- **Never claim tests passed, coverage met, or a flow "works" unless you actually ran it.**
  "Not executed" is a valid and preferred status. Last results: `docs/PROGRESS.md` §1.

---

## 2. Ground rules (always)

1. **Read before writing.** Find the governing doc for your change (table in §4) and match its
   structure, naming, and tone.
2. **Small, reviewable changes.** One concern per change; update the docs that change with it.
3. **Evidence over assertion.** Research claims carry a source URL and a tag
   (`[VERIFIED - url]`, `[SECONDARY - url]`, `[VENDOR-CLAIM]`, `[ASSUMPTION/UNVERIFIED]`).
4. **No invented facts** — no made-up prices, ratings, statutes, deadlines, or customer quotes.
5. **No compliance claims.** Never write "DPDP-compliant", "fully compliant", "government
   approved". State requirements; counsel decides compliance.
6. **Honest gaps.** If a source was unreachable or a question is open, say so and log it in
   `docs/PROGRESS.md` §5 / `docs/DECISIONS.md` open questions.

---

## 3. Non-negotiable engineering invariants (from ADRs — violations are bugs)

| Invariant | Rule | ADR |
|---|---|---|
| Tenancy | Tenant context is **server-derived**; never trust a client-supplied `school_id`; every tenant model uses `BelongsToSchool` | 002 |
| Money | `DECIMAL(12,2)` only — **no floats**; no `type="number"` money inputs; Indian digit grouping on display | 007 |
| Payment truth | Success only from a **signed, idempotent webhook**; client redirects never write money state | 007 |
| No silent financial deletes | Refund/void/reversal rows instead; receipts/payslips/runs immutable after commit | 007 |
| Statutory rules | **No hardcoded rates** — effective-dated, tenant-configurable `payroll_rules` with a source note | 007 |
| Authorization | Deny by default; permission checks server-side; UI hiding is never the control | 006, 011 |
| Audit | Privileged/financial actions write append-only `audit_logs`; no update/delete API | 011 |
| Privacy | No Aadhaar/biometrics by default; no tracking/ads on children; new data classes update `PRIVACY_REQUIREMENTS.md` §2 **first** | 011 |
| i18n | No hardcoded user-facing strings; `en` + `hi` catalogs; `Asia/Kolkata`; INR | 010 |
| State machines | Transitions live in Action classes only, exactly as in `DATABASE_DESIGN.md` §8 / `WORKFLOWS.md` | — |
| Government integrations | Exports (CSV/XLSX/PDF) only — never claim an official API integration | 015 |

---

## 4. Change → which docs must move together

| You change… | Also update… |
|---|---|
| A decision (stack, pattern, scope) | `docs/DECISIONS.md` (new/updated ADR) + `docs/SYSTEM_ARCHITECTURE.md` |
| A table/column/constraint | `docs/DATA_DICTIONARY.md` + `docs/ER_DIAGRAM.md` + (if new tables) `docs/DATABASE_DESIGN.md` §2/§5 |
| A new personal-data field | `docs/PRIVACY_REQUIREMENTS.md` §2 (inventory) **before** the migration |
| A business flow/state | `docs/WORKFLOWS.md` + `DATABASE_DESIGN.md` §8 |
| An endpoint | `docs/API_DOCUMENTATION.md` + generated OpenAPI (CI drift check) |
| A permission/role | `docs/USER_ROLES_PERMISSIONS.md` |
| A requirement/FR | `docs/PRODUCT_REQUIREMENTS.md` + `docs/SRS.md` + `docs/USER_STORIES.md` |
| A security control | `docs/SECURITY_POLICY.md` (+ its SEC register) |
| Phase/scope/timing | `docs/DEVELOPMENT_ROADMAP.md` + `docs/PROGRESS.md` |
| Anything shipped/tested | `docs/PROGRESS.md` (status + change log) |

A change is incomplete while any of these are stale. Definition of done for schema changes is
spelled out in `docs/DATA_DICTIONARY.md` §16.

---

## 5. Documentation style

- Markdown, `#`-prefixed headings, tables over prose for lists, examples over abstraction.
- English; user-facing copy also in Hindi (developers write English keys/strings; native review
  happens before GA).
- IDs are stable: `FR-*`, `NFR-*`, `US-*`, `W*`, `SEC-*`, `PRV-*`, `ADR-*`, `R*` (risks) — never
  renumber; deprecate instead.
- Dates are `YYYY-MM-DD`; research dates record **when the source was fetched**.
- Cross-link with relative paths (`docs/…`), and keep `README.md`'s doc map accurate.

---

## 6. Engineering conventions (from Phase 1 on)

- **Structure:** modular monolith in `backend/app/Domain/<Module>` per `SYSTEM_ARCHITECTURE.md` §3 — thin controllers, Actions for
  logic/transitions, Queries for reads, Policies for authz, FormRequests for validation,
  Resources for JSON shape.
- **Commands:** see `Makefile`. After changing an endpoint run `make openapi` and commit the result.
- **Never** run `migrate:fresh`, or the browser tests, against a database you want to keep.
- **Tests:** Pest; every FR gets tests at the layer named in `TESTING_STRATEGY.md` §2; the tenant
  isolation suite and architecture tests must stay green; bug fixes ship with a regression test.
- **Migrations:** reversible (`down()` implemented), expand→migrate→contract on hot tables.
- **Commits:** imperative subject, scope prefix (`feat(fees):`, `fix(payroll):`, `docs(api):`),
  body explains *why*; reference FR/ADR ids.
- **Secrets:** env/secret manager only — never committed (gitleaks runs in CI).
- **Performance:** paginated lists, eager loading, payload budgets (`NFR-2/3`), no N+1.
- **i18n/a11y:** lint-enforced (no hardcoded strings; axe-clean key pages).

---

## 7. Safety checklist before finishing any task

- [ ] Governing docs read; docs in §4 updated in the same change
- [ ] No tenant leak possible (scope applied; isolation test considered)
- [ ] No float money; no silent financial delete; no hardcoded statutory rate
- [ ] Permission checked server-side for anything new
- [ ] New personal data inventoried in `PRIVACY_REQUIREMENTS.md` §2
- [ ] Tests written and **actually executed** — or status honestly reported as not run
- [ ] Claims sourced/tagged; no compliance language; no invented facts
- [ ] Nothing pushed/deleted without approval; Phase gate respected

---

## 8. Reporting

End every non-trivial task with: what changed (file paths), what was verified (commands + results),
what was **not** verified, and what remains open (with the doc where it's logged). When blocked,
record it in `docs/PROGRESS.md` §5 rather than guessing.
