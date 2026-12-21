-- =====================================================================
-- Migration: 0008_20261104_seed_slr_official_org_hierarchy
-- Description: Seed Sri Lanka Railways official organizational structure
--              including the 8 Sub-Departments, Executive Directorate,
--              Specialized Units, and 14 Administrative Branches under
--              Director (Admin), supporting arbitrary N-level nesting.
-- =====================================================================

-- UP
-- 1. Insert 8 Core Sub-Departments (Top-Level)
INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status) VALUES
(NULL, 'Chief Accountant\'s Sub-Department', 'sub_department', 'active'),
(NULL, 'Commercial Superintendent\'s Sub-Department', 'sub_department', 'active'),
(NULL, 'Chief Engineer – Motive Power', 'sub_department', 'active'),
(NULL, 'Chief Engineer – Way & Works', 'sub_department', 'active'),
(NULL, 'Chief Engineer – Signal & Telecommunication', 'sub_department', 'active'),
(NULL, 'Superintendent of Railway Stores', 'sub_department', 'active'),
(NULL, 'Chief Mechanical Engineer\'s Sub-Department', 'sub_department', 'active'),
(NULL, 'Transportation Sub-Department', 'sub_department', 'active');

-- 2. Insert GMR Office (Top-Level Executive Division)
INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status) VALUES
(NULL, 'GMR office', 'division', 'active');

-- 3. Insert Specialized Units under GMR Office
INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Railway Pro. Service', 'unit', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'GMR office' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Sales and Marketing Unit', 'unit', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'GMR office' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Internal Audit Unit', 'unit', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'GMR office' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'German Tech.', 'unit', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'GMR office' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'ROTMI', 'unit', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'GMR office' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Planning Unit', 'unit', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'GMR office' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'P.C.O. Unit', 'unit', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'GMR office' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Flying Squad Unit', 'unit', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'GMR office' LIMIT 1;

-- 4. Insert Additional General Managers (AGMs) under GMR Office
INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'AGM (Administration)', 'division', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'GMR office' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'AGM (Operation)', 'division', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'GMR office' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'AGM (Mechanical)', 'division', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'GMR office' LIMIT 1;

-- 5. Insert DGM (Administration) under AGM (Administration)
INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'DGM (Administration)', 'division', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'AGM (Administration)' LIMIT 1;

-- 6. Insert Director (Admin) under DGM (Administration)
INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Director (Admin)', 'division', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'DGM (Administration)' LIMIT 1;

-- 7. Insert 14 Administrative Branches under Director (Admin)
INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Appointment Branch (I & II)', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Transfer Branch', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Disciplinary Branch', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Employee Relations Branch', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Legal Branch', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Pension Branch', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'General Adm. Branch', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'General Adm. Branch (II)', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Coordination Secretary', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Dispatch Branch', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Establishment Branch', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Translator Branch', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Cabinet Branch', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT u.org_unit_id, 'Training Branch', 'branch', 'active' FROM ORG_UNIT u WHERE u.unit_name = 'Director (Admin)' LIMIT 1;

-- 8. Connect existing sample operating facilities to their official parent Sub-Departments
UPDATE ORG_UNIT 
SET parent_org_unit_id = (SELECT u.org_unit_id FROM (SELECT org_unit_id FROM ORG_UNIT WHERE unit_name = 'Chief Mechanical Engineer\'s Sub-Department' LIMIT 1) u)
WHERE unit_name = 'Ratmalana Locomotive Workshop';

UPDATE ORG_UNIT 
SET parent_org_unit_id = (SELECT u.org_unit_id FROM (SELECT org_unit_id FROM ORG_UNIT WHERE unit_name = 'Transportation Sub-Department' LIMIT 1) u)
WHERE unit_name IN ('Colombo Fort Operating Facility', 'Maradana Operating Facility', 'Kandy Operating Facility', 'Galle Operating Facility');

-- DOWN
SET FOREIGN_KEY_CHECKS = 0;

-- Reset sample facilities parent to NULL
UPDATE ORG_UNIT 
SET parent_org_unit_id = NULL
WHERE unit_name IN ('Ratmalana Locomotive Workshop', 'Colombo Fort Operating Facility', 'Maradana Operating Facility', 'Kandy Operating Facility', 'Galle Operating Facility');

-- Remove 14 Administrative Branches
DELETE FROM ORG_UNIT WHERE unit_name IN (
    'Appointment Branch (I & II)', 'Transfer Branch', 'Disciplinary Branch', 'Employee Relations Branch',
    'Legal Branch', 'Pension Branch', 'General Adm. Branch', 'General Adm. Branch (II)',
    'Coordination Secretary', 'Dispatch Branch', 'Establishment Branch', 'Translator Branch',
    'Cabinet Branch', 'Training Branch'
);

-- Remove Director (Admin) & DGM (Administration)
DELETE FROM ORG_UNIT WHERE unit_name = 'Director (Admin)';
DELETE FROM ORG_UNIT WHERE unit_name = 'DGM (Administration)';

-- Remove AGMs and Specialized Units
DELETE FROM ORG_UNIT WHERE unit_name IN (
    'AGM (Administration)', 'AGM (Operation)', 'AGM (Mechanical)',
    'Railway Pro. Service', 'Sales and Marketing Unit', 'Internal Audit Unit',
    'German Tech.', 'ROTMI', 'Planning Unit', 'P.C.O. Unit', 'Flying Squad Unit'
);

-- Remove GMR Office
DELETE FROM ORG_UNIT WHERE unit_name = 'GMR office';

-- Remove 8 Sub-Departments
DELETE FROM ORG_UNIT WHERE unit_name IN (
    'Chief Accountant\'s Sub-Department',
    'Commercial Superintendent\'s Sub-Department',
    'Chief Engineer – Motive Power',
    'Chief Engineer – Way & Works',
    'Chief Engineer – Signal & Telecommunication',
    'Superintendent of Railway Stores',
    'Chief Mechanical Engineer\'s Sub-Department',
    'Transportation Sub-Department'
);

SET FOREIGN_KEY_CHECKS = 1;
