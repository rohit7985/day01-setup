# School ERP API

Laravel 13 API for the School ERP. How to run it, demo accounts and tests: [`../README.md`](../README.md).
Rules for changing it: [`../AGENTS.md`](../AGENTS.md).

| Folder | Holds |
|---|---|
| `app/Domain/Tenancy` | schools, branches, settings, plans, subscriptions |
| `app/Domain/Identity` | sign-in, two-step verification, people, invitations, roles, permissions |
| `app/Domain/Platform` | support access, tickets, health, platform overview |
| `app/Http` | controllers, request validation, JSON resources, middleware |
| `app/Support` | tenant context and scope, audit log, log redaction |
| `tests` | feature, tenant isolation, security and architecture tests |

A new table that belongs to a school needs a `school_id` column, and its model must use `BelongsToSchool`.
A new route needs a `permission:` middleware. Architecture tests fail otherwise.

| Command | Does |
|---|---|
| `php artisan platform:create-admin EMAIL NAME` | creates a platform administrator |
| `php artisan subscriptions:advance` | moves trials and expiries on; the scheduler runs it hourly |
| `php artisan openapi:export` | rewrites `../docs/openapi.json` |
