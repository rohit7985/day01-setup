# Market Research — Indian School ERP & HRMS SaaS

**Version:** 0.1 (Phase 0) · **Research dates:** 2026-12-18 → 2026-12-19 · **Analyst:** Phase 0 research pass
**Evidence base:** `docs/research/COMPETITORS_RAW.md` (9 competitors, 24 sources), `docs/research/REGULATORY_RAW.md` (gazette/UDISE/EPFO/CBSE sources), `docs/research/_parts/DPDP.md` (DPDP Act + Rules), local dataset `school-research/Mariahu_Private_Schools_222161.xlsx`.
**Tagging convention:** every claim is `[VERIFIED - url]`, `[DIR-VERIFIED - url]` (reputable directory), `[SECONDARY - url]`, `[VENDOR-CLAIM]`, or `[ASSUMPTION/UNVERIFIED]`. No price, feature or review has been invented; no vendor's proprietary text has been copied.

---

## 1. Purpose & method

1. Establish whether an Indian private-school ERP + HRMS market exists, what it costs, and where incumbents are weak.
2. Identify the **beachhead segment** (Mariahu, Jaunpur, Uttar Pradesh — Classes 1–12 private schools) and validate it with local data.
3. Produce inputs for `PRODUCT_REQUIREMENTS.md` (scope/prioritisation), `DECISIONS.md` (pricing ADR, open questions) and `USER_STORIES.md` (persona pain).

**Method limits (stated up front):** search engines were largely CAPTCHA-walled during research (DuckDuckGo HTML/lite, Google, Yandex, Startpage, Mojeek, Brave, Ecosia — see COMPETITORS_RAW §0/§13). Evidence came from direct vendor sites, SoftwareSuggest directory pages, Google Play, and primary government PDFs. **No vendor was interviewed; no pricing was obtained by quote.** Anything requiring a sales call is marked `[ASSUMPTION/UNVERIFIED]`.

---

## 2. Competitive landscape (9 tracked competitors)

### 2.1 Summary table (all fetched 2026-12-18)

| Competitor | Vendor / HQ | Published pricing | Delivery | Directory rating (n) | Signal |
|---|---|---|---|---|---|
| **Fedena** | Foradian Technologies, Bengaluru | **₹50k / ₹75k / ₹1L + GST per year**; Enterprise = quote | Cloud + open-source edition | 4.5 (14) | Only fully published price list; strongest OSS angle |
| **Entab (CampusCare)** | Entab Infotech, New Delhi | Contact for quote | Cloud (CampusCare 10X) | 4.4 (8) | **Acquired by Nelnet (NYSE), effective 1 Oct 2026** `[VENDOR-CLAIM]` |
| **Teachmint** | Teachmint Technologies, Bengaluru | Contact for quote | Connected-classroom hardware + apps | 4.9 (94) | **Pivoted to Teachmint X digital boards / EduAI**; ERP no longer central |
| **MyClassboard** | MyClassboard Educational Solutions, Hyderabad | Contact for quote | Cloud | 4.5 (2) | **Play Store 3.6★ / 48.6K ratings / 1M+ downloads**; ISO 27001+27701 |
| **Edunext** | Edunext Technologies, Noida | Contact for quote (users + customisation) | Cloud | 4.7 (24) | AI proctoring, Alexa, face recognition; stability/transport complaints |
| **Campus 365** | Campus 365 EduNet, Gurgaon | **₹0 tier + ₹2,500/mo billed yearly (<200 students)**; ₹0.14/SMS | Cloud | 4.9 (29) | Free tier = aggressive land; RFID cost complaints |
| **Skolaro** | Buzzyears Education, New Delhi | Contact for quote | Cloud | 5.0 (1) | n=1 review — near-zero independent signal |
| **Vidyalaya** | Sapphire Software Solutions, Ahmedabad | Contact for quote | Cloud | 5.0 (487) | Largest review volume; cost/lag/support complaints |
| **SSMS** | **Unresolved** | — | — | — | Could not be identified (COMPETITORS_RAW §9) — an honest gap, not a gap in effort |

### 2.2 Pricing picture `[DIR-VERIFIED - softwaresuggest.com/school-erp-software + vendor sites, 2026-12-18]`

| Model | Observed range | Examples |
|---|---|---|
| Freemium / ₹0 tier | ₹0 forever, then SMS at ₹0.14 | Campus 365 One |
| Per-student SaaS | **₹5–15 / student / month** | Chanakya ₹6 (₹5 above 1,000 students), Patasala ₹15, Schoolknot ₹10, EduSys ₹10 |
| Flat annual | **₹18,000–₹1,00,000 / year** | Chanakya small ₹18k; Fedena ₹50k/₹75k/₹1L **+ GST** |
| Perpetual / one-time | ₹20,000–₹89,910 | Open-School ₹44,910 / ₹89,910; Digital School ₹20,000 |

Derived (arithmetic on the verified points only) `[ASSUMPTION/UNVERIFIED]`: a 1,000-student school pays roughly **₹60,000–₹1,80,000/year** on per-student pricing.

**Opacity is the norm:** **8 of 9** competitors publish no price at all. Only Fedena (own site) and Campus 365 (directory) expose numbers. Headline prices exclude GST where stated (Fedena "+GST" ⇒ ~18% higher).

### 2.3 What buyers complain about `[DIR-VERIFIED - softwaresuggest.com product pages, 2026-12-18]`

| Theme | Evidence |
|---|---|
| Complex / dated UI | Fedena, Edunext, Teachmint, Campus 365, Clobas |
| Slow servers, app crashes | Edunext, Vidyalaya, Schoolcanvas |
| Slow support | Vidyalaya, Open-School (no Sunday support), Digital School |
| Hard/slow implementation | Fedena ("implementation not easy"), Edunext, Digital School |
| Customisation costs extra | Vidyalaya |
| Hardware / RFID cost | Campus 365 |
| SMS as a visible unit cost | Campus 365 ₹0.14/SMS |
| Missing integrations (library, Tally accounting) | Fedena, Schoolknot |
| Offline / low-bandwidth needed | Fedena (requested; no vendor claims a solution) |
| CSV/data-import friction | Campus 365 |
| Price perceived high | Teachmint, Vidyalaya |
| App-store reality ≠ sales deck | **MyClassboard 3.6★ (48.6K ratings) vs 4.5 directory rating** `[VERIFIED - play.google.com/store/apps/details?id=com.mcb.myclassboard.activity]` |

### 2.4 What the market rewards `[DIR-VERIFIED]`
1. **Responsive, human support** — the most-cited satisfaction driver across seven vendors. Support beats features.
2. **Ease of use / low training cost** — "10 minutes" (Campus 365), Vidyalaya, Fedena.
3. **Breadth in one place** — 80 modules (Campus 365), 50+ (Fedena), 35–40+ (Vidyalaya).
4. **Value / per-student pricing.**
5. **Mobile-first parent experience** — all nine ship Android + iOS; separate parent apps are common.
6. **Cloud access from anywhere.**

### 2.5 Differentiation gaps we can attack (→ PRD scope)

| # | Gap | Evidence | Our move |
|---|---|---|---|
| 1 | **Price transparency** | 8/9 hide pricing | Publish per-student tiers **inclusive of GST**, self-serve pricing page |
| 2 | **HRMS depth** | HR/payroll listed as a thin module; only MyClassboard markets a full HR suite | Treat HRMS (recruitment → exit, payroll, self-service) as a **co-equal** product pillar, not a module |
| 3 | **Offline / low-bandwidth** | Requested (Fedena); nobody claims it | Phase 7: read-cached lists + retry-queue attendance entry `[ASSUMPTION/UNVERIFIED feasibility]` |
| 4 | **Stability & performance** | Edunext/Vidyalaya complaints | Published uptime, performance budgets in `TESTING_STRATEGY.md` §7 |
| 5 | **Support SLAs** | Sunday/hour gaps | Publish an SLA in `DEPLOYMENT_GUIDE.md`/support policy |
| 6 | **Honest mobile quality** | MyClassboard 3.6★ | App-store rating as a tracked success metric (`PRODUCT_REQUIREMENTS.md` §7) |
| 7 | **Data portability** | No vendor publishes export terms `[ASSUMPTION/UNVERIFIED]` | Self-serve full export (CSV/JSON) as a **paid-tier-free** feature |
| 8 | **Comms cost control** | ₹0.14/SMS line item | Bundled allowance + WhatsApp-first channel |
| 9 | **Consolidation = switching moment** | Entab → Nelnet (1 Oct 2026) | Importers/migration support timed to such events |

---

## 3. Beachhead: Mariahu, Jaunpur (UP) — local dataset

**Source:** `school-research/Mariahu_Private_Schools_222161.xlsx` (local outreach list, 57 school rows, all PIN 222161, parsed 2026-12-19). This is **lead-generation data, not market sizing** — labelled `[VERIFIED - local file]` for its own contents.

| Column (distribution) | Values |
|---|---|
| Operational status | Active **40**, Unknown 14, Temporarily closed 2, Permanently closed 1 |
| Verification | Verified 23, Partially verified 19, Unverified 15 |
| Contact status | **Not contacted 57** (outreach not yet run) |
| Board | UP Board dominant (Jr High / Intermediate variants ≈ 24), CBSE ≈ 10, unknown 28 |
| Category | Private Inter College ≈ 11, Private School ≈ 23, Convent ≈ 4, Girls' school ≈ 4, Primary ≈ 7, others |
| **Digital presence** | **only 7/57 publish an email; only 8/57 have a website** |

**Interpretation `[ASSUMPTION/UNVERIFIED]`:**
- ~40 active private schools in one market = a realistic **first-10-customers** list; the segment is winnable with direct, offline-friendly sales.
- **<15% have a website/email** ⇒ buyers discover and evaluate through phone/WhatsApp/Justdial/direct visit, **not** through a pricing page. Consequence: publish pricing anyway (transparency differentiator) **and** run WhatsApp-first outreach; a website alone will not close deals.
- Board mix (UP Board majority + a CBSE minority) ⇒ the product must support **both** UP Board and CBSE streams from day one (grading, report-card formats, subject/stream structures), and UDISE+ export regardless of board (`REGULATORY_RAW.md` §B).
- Small schools (primary / junior-high only) ⇒ the cheapest tier must be genuinely usable at ~100–300 students; feature gating must not break the core flow for them.

---

## 4. Regulatory & compliance market context (from `REGULATORY_RAW.md`)

| Driver | Verified fact | Product implication |
|---|---|---|
| **DPDP Act 2023 + Rules 2025** | Act in force in phases via G.S.R. 843(E), 13 Nov 2025 `[VERIFIED - egazette.gov.in/WriteReadData/2025/267647.pdf]` | Schools = Data Fiduciaries, we = Data Processor; parental consent for children; no tracking/advertising to children; breach notification + erasure tooling |
| **UDISE+ DCF 2025-26** | Official MoE DCF lists the exact student/staff/school fields `[VERIFIED - MoE PDF]` | **UDISE export is a headline feature** — generate the DCF layout from data schools already enter |
| **CBSE affiliation** | CBSE publishes 18 chapters + 8 appendices of bye-laws `[VERIFIED - cbse.gov.in/cbsenew/aff_bye_laws.html]` | Document checklist + reminders; **no** automated compliance claims |
| **EPF/EPS/EDLI** | EPFO's own rate sheet: EE 12%, EPS 8.33% (employer), EDLI 0.5%, EPF admin 0.50% min ₹500, ceiling ₹15,000 `[VERIFIED - epfo.gov.in/.../ContributionRate.pdf]` | Seed as **default, editable, effective-dated** rules — never hardcoded (ADR-007) |
| **ESI** | 3.25% / 0.75%, ceiling ₹21,000 (₹25,000 disabled), due by 15th `[SECONDARY - tallysolutions.com]`; `esic.nic.in` unreachable | Same configurable-rule treatment; ESI on/off per tenant |
| **Professional tax (UP)** | Multiple secondary sources: **nil in UP** `[SECONDARY]` | Default-off per state, still configurable |
| **Gratuity / Bonus** | ₹20 lakh ceiling `[SECONDARY]`; bonus thresholds **not verified** | Configurable accrual; no statutory claims |

**Market-level conclusion:** compliance *features* (UDISE export, configurable statutory rules, DPDP consent/erasure tooling) are cheap for us and expensive for incumbents to retrofit — they are a credible wedge with school owners and accountants, provided we never market them as "legally compliant".

---

## 5. Market sizing (explicitly conservative)

- **TAM `[ASSUMPTION/UNVERIFIED]`**: Indian private schools are commonly cited in the ~10⁵–10⁶ range (UDISE+ totals were not retrieved this phase — gap recorded). We do **not** publish a TAM number until UDISE+ national totals are fetched.
- **SAM (beachhead)**: Jaunpur district + adjacent districts of Purvanchal UP; the Mariahu file alone shows 40 active schools in **one** PIN code → district-level SAM is plausibly in the low thousands of schools `[ASSUMPTION/UNVERIFIED]`.
- **SOM**: 10 schools in 6 months, 50 in 18 months — a hypothesis to be tested by outreach, not a forecast. The dataset's "Not Contacted 57" is the immediate pipeline.

---

## 6. Positioning statement (draft, for validation in Phase 1)

> For private schools in small-town India that currently run on paper, Excel and WhatsApp, **[product]** is a cloud school ERP + HRMS that (a) publishes its price, (b) pays as much attention to teachers' payroll and leave as to fees, and (c) exports UDISE+ and receipt-ready documents without a data-entry second job — unlike incumbents whose pricing is hidden, whose HR module is thin, and whose support goes quiet on Sundays.

Every clause traces to §2 evidence (pricing opacity, HRMS gap, support gaps) or §3/§4 (UDISE, low digital presence). To be rewritten against actual customer interviews in Phase 1.

---

## 7. Risks to this research

1. **Single-directory reliance** — SoftwareSuggest was the only reachable review aggregator; ratings are small-n for most vendors (n=1–29). Treat ratings as *directional*.
2. **No pricing quotes** — real street prices for the 8 opaque vendors are unknown; our pricing could be mis-positioned in either direction.
3. **SSMS unidentified** — one of the nine named competitors was not resolved; low materiality (no identifiable web presence found), but stated honestly.
4. **Search-engine blocking** — several claims rest on fewer sources than we would like; each is tagged accordingly.
5. **Local dataset freshness** — the Mariahu file's "Last Verified Date" varies per row; 14 rows are "Unknown" operational status and 15 "Unverified". Validate by phone before any sales commitment.
6. **Regulatory gaps** — UP ESI notification, UP fee orders, bonus primary text and CBSE chapter detail remain unverified (`REGULATORY_RAW.md` §F).

---

## 8. Source index

**Competitors (24 sources, all fetched 2026-12-18):** full list in `docs/research/COMPETITORS_RAW.md` §13 — vendor sites (fedena.com, entab.in, teachmint.com, myclassboard.com, edunexttechnologies.com, campus365.in, skolaro.com, vidyalayaschoolsoftware.com), SoftwareSuggest product pages + category page, Google Play (MyClassboard), plus a documented list of blocked search engines.
**Regulatory:** see `docs/research/REGULATORY_RAW.md` §F (12 entries incl. 2 primary gazette PDFs, MoE UDISE DCF, CBSE bye-laws index, EPFO rate sheet, and 2 documented retrieval failures).
**Local data:** `school-research/Mariahu_Private_Schools_222161.xlsx` (57 rows, parsed 2026-12-19).
**DPDP detail:** `docs/research/_parts/DPDP.md`.
