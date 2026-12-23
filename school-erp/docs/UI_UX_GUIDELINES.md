# UI/UX Guidelines — School ERP & HRMS

**Version:** 0.2 · Updated: 2026-12-23 · Status: **draft for review**
Related: `PRODUCT_REQUIREMENTS.md` (NFR-3, NFR-6, NFR-7), `USER_STORIES.md` (jobs to be done), `SYSTEM_ARCHITECTURE.md` §6 (frontend stack), `DECISIONS.md` (ADR-004, ADR-010), `MARKET_RESEARCH.md` §2.3 (incumbent UI complaints we must not repeat).

> **Market evidence driving these rules:** the most repeated complaints about incumbents are
> *"complex/dated UI"*, *"slow/unstable"*, *"hard implementation"*, and *"support is slow"*
> (`MARKET_RESEARCH.md` §2.3). Our design target: **a new office assistant learns the core flows in
> one sitting** (cf. Campus 365's "10 minutes" claim), on a low-end Android over 3G.

---

## 1. Design principles

1. **Task-first, not module-first.** Screens are organised around the user's job ("mark attendance", "collect fee"), not around our database.
2. **Three-click rule for daily tasks** from the role's dashboard.
3. **Defaults over blanks.** Every form opens with sensible defaults pre-selected (today's date, current class, all-present).
4. **Never make the user re-type what we already know** (student name auto-filled from id, amounts computed and shown for confirmation).
5. **Say what happened.** Every mutation gives immediate, specific feedback — success names the object ("Receipt RCPT-2026-000912 issued"), failure names the fix.
6. **No dead ends.** Empty, loading, error, offline and permission-denied states all offer a next action.
7. **Quiet density.** Schools run on information-heavy tables; use whitespace, grouping and progressive disclosure instead of giant cards.
8. **Accessible by default** (NFR-6): if it isn't keyboard-operable and screen-reader-labelled, it isn't done.
9. **Two languages from day one** (NFR-7): English + Hindi, no hardcoded strings.
10. **Money is sacred.** Amounts are never truncated, rounded silently, or shown without currency context.

---

## 2. Information architecture & navigation

### 2.1 Role-based navigation (only permitted modules appear)
```
Dashboard  ─ every role, personalised to role + today's actions
Academics  (sessions, classes, sections, subjects, calendar)      [Phase: MVP]
Admissions (enquiries, applications, import)                      [MVP]
Students  (list, profile, documents, TC)                          [MVP]
Attendance (student, employee, reports)                           [MVP]
Leave      (requests, balances, types)                            [MVP]
Payroll    (components, structures, rules, runs, payslips)        [MVP · Professional+]
Fees       (structures, invoices, payments, receipts, reports)   [MVP]
Exams · Timetable · Homework                                      [Phase 5]
Portals (parent/student) · Communication · Documents              [Phase 6]
Transport · Library · Inventory · Front office                    [Phase 7]
Reports & Analytics   |   Settings (school, roles, notifications) |   Audit
Platform (schools, plans, support, health)                        [platform admin only]
```
- Navigation is **server-driven by permissions** (mirrors `USER_ROLES_PERMISSIONS.md`) — a teacher never sees a Payroll item; UI hiding is convenience only (SEC-Z-6).
- Subscription tier gates show an explanatory "available in Professional" row, not a broken link (ADR-014).

### 2.2 Screen anatomy
```
┌ Sidebar (collapsible; tenant logo + name; section links) ─────────────┐
│ ┌ Breadcrumb ────────────────────────────── [primary action button] ┐ │
│ │ Page title + one-line purpose statement                            │ │
│ │ Filters/chips row (persisted in URL query — shareable, back-able) │ │
│ ├────────────────────────────────────────────────────────────────────┤ │
│ │ Table / form / detail view                                        │ │
│ ├────────────────────────────────────────────────────────────────────┤ │
│ │ Pagination + row count + export button (if permitted)             │ │
│ └────────────────────────────────────────────────────────────────────┘ │
└───────────────────────────────────────────────────────────────────────┘
```
- **URL = state.** Filters, sort, page and selected tab live in the query string (browser back works; support can deep-link).
- Primary action appears **once** per page, top-right, verb-labelled ("Mark attendance", "Collect fee").

---

## 3. Layout, density & responsiveness

| Breakpoint | Layout |
|---|---|
| ≥1280px | Fixed sidebar + content; tables full width |
| 768–1279px | Collapsible sidebar (icons); tables scroll horizontally with sticky first column |
| <768px | Top bar + drawer nav; tables become **card lists** (key fields only, tap for detail); forms single-column |

- **Target device reality:** staff use mid/low-end Android + desktops; parents are mobile-first (NFR-3: first meaningful content < 3 s on 3G).
- **Data tables are the workhorse** (attendance, invoices, payroll): sticky header, column visibility toggle, saved filters, keyboard row navigation, bulk-select with a persistent action bar, CSV export.
- Touch targets ≥ 44×44 px; body text ≥ 14 px; contrast ≥ 4.5:1 (AA).
- **No layout shifts:** skeletons reserve space; images/avatars have fixed dimensions.

---

## 4. Components (shadcn/ui + Tailwind 4 tokens)

**Base set:** Button (variants: primary/secondary/ghost/destructive; sizes sm/default/lg), Input, Textarea, Select, Combobox, DatePicker, Checkbox, Radio/Switch, Table, Badge/StatusPill, Card, Tabs, Dialog, Sheet, Drawer, DropdownMenu, Tooltip, Toast, Alert, Skeleton, EmptyState, Pagination, Breadcrumb, CommandPalette (⌘K search), FileDrop, Stepper (wizards), StatTile.

**Domain components (built once, reused everywhere):**
| Component | Used by | Rules |
|---|---|---|
| `StudentPicker` | fees, attendance, transport | server-side search, shows class/section to disambiguate, keyboard-selectable |
| `StatusPill` | every state machine | one canonical colour per state across the app (below) |
| `MoneyInput` / `MoneyDisplay` | fees, payroll, finance | 2 decimals, `₹` with Indian digit grouping (`en-IN`), never a plain `type=number` |
| `DateRangePicker` | all reports | presets (This month, This session), Asia/Kolkata |
| `PermissionGate` | everywhere | wraps actions; mirrors server permission (never the only control) |
| `ConfirmDialog` | all destructive/financial actions | states the consequence and the object name; type-to-confirm above ₹50,000 |
| `AuditTrail` | student, employee, invoice, payroll | chronological before/after list |
| `DiffPreview` | promotion, bulk edit, corrections | shows what changes **before** commit (W2/W7 pattern) |
| `AsyncSelect` | any FK picker | pagination, search-as-you-type, empty/loading states |

**State colours (semantic, tested for contrast):** draft `neutral` · pending/awaiting `amber` · active/approved/paid `green` · overdue/failed `red` · void/cancelled `slate`. Colours never carry meaning alone — always paired with text.

---

## 5. Forms (RHF + Zod)

1. **Schema = source of truth:** Zod schema drives both client validation and server rules; mismatches are a bug (contract tested).
2. **Validation timing:** on blur + on submit (never error-spam while typing); first invalid field is focused on submit with an error summary at top (a11y). Exception: sign-in and forgotten-password screens validate on submit only, because an error appearing on blur moves the link the person is about to click.
3. **Server errors** map into fields (`errors` map from the problem+json response) and preserve entered values.
4. **Long flows are wizards** (setup, admission, payroll run) with a visible step indicator, saved draft, and resume (US-PR-1).
5. **Destructive/irreversible = explicit:** buttons labelled with the verb ("Void invoice", not "OK"); confirmation names the object.
6. **Money fields:** accept `1234.5`, display `₹1,234.50`; reject >2 decimals with a clear message; show computed totals live (invoice sum, net pay) before submit.
7. **Disabled ≠ hidden:** a permission-blocked control is hidden; a plan-gated feature shows an explanatory lock state with an upgrade path.
8. **Autosave** for drafts (enquiry, announcement) with a subtle "Saved 12:04" indicator; never autosave financial postings.

---

## 6. Status, loading, error, empty, offline

| State | Rule |
|---|---|
| **Loading** | Skeleton matching final layout; >800 ms → spinner + "Still working…"; no blank screens |
| **Empty** | Explains *why* it's empty + one primary action ("No invoices yet — generate from a fee structure") |
| **Error** | Plain language, human next step, `correlation_id` in a copyable details block; **never** a stack trace or raw code |
| **Permission denied** | "You don't have permission to view payroll. Ask a school admin to grant the Payroll role." — never a blank 403 page |
| **Plan gated** | Lock state naming the tier + "Upgrade" link (owner only) |
| **Offline / low bandwidth** | Detect `navigator.onLine`; show a banner; retry safe GETs; queue is reserved for Phase 7 attendance sync; never lose typed form data on a failed submit (persist draft) |
| **Optimistic UI** | Allowed for toggles/notes; **never** for money, approvals, or anything audited |
| **Long jobs** | Toast → persistent job centre (imports, exports, payroll preview) with progress and download when done |

---

## 7. Accessibility (WCAG 2.2 AA — NFR-6, tested in E2E)

- Full keyboard operability: logical tab order, visible focus ring (2px, contrast-checked), Escape closes overlays, focus trapped in dialogs and restored on close.
- Semantic HTML first; ARIA only where needed; every input has a visible `<label>` (placeholder is not a label).
- Live regions for async results (`aria-live="polite"` for toasts, `assertive` for blocking errors).
- Tables: proper `<th scope>`; icon-only buttons carry `aria-label`; charts carry a text summary/table fallback.
- Motion: respect `prefers-reduced-motion`; no autoplaying carousels (none exist).
- Errors: linked to inputs (`aria-describedby`), not colour-only.
- **Test:** axe-core scan in CI on key pages + Playwright keyboard walkthroughs for the daily flows (attendance, fee collection, leave approval).

---

## 8. Internationalisation (en + hi — ADR-010, NFR-7)

- **No hardcoded user-facing strings** — ESLint rule fails the build; all copy in `en.json` / `hi.json`.
- Layout tolerates Hindi's longer strings (no fixed-width buttons; test the longest string per component).
- Dates: locale format (`19 Dec 2026` / `19 दिस॰ 2026` — final Hindi month abbreviations reviewed by a native speaker, PRD §8); numbers: `en-IN` grouping (`1,23,456.78`); currency always `₹`.
- Bilingual documents (receipts, TC, payslips) render in the school's configured language with an optional dual-language template.
- Missing translation = **S3 bug** (`TESTING_STRATEGY.md` §8) and is flagged in CI by a completeness check.

---

## 9. Roles' "first screen" spec (dashboard)

| Role | Above the fold |
|---|---|
| Principal/Owner | Attendance % today · fees collected vs due this month · pending approvals (leave, admissions, payroll) · admissions pipeline · staff present |
| Admin/Office | Today's enquiries/applications needing action · tasks checklist · quick actions (new enquiry, collect fee) |
| Teacher | My sections · today's pending attendance · classes now/next · assignments due |
| HR/Payroll | Pending leave approvals · payroll run status for current month · expiring employee documents |
| Accountant | Overdue invoices · today's collections · unverified payments · reconciliation exceptions |
| Parent | Children switcher · attendance this month · fee dues + Pay button · latest announcement · report cards |
| Platform admin | Schools by status · trials ending · MRR · support queue (S1/S2 first) · system health |

Each dashboard tile links to the list view **with filters pre-applied**.

---

## 10. Print & documents (DomPDF)

- Print CSS: A4, 15 mm margins, school logo header, no nav/sidebar, black text, page-number footer with document number.
- Documents (receipt, TC, payslip, report card, bonafide) are **templates** with the school's branding (FR-TEN-2), bilingual option, and a `data_hash` line for integrity.
- Always offer "Download PDF" and "Print"; never rely on the browser's print of a web page for official documents.

---

## 11. Do / Don't

| Do | Don't |
|---|---|
| Label buttons with the verb ("Approve leave") | "Submit", "OK", "Proceed" |
| Show the object name in confirmations | "Are you sure?" with no context |
| Show money as `₹1,23,456.78` | `123456.78` or `1.2L` |
| Keep filters in the URL | Filter state lost on refresh |
| Explain denials and next steps | Blank 403/500 pages |
| One primary action per screen | Three competing primary buttons |
| Prefill from context (session, date, section) | Empty forms that assume the user knows our defaults |
| Skeleton then content | Spinner then layout jump |
| Consistent status colours + text | Colour-only status |
| Versioned bilingual copy | Hardcoded English strings |

---

## 12. Design workflow & assets

1. **Phase 0 (now):** this document + low-fidelity flows for the MVP screens (setup wizard, attendance, fee collection, payroll run, dashboards) — Penpot/low-fi sketches are acceptable; **no** visual design claims are made yet.
2. **Tokens:** brand colours per tenant (from `schools.primary_color/secondary_color`), neutral scale, spacing, radius, typography — defined once in Tailwind 4 theme variables.
3. **Accessibility + i18n are release gates**, not polish (see §7, §8).
4. **Usability check per MVP screen:** one non-developer can complete the flow unaided (tracked in `PROGRESS.md`).

---

## 13. Measurable UX targets
| Metric | Target | Source |
|---|---|---|
| First meaningful content (3G, low-end Android) | < 3 s | NFR-3, Lighthouse budget in CI |
| List endpoint p95 | < 500 ms | NFR-2 |
| Daily attendance marking (20-student section) | ≤ 2 min | US-TC-1 |
| Axe violations on key pages | 0 critical/serious | CI gate |
| Hindi string coverage (MVP) | 100% | NFR-7 |
| New-user task completion without help | ≥ 4 of 5 core tasks | usability check |
| App/store rating (when shipped) | tracked as a success metric | PRD §7 |
