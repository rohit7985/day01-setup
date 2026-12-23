# Security Policy — School ERP & HRMS

**Version:** 0.2 · Updated: 2026-12-23 · Status: **draft for review**
Related: `PRODUCT_REQUIREMENTS.md` (NFR-8, NFR-11), `PRIVACY_REQUIREMENTS.md`, `DECISIONS.md` (ADR-011 security baseline, ADR-002 tenancy, ADR-005 auth), `TESTING_STRATEGY.md` §3 (tenant isolation), `USER_ROLES_PERMISSIONS.md` §8–9.

> Security baseline: **OWASP ASVS L1** for the application, **OWASP Top 10 (2021)** as the minimum
> review checklist, **OWASP API Security Top 10 (2023)** for the API. Compliance frameworks
> (ISO 27001, SOC 2) are **not** claimed and not in scope for v1.

---

## 1. Security principles (non-negotiable)

1. **Deny by default.** Unauthenticated → 401; authenticated without permission → 403; wrong tenant → 404/403 with no existence leak. No "open by default" routes.
2. **Never trust the client for tenancy.** `school_id` comes from server-derived session/token context (ADR-002). A client-supplied `school_id` is only a *selector* validated against an active membership.
3. **Never trust the client for identity of money.** Payment success comes from gateway webhooks with signature verification (ADR-007), never from a client redirect.
4. **Least privilege per role and per record** (`USER_ROLES_PERMISSIONS.md` §6, §8).
5. **Secure by default configuration**: no debug in production, no default admin password, secrets from environment only.
6. **Everything privileged is audited** (NFR-11) and audit logs are append-only.
7. **Fail closed**: permission service unavailable → deny; tenant context missing → deny.

---

## 2. Authentication

| Control | Requirement |
|---|---|
| A-1 Passwords | Hashed with Argon2id; min 12 chars; blocklist of common/school-name passwords; no password hint fields |
| A-2 Brute force | Rate limit per IP **and** per account on login/password-reset/OTP: 5 failures lock an account for 15 minutes and an address for 1 minute, with the wait shown; tested |
| A-3 MFA | **Required** for platform admins at GA; optional + promoted for school owners/HR/payroll roles; TOTP-based, recovery codes hashed |
| A-4 Sessions/tokens | Sanctum personal access tokens, valid 12 h, revocable; the web app holds its token in an HttpOnly, Secure, SameSite=Strict cookie that scripts cannot read (ADR-005); logout-all on password change, role change, account disable; token list visible to the user |
| A-5 Password reset | Single-use, time-limited, opaque tokens; no user enumeration (identical response for existing/non-existing); no token in referrer/log |
| A-6 SSO/federation | Not in v1 (documented non-goal) |
| A-7 Account lifecycle | Disable-on-exit for employees; re-activation requires re-auth; dormant accounts (>90 days inactive) flagged to admins |
| A-8 Credential storage | No plaintext credentials anywhere, ever; API keys/secrets in env/secret manager, rotated, never committed (pre-commit secret scan in CI) |

## 3. Authorization

| Control | Requirement |
|---|---|
| Z-1 | Middleware chain: `auth:sanctum` → `tenant.resolve` → `permission:*` → `policy` → scoped query |
| Z-2 | Spatie permissions are **tenant-scoped rows** (`roles.school_id`), so a role from school A cannot be assigned in school B |
| Z-3 | Record-level rules R-CT (class teacher), R-PC (parent-child), R-SELF (student), R-CONF (HR/accountant separation), R-EXM, R-SUP are enforced in **policies/scopes**, not in controllers or frontend |
| Z-4 | Platform support access (R-SUP) requires an elevated, time-boxed grant with justification text; every access is audit-logged; **no silent read** of tenant PII |
| Z-5 | Exports, payroll, finance, documents, audit and settings each require a distinct permission (`*.export`, `payroll.run`, `audit.view`, …) |
| Z-6 | Frontend hiding of UI is convenience only — **every** check is re-verified server-side (tested: hidden-route direct URL hit → 403) |
| Z-7 | Mass-assignment: `$fillable` reviewed per model; no request may set `school_id`, `role`, `status`, or monetary fields directly — setters go through Actions |

## 4. Tenant isolation (the #1 risk class)

| Control | Requirement |
|---|---|
| T-1 | `BelongsToSchool` global scope on every tenant model; forgetting it fails an **architecture test** |
| T-2 | Jobs re-establish tenant context from payload `school_id` and re-check the binding before touching data |
| T-3 | Cache keys `school:{id}:…`; storage paths `schools/{id}/…`; signed URLs policy-checked and short-lived |
| T-4 | Reports/exports: row-level scoped queries + tenant metadata stamped on the file |
| T-5 | **Automated isolation suite** (every model, every read/write endpoint) runs in CI — red on any cross-tenant leak (`TESTING_STRATEGY.md` §3) |
| T-6 | IDOR protection: every route with a resource id resolves it *through* the tenant scope; missing-scope = 404 |

## 5. Input, output and API security

| Control | Requirement |
|---|---|
| I-1 | Validate with FormRequest rules (typed, size-limited); reject unknown fields (`strict` rules) on write endpoints |
| I-2 | SQL injection: Eloquent/query builder only; raw SQL requires review + binding parameters; covered by test + static analysis |
| I-3 | XSS: React escaping by default; any `dangerouslySetInnerHTML` needs sanitization + review; CSP header (`default-src 'self'`, no inline scripts) |
| I-4 | CSRF: SPA uses token-based auth (Sanctum) + `SameSite=Lax` cookies where cookies are used; state-changing GET forbidden |
| I-5 | File upload: allowlist by extension **and** MIME + magic-byte sniff; size cap; stored outside web root in private buckets; rename on store; AV scan hook `[ASSUMPTION — provider TBD]` |
| I-6 | PDF/document generation: template injection impossible (no user-controlled Blade templates); DomPDF with remote content loading disabled |
| I-7 | Rate limiting on all write endpoints and expensive reports; pagination mandatory on lists (no unbounded `all()`) |
| I-8 | API versioning `/api/v1`; additive changes only; breaking changes → new version (ADR-005) |
| I-9 | Webhooks: constant-time signature comparison, timestamp tolerance, **idempotency by `gateway_payment_id`**, replay window, source-IP/route allowlist where available |
| I-10 | OpenAPI spec generated and diffed in CI; undocumented endpoint = CI failure |

## 6. Transport, headers, browser

- TLS 1.2+ enforced, HSTS (max-age ≥ 1 year, includeSubDomains), secure/HttpOnly/SameSite cookies.
- Headers: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY` (or CSP `frame-ancestors 'none'`), `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` denying camera/mic/geo (we collect none), CSP per I-3.
- CORS: explicit origin allowlist for the SPA origin only; `credentials` only for that origin; no `*`.
- No sensitive data in URLs (tokens, ids of PII in query strings) — enforced in review + log scrubbing.

## 7. Infrastructure & secrets

| Control | Requirement |
|---|---|
| S-1 | Docker images pinned by digest; base images scanned (Trivy) in CI; no secrets baked into images |
| S-2 | Secrets in environment/secret manager only; rotation procedure documented in `DEPLOYMENT_GUIDE.md`; `.env` never committed (pre-commit hook) |
| S-3 | Least-privilege DB user for the app (DML only — no DDL at runtime); migrations run as a separate user |
| S-4 | Production: `APP_DEBUG=false`, detailed error pages off, errors to a scrubbed error tracker |
| S-5 | Nginx: rate limiting, request size limits, security headers, no directory listing, TLS hardening |
| S-6 | Host/OS patching cadence; Docker host access restricted; SSH key-only, no root login |
| S-7 | Backups encrypted at rest, tested restore quarterly (RTO ≤ 4 h / RPO ≤ 24 h, NFR-10) |
| S-8 | Environment separation: dev/staging/prod — no production data in lower environments (masked dataset) |

## 8. Assurance activities

| Activity | When | Gate |
|---|---|---|
| Static analysis (PHPStan/Larastan max level, ESLint) | Every PR | CI red on new errors |
| Dependency audit (Composer + npm audit, moderate+) | Every PR | CI red; critical = block release |
| Secret scanning (gitleaks/trufflehog) | Every PR + pre-commit | CI red |
| Architecture tests (tenancy, policy, append-only audit) | Every PR | CI red |
| Tenant isolation suite | Every PR | CI red |
| DAST smoke (authenticated scan of staging) | Per release | Findings triaged; S1/S2 block |
| Penetration test by a third party | Before GA, then annually | Report + remediation tracked |
| Threat model per new module | Design time in Phase doc | Reviewed before build |
| Security review checklist (Top 10 + API Top 10) | Per PR touching authz/money/webhooks | Reviewer sign-off |

**Severity & SLAs:** see `TESTING_STRATEGY.md` §8 — S1 (breach, cross-tenant leak, money wrong) = immediate, blocks release; S2 = before next release.

## 9. Vulnerability disclosure

- Private reporting channel (security@ + in-app), acknowledged ≤ 48 h, triage ≤ 5 business days, status updates to the reporter, fix SLA by severity (S1 72 h, S2 7 days, S3 30 days) `[ASSUMPTION — to publish]`.
- Safe-harbour statement for good-faith research; out-of-scope list (social engineering, physical, DoS) published with the policy.
- No public disclosure before a fix or an agreed date.

## 10. Incident response (summary; full runbook in `DEPLOYMENT_GUIDE.md`)
**Detect → Assess (tenant scope? data classes? PII?) → Contain (revoke, isolate, preserve logs) → Notify** (schools immediately; per `PRIVACY_REQUIREMENTS.md` §9 for Data Principals/Board) → **Eradicate/Recover → Post-mortem ≤ 7 days** with action items tracked to closure. On-call rotation and escalation contacts live in the runbook.

## 11. Roles & responsibilities
| Role | Owns |
|---|---|
| Engineering lead | Controls Z/T/I/S implementation, CI gates, remediation |
| Security owner (can be eng lead in v1) | Threat models, pentest coordination, disclosure channel, incident lead |
| Platform admin (human) | MFA, R-SUP grants, secret rotation |
| School admin (tenant) | User provisioning/exit, role assignment hygiene, consent configuration |
| Counsel/privacy reviewer | `PRIVACY_REQUIREMENTS.md`, notice text, processor terms |

## 12. Explicitly NOT claimed
No ISO 27001 / SOC 2 / PCI-DSS certification; no "bank-grade security" marketing language; no claim of legal compliance (DPDP or otherwise). Card data never touches our systems (gateway-hosted checkout), which keeps PCI scope at the gateway's SAQ-A level `[ASSUMPTION — confirm with Razorpay configuration in Phase 1]`.

## 13. Requirements register (testable IDs)
| ID | Requirement | Verify in |
|---|---|---|
| SEC-1 | Login lockout/backoff works per IP and per account | Feature test |
| SEC-2 | Password reset is non-enumerating and single-use | Feature test |
| SEC-3 | Platform admin MFA enforced | Feature test |
| SEC-4 | Every API route is covered by a policy/scope; missing-authz test enumerates routes automatically | Arch test |
| SEC-5 | Cross-tenant access → 404/403 for every model | Isolation suite |
| SEC-6 | Webhook without valid signature is rejected; duplicate is a no-op | Feature test (ADR-007) |
| SEC-7 | File upload rejects disguised MIME/executable content | Feature test |
| SEC-8 | Security headers + CSP present on all responses | Feature test |
| SEC-9 | Debug disabled and error pages generic in production config | Config test |
| SEC-10 | Audit rows immutable (no update/delete endpoints exist) | Arch test |
| SEC-11 | Rate limiting returns 429 on brute-force attempts | Feature test |
| SEC-12 | Secrets absent from the repo and from any log line | Gitleaks + log canary test |

**Status after Phase 1 (2026-12-23).** SEC-1, 2, 3, 4, 5, 8, 10 and 11 have passing automated tests in
`backend/tests/Feature`. SEC-12: the log canary test passes; Gitleaks runs in CI over the full history.
SEC-9: production settings are fixed in the Docker files. CI builds both images, starts the stack, signs in
through Nginx and scans both images for known vulnerabilities; no production deployment exists yet. SEC-7: see Phase 2 below. SEC-6 comes with payments in Phase 3.
A-7 dormant-account flags are not built.

**Added in Phase 2 (2026-12-23), covered by automated tests.**
- SEC-5: every new route with an id is in the isolation suite; another school's record is `404`.
- R-CT: a teacher gets only their own sections, checked in the query, not in the web app.
- SEC-7: photos, papers and Excel files are checked by content, size-limited, renamed, kept in private storage and
  served only after a permission check. They are **not** scanned for viruses (I-5 stays open).
- Audit rows for admissions, students, guardians, consent, documents, imports, exports, attendance changes,
  corrections and promotion. Exports record who took what, not the content.
- A correction is decided by someone other than the person who asked for it.
