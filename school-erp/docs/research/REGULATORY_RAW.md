# Regulatory & Compliance Research — India (RAW)

**Research date:** 2026-12-18 → 2026-12-19
**Scope:** DPDP Act/Rules, UDISE+ reporting, CBSE affiliation, Indian payroll statutes (EPF/EPS/EDLI, ESI, professional tax, gratuity, bonus), and school-level RTE fee context.
**Purpose:** Evidence base for `docs/PRIVACY_REQUIREMENTS.md`, `docs/SECURITY_POLICY.md`, `docs/PRODUCT_REQUIREMENTS.md` (payroll) and `docs/DATABASE_DESIGN.md`.
**Method:** primary government sources where reachable; reputable secondary sources where government sites were unreachable, explicitly labelled. Every claim carries `[VERIFIED - url]`, `[SECONDARY - url]`, or `[ASSUMPTION/UNVERIFIED]`. Nothing is invented.

> **Standing caveat (applies to everything below):** this project does **not** claim legal compliance, does **not** provide legal advice, and does **not** hardcode statutory rates into application logic. Rates below are *research inputs* used only to design configurable, effective-dated payroll rules (ADR-007).

---

## A. Digital Personal Data Protection Act, 2023 & DPDP Rules, 2025

Full evidence with gazette citations lives in **`docs/research/_parts/DPDP.md`** (written 2026-12-18, primary Gazette of India PDFs). Summary of the load-bearing findings for this product:

| # | Finding | Status |
|---|---|---|
| A.1 | DPDP Act = Act No. 22 of 2023, assent 11 Aug 2023 | [VERIFIED - egazette.gov.in/WriteReadData/2023/248045.pdf] |
| A.2 | Commencement in phases via G.S.R. 843(E), 13 Nov 2025 (ss.1(2), 2, 18–26 from publication; remaining provisions on notified dates) | [VERIFIED - egazette.gov.in/WriteReadData/2025/267647.pdf] |
| A.3 | Consent Notice + Consent Manager mechanics; "Consent Manager" registration regime | [VERIFIED - DPDP Act ss.6–8, DPDP Rules 2025] |
| A.4 | Data Fiduciary duties: notice, purpose limitation, accuracy, breach notification to Board and affected Data Principals, erasure on withdrawal/upon request, security safeguards | [VERIFIED - DPDP Act ss.8, 10, 12] |
| A.5 | Data Principal rights: access, correction, erasure, grievance redressal; children's data requires verifiable parental consent and **no tracking/behavioural monitoring or targeted advertising directed at children** | [VERIFIED - DPDP Act ss.12–13] |
| A.6 | "Significant Data Fiduciary" obligations (DPO in India, DPIA, audits) are threshold-based and assessed by the Board | [VERIFIED - DPDP Act s.10] |
| A.7 | Penalties are notice-based, prescribed ranges (e.g., failure to take reasonable security safeguards; failure to notify breach; non-compliance re: children) | [VERIFIED - DPDP Act s.33 + First Schedule] |
| A.8 | The Rules 2025 add operational detail (notice format, consent manager, breach reporting timelines, erasure mechanics) | [VERIFIED - DPDP Rules 2025, see _parts/DPDP.md] |

**Product consequences (decisions, not legal advice):**
- Schools are the **Data Fiduciaries** for their students/parents/staff; our platform acts as a **Data Processor** on their behalf → processor contract terms, sub-processor list, and no secondary use of school data are required product features (see `PRIVACY_REQUIREMENTS.md`).
- **No Aadhaar numbers, no biometrics, no facial recognition** are stored by this product (see `PRODUCT_REQUIREMENTS.md` non-goals) — this deliberately stays clear of the heaviest consent/erasure obligations and of e-KYC rules.
- Children's data ⇒ parental consent capture, guardian login audit, and an explicit "no targeted advertising / no behavioural tracking" rule in the product.

---

## B. UDISE+ reporting (Department of School Education & Literacy, MoE)

**Primary source:** *UDISE+ Data Capture Format for Academic Year 2025-26, For Schools of Grade Pre-Primary to Class-12*, Department of School Education and Literacy, Ministry of Education, Government of India — 33-page PDF.
`[VERIFIED - https://educationforallinindia.com/wp-content/uploads/2025/07/UDISE-DCF-2025-26-Ministry-of-Education.pdf]` (mirrored copy of the MoE PDF; retrieved and text-extracted locally 2026-12-19). UDISE+ portal: `[VERIFIED - https://sdms.udiseplus.gov.in/]`.

### B.1 Structure of the DCF (verified from the PDF)
| Part | Sections | Content |
|---|---|---|
| School profile | 1A School Profile, 1B Safety & indicators, 1C Receipts & Expenditure, 1D Vocational | 1.1–1.31 — **questions 1.1–1.31 are non-editable by the school user**; updated only from Block/District/State MIS on request |
| Facilities | 2 | Physical facilities, equipment, computers, digital initiatives |
| Staff | 3 | Teaching (3.1–3.3.x) and non-teaching (3.4.x) staff details |
| Students | 4 (4.1 general profile, 4.2 enrolment, …) | Per-student record |
| Other | 5 | Enrolment in other types of schools |

Note printed in the PDF: *"All fields are mandatory (if not specifically mentioned Optional). Hence mandatory fields should not be left blank."*

### B.2 Student fields the ERP must be able to produce (Section 4 — verified verbatim field list)
4.1.1 Name (caps) · 4.1.2 Gender (1-M/2-F/3-Trans) · 4.1.3 DOB · 4.1.4 Mother's name · 4.1.5 Father's name · 4.1.6 Guardian's name · 4.1.7 Aadhaar number of student · 4.1.8 Name as per Aadhaar · 4.1.9 Address + PIN · 4.1.10 Mobile (student/parent/guardian) + alternate mobile · 4.1.11 Email · 4.1.12 Mother tongue · 4.1.13 Social category (1-General, 2-SC, 3-ST, 4-OBC) · 4.1.14 Minority group · 4.1.15 BPL beneficiary · 4.1.16 EWS/disadvantaged group · 4.1.17 CWSN (+ type of impairment) · 4.1.18 Indian national · 4.1.19 Out-of-school child status · 4.1.20 Blood group · 4.2.1 Admission number in present school · 4.2.2 Admission date · 4.2.3 Medium of instruction + language group · 4.2.4 Academic stream (HS classes) · 4.2.5 Status/grade in previous academic year · 4.2.6(a) Admitted under **Section 12C of RTE Act** (Yes/No).

### B.3 Staff fields (Section 3 — verified)
Teaching staff: name, gender, DOB, social category, highest qualification, subject taught, date of joining service / present school, type of appointment (1-Regular, 2-Contract/Part time), current post held, disability type, mobile, **Aadhaar number + name as per Aadhaar (3.3.9)** — the PDF explicitly states Aadhaar is **non-mandatory**, with `9999 9999 9999` entered when absent. Non-teaching staff mirrors this (3.4.1–3.4.13), incl. `3.4.10` Nature of Appointment, `3.4.11` Current Post Held (Accountant, Library Assistant, Laboratory Assistant, …).

School profile fields include UDISE code, school name, district, UDISE block, location type (RURAL/URBAN + LGD village/gram panchayat or ULB/ward), address, PIN, CRC, assembly + parliamentary constituency, **lat/long in decimal degrees**, contact (STD/landline/mobile/email/website), and Head of School details.

### B.4 Product consequences
1. **UDISE export must be a first-class feature** (CSV/XLSX in the DCF layout), generated from `students`, `student_enrollments`, `employees`, `schools` — not re-keyed.
2. **Field model must cover** social category, mother tongue, BPL/EWS, CWSN + impairment type, RTE 12C admission flag, previous-year schooling status, medium of instruction, stream, blood group, minority flag. These are *optional* in the UI but present in the schema (see `DATABASE_DESIGN.md` / `DATA_DICTIONARY.md`).
3. **Aadhaar column exists but is disabled by default** and, if a school enables it, must be (a) optional, (b) access-controlled, (c) excluded from exports/audit payloads, (d) erasable. Our default stance is **not to collect it** (`PRIVACY_REQUIREMENTS.md`).
4. UDISE codes, district/block/LGD identifiers and assembly/parliamentary constituencies are **reference data** imported/maintained by the platform, not free text.

---

## C. CBSE affiliation

**Primary source:** CBSE — *Affiliation Bye Laws* chapter-wise PDFs (Affiliation Bye Laws 2018, chapters 1–18 + Appendices I–VIII), published by Central Board of Secondary Education.
`[VERIFIED - https://www.cbse.gov.in/cbsenew/aff_bye_laws.html]` (page fetched 2026-12-19; page footer states "Last Updated On 09 November 2026"). Additional primary PDF: `[VERIFIED - https://saras.cbse.gov.in/SARAS/Affiliation%20Bye-Laws/Affiliation-Bye-Laws-English.pdf]` (linked from CBSE SARAS search result, not opened — treat as unverified content until opened).

**Verified facts (page-level):**
- CBSE publishes its affiliation bye-laws in **18 chapters + 8 appendices** as separate PDFs (file sizes listed on the page).
- Chapters are the legal basis for **affiliation, upgradation, change of name, NOC/LOC, land and building norms, staff norms, fee-related disclosures, inspection**.
- SARAS is CBSE's online affiliation portal (saras.cbse.gov.in) and issues circulars (e.g. Circular 04-2026 found in search results) `[SEARCH-LISTING ONLY]`.

**[ASSUMPTION/UNVERIFIED]** — chapter-level requirements (land, building, teacher:pupil ratios, fee approval) were **not** parsed from the chapter PDFs in this phase. The product therefore **does not** claim to compute CBSE compliance. Planned feature (Phase 6+, see `PRODUCT_REQUIREMENTS.md` §3.17): maintain an **affiliation/compliance document checklist** with expiry dates and reminders — a document tracker, not an advisory engine.

---

## D. Payroll statutes

### D.1 EPF / EPS / EDLI — primary source
**Primary source:** Employees' Provident Fund Organisation, Government of India — ***Present Rates of Contribution*** (3-page PDF, epfo.gov.in).
`[VERIFIED - https://www.epfo.gov.in/wp-content/themes/epfo-child/assets/pdfs/ContributionRate.pdf]` (downloaded and text-extracted 2026-12-19).

| Head | Rate (as printed in the EPFO PDF) | Notes printed in the PDF |
|---|---|---|
| Employee — EPF | **12%** (10% for the listed exceptions) | 10% applies to establishments with <20 employees, sick industrial companies, establishments with accumulated losses ≥ net worth, and jute/beedi/brick/coir/guar gum factories |
| Employee — EPS | **0** | — |
| Employee — EDLI | **0** | — |
| Employer — EPS | **8.33%** | out of the employer's share; not payable after age 58 while in service (case-specific rules printed) |
| Employer — EPF | **difference between employee share (statutory) and pension contribution** | i.e. 12% − 8.33% = 3.67% under the standard case |
| Employer — EDLI | **0.5%** | w.e.f. 01-04-2017 |
| EPF administrative charges | **0.50%** w.e.f. 01-06-2018, **minimum ₹500/month** (₹75 if no contributory member in the month) | exempted-PF establishments pay inspection charges 0.18%, min ₹5 |
| EDLI administrative charges | **0** w.e.f. 01-04-2017 | exempted-EDLI establishments pay inspection charges 0.005%, min ₹1 |

Other printed rules (all `[VERIFIED]` against the same PDF):
- **Wage ceiling ₹15,000/month** for EPF (and for EDLI, even when PF is paid on higher wages).
- Higher contribution on wages above ₹15,000 requires **joint request** (Para 26(6) of the EPF Scheme); admin charges then apply to the higher wages.
- International Workers: the ₹15,000 ceiling does not apply.
- Contributions are **rounded to the nearest rupee** per employee for employee share, pension and EDLI.
- EPS: an existing member joining on/after 01-09-2014 with wages > ₹15,000 — printed rule about the 1.16% additional pension contribution for pre-2014 members above the ceiling.

### D.2 ESI — secondary source (official site unreachable)
Official ESIC endpoints were **unreachable** on 2026-12-19: `esic.nic.in` certificate error (`ERR_CERT_COMMON_NAME_INVALID`) in-browser and HTTP 404 via curl.

**Secondary source:** Tally Solutions, *ESI Contribution Rate 2026*, page updated 2026-08-10.
`[SECONDARY - https://tallysolutions.com/business-guides/esi-contribution-rate-2026-current-percentage-for-employer-employee/]`

| Item | Value (secondary) |
|---|---|
| Employee share | **0.75%** of gross wages |
| Employer share | **3.25%** of gross wages (total 4%, revised down from 6.5% w.e.f. 01-07-2019) |
| Wage ceiling for coverage | **₹21,000/month**; **₹25,000** for employees with disabilities |
| Coverage | 10+ persons in factories and notified establishments — the article lists **private educational institutions** among covered establishment types, subject to state notification |
| Payment due | by the **15th** of the following month; late payment attracts 12% p.a. simple interest (Reg 31-A) and graded damages 5/10/15/25% (Reg 31-C) |
| Contribution periods | Apr–Sep (benefit Jan–Jun following year), Oct–Mar (benefit Jul–Dec) |

`[ASSUMPTION/UNVERIFIED]` — whether ESI is **notified for Uttar Pradesh private schools specifically** was not verified against the state notification. The product must therefore make ESI **configurable per tenant** (on/off + rates + ceiling), never assumed.

### D.3 Professional tax — Uttar Pradesh
Multiple secondary sources state UP levies **no professional tax** (`[SECONDARY - itrsaral.in, compliancecheck.co.in, salarysutra.in, factohr.com, sahisalary.in, bhaimerepaise.com — all fetched as search results 2026-12-19]`). A UP PT notification is referenced on Scribd but was not opened.
`[ASSUMPTION/UNVERIFIED at primary-source level]` → product rule: professional tax is a **per-tenant, per-state configurable rule** (default "not applicable" for UP), with slabs stored as effective-dated data, never hardcoded.

### D.4 Gratuity
`[SECONDARY - aaptaxlaw.com (Payment of Gratuity (Amendment) Act 2018: ₹20 lakh ceiling); multiple 2026 articles]` — statutory ceiling **₹20,00,000**, eligibility after **5 years** of continuous service, formula = 15 days' wages per completed year. Labour-code transition articles (2026) discuss a "50% wages" definition change under the Code on Wages.
`[ASSUMPTION/UNVERIFIED]` — no primary gazette copy was opened for the 2018 amendment; **gratuity must be a configurable accrual rule**, and the product must not present gratuity figures as statutory determinations.

### D.5 Payment of Bonus
`[ASSUMPTION/UNVERIFIED — primary source not retrieved in this phase]` — widely cited thresholds are a salary ceiling in the ₹7,000–₹10,000/month range and a minimum 8.33% / maximum 20% of salary. **Not verified → not used in any spec.** The bonus feature (Phase 4+) must read thresholds from effective-dated `payroll_rules`.

### D.6 TDS / income tax
`[ASSUMPTION/UNVERIFIED — not researched in this phase]` — Form 16/26Q computation is explicitly **out of scope for MVP** (`PRODUCT_REQUIREMENTS.md` non-goals). Phase 4+ requires an effective-dated slab table plus a third-party/tax-expert review gate before release.

---

## E. RTE Act, 2009 — fee and admission context
- **Section 12C** admission status is an explicit UDISE DCF field (§B.2) → the ERP must record whether a student was admitted under RTE 12C. `[VERIFIED - UDISE DCF 4.2.6(a)]`
- **[ASSUMPTION/UNVERIFIED]** — state-level fee regulation (UP private school fee orders) was **not** researched in this phase. The fee module therefore stores fee structures with effective dates and audit history, and makes **no** claim of fee-regulation compliance. Open question recorded in `DECISIONS.md`.

---

## F. Source list & retrieval notes (this file)

| # | Source | Type | Retrieved |
|---|---|---|---|
| 1 | egazette.gov.in/WriteReadData/2023/248045.pdf | Primary (DPDP Act) | 2026-12-18 (via ` _parts/DPDP.md`) |
| 2 | egazette.gov.in/WriteReadData/2025/267647.pdf | Primary (commencement G.S.R. 843(E)) | 2026-12-18 (via `_parts/DPDP.md`) |
| 3 | educationforallinindia.com/.../UDISE-DCF-2025-26-Ministry-of-Education.pdf | Primary (MoE DCF, mirrored) | 2026-12-19, 33 pp, text-extracted |
| 4 | sdms.udiseplus.gov.in | Primary portal | 2026-12-19 (link verified via search) |
| 5 | cbse.gov.in/cbsenew/aff_bye_laws.html | Primary (CBSE bye-laws index) | 2026-12-19 (HTTP 200, full page read) |
| 6 | epfo.gov.in/.../ContributionRate.pdf | Primary (EPFO rates) | 2026-12-19, 3 pp, text-extracted |
| 7 | esic.nic.in | Primary — **unreachable** (cert error / 404) | 2026-12-19 |
| 8 | tallysolutions.com/.../esi-contribution-rate-2026-... | Secondary (ESI rates) | 2026-12-19 (page updated 2026-08-10) |
| 9 | itrsaral.in, compliancecheck.co.in, salarysutra.in, factohr.com, sahisalary.in, bhaimerepaise.com | Secondary (UP professional tax = nil) | 2026-12-19 (search listings) |
| 10 | aaptaxlaw.com/.../payment-of-gratuity-amendment-act-2018.html | Secondary (₹20 lakh gratuity ceiling) | 2026-12-19 (search listing) |
| 11 | epfo.gov.in/site/en/Contribution-Rates.php | Primary — **404** (site restructured; redirected to epfo.gov.in) | 2026-12-19 |
| 12 | egazette.gov.in/WriteReadData/2026/273957.pdf | Primary — **retrieval failed** (curl returned 000) | 2026-12-19 |

**Known gaps carried into Phase 1** (recorded in `DECISIONS.md` open questions): UP state ESI notification, UP fee-regulation orders, Payment of Bonus primary text, CBSE chapter-level requirements, UDISE SDMS API/export format.
