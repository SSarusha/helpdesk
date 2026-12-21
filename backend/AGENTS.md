# Backend API and Persistence Layer

## Overview

This area houses the headless REST API and data access layer for the railway helpdesk system. It handles user authentication, role checks, support ticket workflows, asset tracking, maintenance cycles, notifications, and audit records.

## Key files

| File | Owns |
|---|---|
| `backend/bootstrap.php` | Root setup, autoloader for App namespace, session config, and PHP polyfills |
| `backend/public/index.php` | Front controller dispatching incoming HTTP requests |
| `backend/routes/api.php` | Master route registry loading all domain routes |
| `backend/src/Core/Router.php` | Request routing, HTTP method matching, and route parameter extraction |
| `backend/src/Core/CaseAwarePDO.php` | Database abstraction ensuring table name portability across operating systems |
| `backend/src/Core/Database.php` | PDO connection factory managing database transactions |
| `backend/src/Middleware/AuthMiddleware.php` | Session authentication guard for protected API endpoints |
| `backend/src/Middleware/RoleMiddleware.php` | Role based access control enforcement across domains |
| `backend/bin/migrate.php` | Database migration runner executing versioned SQL files |
| `backend/bin/clean_db.php` | Reset utility restoring the four baseline seed accounts |
| `backend/tests/TestCleanup.php` | Mandatory teardown manager ensuring zero database pollution during tests |

## Commands

```bash
# Start local development server from repository root
php -S localhost:8000 router.php

# Run database migrations
php backend/bin/migrate.php up

# Check migration status
php backend/bin/migrate.php status

# Reset database to baseline seed accounts (MANUAL ONLY: do NOT run automatically; only when explicitly requested by the user)
php backend/bin/clean_db.php

# Run an automated backend test
php backend/tests/test_backend_router.php
```

## Conventions

* Code follows vertical feature slices under `src/Domains/` where each domain contains its own Controller, Service, and Repository.
* Controllers only parse requests, validate input format, and return JSON responses with proper HTTP status codes.
* Services contain business rules, workflow transitions, and domain validation.
* Repositories own all database access using PDO prepared statements. Never place SQL in Controllers or Services.
* All multistep database operations must execute within transactions managed through `Database::beginTransaction()`.
* Every automated test must call `TestCleanup::register()` and track all created records so teardown removes them completely.
* Never run `php backend/bin/clean_db.php` automatically or routinely. Tests self-clean via `TestCleanup.php`. Only run `clean_db.php` if the user explicitly instructs you to reset the database.

## Gotchas

* Linux MySQL table names are case sensitive. Always use lowercase table names in SQL statements or rely on `CaseAwarePDO`.
* Raw JSON request bodies must be parsed through `Request::getParsedBody()` rather than `$_POST`.
* Test runs must never leave leftover fixtures in the database. Only the four seed accounts (superadmin, admin, technician, officer) belong in local baseline storage.

## Related specs

* [docs/SLR_ICT_Support_Maintenance_SRS.md](../docs/SLR_ICT_Support_Maintenance_SRS.md)
* [docs/adr/0001-architecture-and-database-versioning.md](../docs/adr/0001-architecture-and-database-versioning.md)
* [docs/adr/0002-authentication-and-session-management.md](../docs/adr/0002-authentication-and-session-management.md)
* [docs/adr/0003-decoupled-frontend-and-headless-backend.md](../docs/adr/0003-decoupled-frontend-and-headless-backend.md)
* [docs/api/README.md](../docs/api/README.md)

_Drafted by /audit from the repo, worth a quick human pass. Edit freely: once a line stops matching this draft, later runs treat it as curated and will flag rather than overwrite it._
