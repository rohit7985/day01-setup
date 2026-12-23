# Deployment Guide — School ERP & HRMS

**Version:** 0.2 · Updated: 2026-12-23 · Status: §2–4 match the files in the repo. CI builds the images and starts the development stack. **Nothing has been deployed yet**
Related: `DECISIONS.md` (ADR-013 deployment, ADR-009 storage, ADR-008 queues), `SECURITY_POLICY.md` §7 (infra controls), `TESTING_STRATEGY.md` §6 (CI/CD gates), `SYSTEM_ARCHITECTURE.md` §8.

> **Golden rules:** no destructive command against production without explicit human approval;
> images are immutable and promoted between environments (no "build on prod"); every change is
> reversible (migrations are expand → migrate → contract); **never claim a backup works until a
> restore has been rehearsed.**

---

## 1. Environments

| Env | Purpose | Data | Access |
|---|---|---|---|
| **local** | development | seeded demo data | developer machines, Docker Compose |
| **CI** | automated verification | ephemeral MySQL/Redis per job | GitHub Actions |
| **staging** | pre-release verification, DAST, UAT | masked/synthetic copy of production structure | team + client VPN/allowlist |
| **production** | live | real tenant data | on-call + platform admin only |

Same images everywhere; only env files and scaling differ (ADR-013).

---

## 2. Topology (Docker Compose base)

| Service | Image role | Notes |
|---|---|---|
| `nginx` | TLS termination, static SPA, reverse proxy to php-fpm | security headers, rate limits, request size caps |
| `app` (php-fpm) | Laravel 13 / PHP 8.4-FPM | stateless; scale horizontally |
| `scheduler` | `schedule:run` every minute | single instance (leader by convention: only one replica) |
| `horizon` | Laravel Horizon: runs the queue workers | metrics for queue health (ADR-008) |
| `migrate` | one-off migrations | uses its own database user; the app user cannot change tables (S-3) |
| `backup` | encrypted dump, on demand or by cron | profile `backup` |
| `mailpit` (dev only) | catches outgoing email | `http://localhost:8025`, profile `dev` |
| `mysql` | MySQL 8.4 LTS | InnoDB, utf8mb4; backups below |
| `redis` | cache + queues | separate logical prefixes; no authoritative data |
| file storage | a private volume shared by the app containers | for S3: install `league/flysystem-aws-s3-v3`, set `FILESYSTEM_DISK=s3` |
| web app | built into the nginx image | for development run `make dev-web` |

**Production host baseline (Ubuntu LTS):** unattended security updates, ufw (SSH + 80/443 only), key-only SSH, no root login, Docker + Compose plugin, NTP, log rotation, fail2ban or equivalent rate limiting (SEC-S-6).

---

## 3. Configuration (env)

| Key | Purpose | Notes |
|---|---|---|
| `APP_ENV`, `APP_DEBUG`, `APP_KEY` | runtime | `APP_DEBUG=false` in prod (SEC-S-4) |
| `APP_URL`, `FRONTEND_URL` | URLs | CORS allowlist = `FRONTEND_URL` only |
| `DB_*` | MySQL | app user has **DML only**; migrations run as a separate user (SEC-S-3) |
| `REDIS_*` | cache/queue | distinct prefixes per environment |
| `FILESYSTEM_*`, `S3_*` | object storage | private bucket; no public ACLs |
| `SECURE_COOKIES`, `TOKEN_TTL_MINUTES`, `AUTH_REQUESTS_PER_MINUTE` | auth | `true`, 720, 60; the cookie is always HttpOnly and SameSite=Strict |
| `RAZORPAY_KEY_ID`, `RAZORPAY_SECRET`, `RAZORPAY_WEBHOOK_SECRET` | payments | webhook secret verified per `API_DOCUMENTATION.md` §4 |
| `MAIL_*`, `SMS_*`, `WHATSAPP_*` | notification channels | provider keys, per-tenant counters |
| `AUDIT_RETENTION_MONTHS`, `TELEMETRY_RETENTION_DAYS` | retention | see `PRIVACY_REQUIREMENTS.md` §5.1 |
| `BACKUP_*` | backup target + encryption passphrase | passphrase in secret manager only |

Secrets come from the environment/secret manager — **never** from the repo (SEC-S-2; gitleaks in CI).

---

## 4. Local development

See `README.md` for both ways to run it. In short, with Docker:

```bash
cp .env.example .env            # fill in every empty value
make up && make seed            # http://localhost:8080, email at http://localhost:8025
```

Without Docker (MySQL 8.4 only; Redis optional): `make dev-api` and `make dev-web`, then http://localhost:5180.
In production, create the first administrator with `make admin EMAIL=… NAME="…"`; the demo schools are never seeded there.

- `seed` creates **two demo schools** so tenant isolation is visible locally and in E2E (ADR-012).
- Seeded data is synthetic — **no production data in lower environments** (SEC-S-8).
- Seeders are idempotent and must run in < 60 s (US-EN-4).

---

## 5. CI/CD (GitHub Actions — `TESTING_STRATEGY.md` §6)

**Every push/PR:** lint (PHP-CS-Fixer, ESLint, Pint) → PHPStan/Larastan max → typecheck (`tsc`) → secret scan (gitleaks) → dependency audit (Composer/npm, moderate+) → Pest (unit/feature/arch/**tenant isolation**) → build SPA (Vite) → OpenAPI regen diff → Docker image build → Trivy image scan → (staging only) DAST smoke.
**Merge to main:** deploy to staging automatically; run Playwright E2E (two seeded schools) against staging.
**Release (tag `vX.Y.Z`):** promote the *same* image digest to production after the §6 checklist; rollback = redeploy previous digest.

**Release checklist:** CI green · isolation suite green · no open S1/S2 (`TESTING_STRATEGY.md` §8) · coverage thresholds met · OpenAPI diff reviewed · migrations reviewed for `down()` · changelog entry · privacy inventory checked if new data (`PRIVACY_REQUIREMENTS.md` §2) · staging smoke signed off.

---

## 6. Deploying a release (production)

1. **Pre-flight:** check `system_health_checks`, queue lag, disk, backup recency; announce maintenance window if needed.
2. **Back up first:** run the manual backup job (§7) and confirm success **before** any migration.
3. `git fetch --tags` → check out tag → build/pull image by digest (never `latest`).
4. `php artisan down --retry=30` (maintenance mode; returns a friendly page with correlation id).
5. Run migrations as the migration user: `php artisan migrate --force` (expand-only for high-traffic tables — `DATABASE_DESIGN.md` §10).
6. Release cache/config/route: `php artisan optimize` → publish new SPA assets → `php artisan queue:restart` (workers pick up new code) → restart Horizon.
7. `php artisan up`; verify health endpoint, login, one money flow (invoice → payment webhook test in sandbox → receipt), and a tenant-isolation smoke test.
8. Watch error rate, p95 latency, queue lag and webhook failures for 30 minutes.

**Rollback:** redeploy previous image digest; if a migration is involved, run its `down()` **only** after confirming data impact (financial tables: prefer forward-fix; no destructive rollback on money tables without approval).

---

## 7. Backup, restore, DR (NFR-10: RPO ≤ 24 h, RTO ≤ 4 h)

| Component | Method | Frequency | Retention |
|---|---|---|---|
| MySQL | encrypted `mysqldump --single-transaction` + binlog (PITR where available) | nightly full + binlog continuous | 35 days |
| Object storage | bucket versioning + lifecycle | continuous | 35 days |
| Redis | **not** backed up (cache/queues only; rebuildable) | — | — |
| Secrets/config | secret manager versioning | on change | per policy |

**Restore runbook (rehearsed quarterly, result logged in `PROGRESS.md`):**
1. Provision a scratch host; 2. fetch latest backup + binlog; 3. decrypt with backup passphrase; 4. restore into fresh MySQL; 5. verify integrity: row counts of `schools`, `payments`, `payroll_runs`, `audit_logs` + spot-check a receipt by number; 6. point a staging app at it with **production-like domains disabled**; 7. measure elapsed time against RTO; 8. record findings and fix gaps.
**Erasure after restore:** re-run the erasure job against restored data (per `PRIVACY_REQUIREMENTS.md` §5.3).

---

## 8. Monitoring, alerting, health

| Signal | Source | Alert threshold |
|---|---|---|
| HTTP errors / latency | nginx + app metrics | 5xx > 1% for 5 min; p95 > 1 s for 10 min |
| Health endpoint | `system_health_checks` (db, redis, storage, queue) | any check failing 2× consecutive |
| Queue lag / failed jobs | Horizon metrics | lag > 500 jobs or failed > 10 in 5 min |
| Webhook failures | payment event log | any signature/retry burst |
| Backup job | job completion status | any failure; no successful backup in 26 h |
| Disk / cert expiry | node exporter / cert check | disk > 85%; cert < 14 days |
| Security signals | auth rate-limit trips, R-SUP grants | notified to security owner |

Logging: structured JSON, correlation id per request, **redaction layer** (PRV-6, canary test). Error tracker scrubbed of PII. Logs shipped centrally, retained per policy.

---

## 9. Incident response runbook (summary; obligations in `PRIVACY_REQUIREMENTS.md` §9)

**On-call:** primary + secondary rotation; escalation contacts in the ops directory.
1. **Acknowledge** (≤ 15 min) — create an incident channel, declare severity (S1–S4).
2. **Contain** — revoke tokens/keys, isolate the affected service/tenant, scale or restart, preserve logs (no destructive cleanup).
3. **Assess** — which tenants, which data classes, whether PII left the boundary.
4. **Communicate** — status page + affected school owners immediately for S1/S2; user-facing wording reviewed for accuracy (no speculation).
5. **Notify** — per `PRIVACY_REQUIREMENTS.md` §9 (platform → schools → Data Principals/Board path).
6. **Recover** — fix forward or roll back (§6), verify with §6 checks.
7. **Post-mortem** ≤ 7 days: timeline, root cause, action items with owners and dates; blameless; linked to the ticket.

---

## 10. Routine operational procedures

| Task | Procedure |
|---|---|
| Scale app | `docker compose up --scale app=N` behind nginx; no sticky sessions needed (stateless) |
| Scale workers | add `queue` replicas; separate queues (`default`, `payments`, `exports`, `notifications`) with priority |
| Rotate secrets | add new key → deploy → verify → remove old; DB user rotation uses `ALTER USER` + deploy; webhook secret rotation supported with dual-verify window |
| Rotate TLS | automated via ACME/certbot with renewal hook + health check after renewal |
| Schema change | expand → backfill → (app uses both) → contract, across ≥2 releases (`DATABASE_DESIGN.md` §10) |
| Maintenance window | `php artisan down` + nginx 503 page; keep < 5 min for routine work |
| Tenant offboarding | per `WORKFLOWS.md` W11: export bundle → grace → archive; retention per `PRIVACY_REQUIREMENTS.md` §5 |
| Support access (R-SUP) | time-boxed grant with justification; every access audited; revoke immediately after use |

---

## 11. Security hardening checklist (per host, per release)
- [ ] Images pinned by digest; Trivy scan clean of HIGH/CRITICAL (or documented exception)
- [ ] `APP_DEBUG=false`; generic error pages; no directory listing
- [ ] Security headers + HSTS + CSP present (`SECURITY_POLICY.md` §6)
- [ ] DB user DDL-free; migrations run as separate user
- [ ] Secrets only from env/secret manager; gitleaks green
- [ ] Backups encrypted and last restore rehearsal within 90 days
- [ ] Rate limits configured in nginx + app
- [ ] Log redaction verified with canary values (PRV-6)
- [ ] Platform admin MFA enabled for all platform accounts

---

## 12. Environment matrix (what differs)

| Setting | local | CI | staging | production |
|---|---|---|---|---|
| `APP_ENV` | local | testing | staging | production |
| `APP_DEBUG` | true | false | false | **false** |
| HTTPS | no (http) | no | yes | yes (HSTS) |
| Data | demo | ephemeral | masked | real |
| Email/SMS | log/driver sink | fake | sandbox provider | production provider |
| Payments | Razorpay test keys | test keys | test keys | live keys |
| DAST | no | no | yes | no (periodic) |
| Backups | no | no | optional | **required** |
