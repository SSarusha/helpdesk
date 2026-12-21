-- Migration: 0018_20261113_add_password_hygiene_and_lockout.sql
-- Description: Add password hygiene (must_change_password) and login brute-force lockout (failed_login_attempts, locked_until) to APP_USER
-- Author: Sri Lanka Railways ICT Support & Maintenance Management System

-- UP
ALTER TABLE APP_USER
    ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER account_status,
    ADD COLUMN failed_login_attempts INT UNSIGNED NOT NULL DEFAULT 0 AFTER must_change_password,
    ADD COLUMN locked_until DATETIME NULL AFTER failed_login_attempts;

-- DOWN
-- ALTER TABLE APP_USER
--     DROP COLUMN locked_until,
--     DROP COLUMN failed_login_attempts,
--     DROP COLUMN must_change_password;
