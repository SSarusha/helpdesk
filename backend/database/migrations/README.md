# Database Migrations

Store every database change in this directory.

## Naming

Use:

```text
NNNN_YYYYMMDD_short_description.sql
```

Example:

```text
0001_20261023_create_asset_table.sql
```

Use the next unused number. Never reuse a migration number or edit a migration after it has been applied. Create a new migration for corrections.

The subject department-review migration was originally given sequence `0005`, which collided with the severity migration. It is now `0006`. The runner retains an alias for databases that already recorded the original subject-review filename, so those databases will not execute the schema change a second time.

The profile-picture migration was originally given sequence `0007`, which collided with the organizational metadata migration. It is now `0010`; databases that already applied the organizational migration must apply `0009` and then `0010`. The runner keeps an alias for databases that already recorded the original profile-picture filename.

Migration `0012_20261111_track_subject_account_creator` adds a nullable creator reference to `APP_USER`; apply pending migrations before using the AO/BO subject-account list. Existing accounts remain unattributed.

Migration `0013_20261111_add_asset_hardware_specs` adds optional warranty and type-specific PC/laptop/printer specification columns to `ASSET`; existing asset rows are preserved with `NULL` specification values.

Migration `0014_20261111_add_contact_number_to_ticket` adds `contact_number VARCHAR(50) NULL` to `TICKET` to record direct phone/extension contacts for ground workers.

Migration `0015_20261111_add_ticket_inspections` creates `TICKET_INSPECTION` and `TICKET_INSPECTION_NOTE` tables for technician diagnostic inspections and lifecycle audit trail.

Migration `0016_20261111_ticket_lifecycle_redesign` extends `TICKET.status` ENUM with lifecycle states (`under_inspection`, `handover_requested`, `device_in_transit`, `device_received`, `ready_to_collect`) and extends `EQUIPMENT_HANDOVER` for chain-of-custody carrier tracking.

Migration `0017_20261112_add_ticket_remote_sessions` creates `TICKET_REMOTE_SESSION` table for tracking remote support sessions (e.g. AnyDesk, TeamViewer, RDP), including session codes, duration, outcomes, and technician notes.

Migration `0018_20261113_add_password_hygiene_and_lockout` adds password lockout and policy enforcement columns to `APP_USER`.

Migration `0019_20261116_add_asset_transfers` creates `ASSET_TRANSFER` table for permanent and temporary equipment loans between organizational units.

Migration `0020_20261116_require_admin_approval_for_ao_bo_asset_transfers` requires administrative approval for AO/BO departmental asset transfer requests.

Migration `0021_20261117_rename_beyond_repair_to_unrepairable` standardizes condition nomenclature from `beyond_repair` to `unrepairable` across asset condition and inspection enums.

Migration `0022_20261117_add_branch_network_package_management` adds the current network connection type, package, reload/expiry dates, and last-updated user/time to `ORG_UNIT` for branch network management.

Migration `0023_20261117_add_branch_network_package_history` creates `BRANCH_NETWORK_HISTORY` for automatically archived expired branch packages. Expired packages are read-only and displayed separately from current branch details.

## File format

Keep the forward change and rollback change clearly separated:

```sql
-- UP
CREATE TABLE example (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY
);

-- DOWN
-- Run only when the change must be rolled back.
DROP TABLE example;
```

## Migration Runner Commands

Migrations are tracked and executed via the database table `schema_migrations`. Do not import migrations manually through phpMyAdmin in active development.

Run the migration tool from the project root:

```powershell
# Check migration status (Applied vs Pending)
.\backend\bin\migrate.bat status

# Apply all pending migrations (runs UP sections)
.\backend\bin\migrate.bat up

# Apply one specific migration without running other pending migrations
php backend/bin/migrate.php up 0006_20261030_add_subject_department_review

# Rollback the last applied migration (runs DOWN section)
.\backend\bin\migrate.bat rollback

# Baseline existing database without running SQL
.\backend\bin\migrate.bat baseline
```

Alternatively using direct PHP CLI:

```bash
php backend/bin/migrate.php status
php backend/bin/migrate.php up
php backend/bin/migrate.php rollback
php backend/bin/migrate.php baseline
```

Test migrations against a disposable database before using shared data. Update `docs/dev_log.md` with the exact schema change and validation result. Keep `backend/database/schema.sql` synchronized as the reproducible baseline when the project reaches a stable schema milestone.

## Restoring Sub-Departments & Branches Seed Data

The standalone, idempotent SQL seed file [`../seeds/slr_subdepartments_and_branches.sql`](../seeds/slr_subdepartments_and_branches.sql) stores all 9 official SLR Sub-Departments and the 29 Divisions / Branches / Units under `General Manager's Office`.

To restore the organizational structure anytime after cleaning or resetting the database:

```powershell
# Option 1: One-click Windows CLI restore (non-destructive)
.\backend\bin\restore_org_units.bat

# Option 2: Direct PHP CLI
php backend/bin/restore_org_units.php

# Option 3: Direct SQL import via phpMyAdmin or MySQL CLI
mysql -u root slr_ict_support < backend/database/seeds/slr_subdepartments_and_branches.sql
```

`.\backend\bin\clean_db.bat` (`backend/bin/clean_db.php`) also runs this SQL seed automatically so resetting operational data leaves the official Sub-Departments and Branches intact.
