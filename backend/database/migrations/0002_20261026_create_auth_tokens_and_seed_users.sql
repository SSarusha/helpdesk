-- Migration: 0002_20261026_create_auth_tokens_and_seed_users
-- Description: Create AUTH_TOKEN table for session revocation and seed initial users and org unit

-- UP
CREATE TABLE IF NOT EXISTS AUTH_TOKEN (
    token_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL,
    FOREIGN KEY (user_id) REFERENCES APP_USER (user_id) ON DELETE CASCADE,
    INDEX idx_auth_token_lookup (token_hash, revoked_at, expires_at),
    INDEX idx_auth_token_user (user_id)
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

INSERT IGNORE INTO ORG_UNIT (unit_name, unit_type, status)
VALUES ('ICT Division - Headquarters', 'division', 'active');

-- Ensure superadmin exists and has known test credentials
INSERT INTO APP_USER (org_unit_id, role_id, full_name, username, email, password_hash, account_status)
SELECT 
    (SELECT org_unit_id FROM ORG_UNIT WHERE unit_name = 'ICT Division - Headquarters' LIMIT 1),
    (SELECT role_id FROM APP_ROLE WHERE role_name = 'SUPER_ADMIN' LIMIT 1),
    'SLR System Administrator',
    'superadmin',
    'superadmin@railway.gov.lk',
    '$2y$10$CAEZksk8obmDZtboc3a.gOHsRzIvL07zrkxkXNnjPEJHLyrbUBL7G',
    'active'
WHERE NOT EXISTS (SELECT 1 FROM APP_USER WHERE username = 'superadmin');

UPDATE APP_USER 
SET password_hash = '$2y$10$CAEZksk8obmDZtboc3a.gOHsRzIvL07zrkxkXNnjPEJHLyrbUBL7G'
WHERE username = 'superadmin';

-- Seed ADMIN
INSERT INTO APP_USER (org_unit_id, role_id, full_name, username, email, password_hash, account_status)
SELECT 
    (SELECT org_unit_id FROM ORG_UNIT WHERE unit_name = 'ICT Division - Headquarters' LIMIT 1),
    (SELECT role_id FROM APP_ROLE WHERE role_name = 'ADMIN' LIMIT 1),
    'ICT Support Admin',
    'admin',
    'admin@railway.gov.lk',
    '$2y$10$CAEZksk8obmDZtboc3a.gOHsRzIvL07zrkxkXNnjPEJHLyrbUBL7G',
    'active'
WHERE NOT EXISTS (SELECT 1 FROM APP_USER WHERE username = 'admin');

-- Seed TECHNICIAN
INSERT INTO APP_USER (org_unit_id, role_id, full_name, username, email, password_hash, account_status)
SELECT 
    (SELECT org_unit_id FROM ORG_UNIT WHERE unit_name = 'ICT Division - Headquarters' LIMIT 1),
    (SELECT role_id FROM APP_ROLE WHERE role_name = 'TECHNICIAN' LIMIT 1),
    'Lead ICT Technician',
    'technician',
    'technician@railway.gov.lk',
    '$2y$10$CAEZksk8obmDZtboc3a.gOHsRzIvL07zrkxkXNnjPEJHLyrbUBL7G',
    'active'
WHERE NOT EXISTS (SELECT 1 FROM APP_USER WHERE username = 'technician');

-- Seed SYSTEM_USER (AO/BO)
INSERT INTO APP_USER (org_unit_id, role_id, full_name, username, email, password_hash, account_status)
SELECT 
    (SELECT org_unit_id FROM ORG_UNIT WHERE unit_name = 'ICT Division - Headquarters' LIMIT 1),
    (SELECT role_id FROM APP_ROLE WHERE role_name = 'SYSTEM_USER' LIMIT 1),
    'Station Administrative Officer',
    'officer',
    'officer@railway.gov.lk',
    '$2y$10$CAEZksk8obmDZtboc3a.gOHsRzIvL07zrkxkXNnjPEJHLyrbUBL7G',
    'active'
WHERE NOT EXISTS (SELECT 1 FROM APP_USER WHERE username = 'officer');

-- DOWN
DROP TABLE IF EXISTS AUTH_TOKEN;
DELETE FROM APP_USER WHERE username IN ('admin', 'technician', 'officer');
