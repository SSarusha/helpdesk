-- Seed / Restore Script: Official SLR Sub-Departments & General Manager's Office Branches
-- Usage:
--   1. phpMyAdmin: Select the `slr_ict_support` database -> Import -> Choose this file -> Go.
--   2. MySQL CLI:  mysql -u root slr_ict_support < backend/database/seeds/slr_subdepartments_and_branches.sql
--   3. CLI runner: .\backend\bin\restore_org_units.bat  (or php backend/bin/restore_org_units.php)
--
-- This script is idempotent and non-destructive:
--   - Restores all 9 root SLR Sub-Departments and all 29 Divisions / Branches / Units
--     under General Manager's Office (#1 GMR office through #29 ICT Branch).
--   - Preserves org_unit_id = 1 for ICT Branch so baseline APP_USER rows (1..4) stay valid.
--   - Preserves existing personnel, assets, tickets, maintenance records, and custom units.

-- 1. Remove the unreferenced legacy duplicate 'ICT Division - Headquarters' row (org_unit_id = 2) if safe
SET @id2_refs = (
    (SELECT COUNT(*) FROM ORG_UNIT WHERE parent_org_unit_id = 2) +
    (SELECT COUNT(*) FROM APP_USER WHERE org_unit_id = 2) +
    (SELECT COUNT(*) FROM ASSET WHERE home_org_unit_id = 2 OR current_location_org_unit_id = 2) +
    (SELECT COUNT(*) FROM MAINTENANCE_VISIT WHERE location_org_unit_id = 2) +
    (SELECT COUNT(*) FROM SERVICE_JOB WHERE section_org_unit_id = 2)
);

DELETE FROM ORG_UNIT
WHERE org_unit_id = 2
  AND unit_name = 'ICT Division - Headquarters'
  AND @id2_refs = 0;

-- 2. Reserve org_unit_id = 1 for ICT Branch if ORG_UNIT was emptied before seeding
SET @has_id1 = (SELECT COUNT(*) FROM ORG_UNIT WHERE org_unit_id = 1);
SET @has_any_ict_branch = (SELECT COUNT(*) FROM ORG_UNIT WHERE unit_name = 'ICT Branch');

INSERT INTO ORG_UNIT (org_unit_id, parent_org_unit_id, unit_name, unit_type, status)
SELECT 1, NULL, 'ICT Branch', 'branch', 'active'
FROM DUAL
WHERE @has_id1 = 0
  AND @has_any_ict_branch = 0;

-- 3. Ensure all 9 official SLR Sub-Departments exist at root level (parent_org_unit_id IS NULL)
INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT NULL, seed.unit_name, 'sub_department', 'active'
FROM (
    SELECT 'General Manager\'s Office' AS unit_name
    UNION ALL SELECT 'Chief Accountant\'s Sub-Department'
    UNION ALL SELECT 'Commercial Superintendent\'s Sub-Department'
    UNION ALL SELECT 'Chief Engineer – Motive Power'
    UNION ALL SELECT 'Chief Engineer – Way & Works'
    UNION ALL SELECT 'Chief Engineer – Signal & Telecommunication'
    UNION ALL SELECT 'Superintendent of Railway Stores'
    UNION ALL SELECT 'Chief Mechanical Engineer\'s Sub-Department'
    UNION ALL SELECT 'Transportation Sub-Department'
) AS seed
WHERE NOT EXISTS (
    SELECT 1 FROM ORG_UNIT o
    WHERE o.parent_org_unit_id IS NULL
      AND o.unit_name = seed.unit_name
);

SET @gm_office_id = (
    SELECT org_unit_id
    FROM ORG_UNIT
    WHERE parent_org_unit_id IS NULL
      AND unit_name = 'General Manager\'s Office'
    LIMIT 1
);

-- 4. Attach / convert legacy org_unit_id = 1 ('ICT Division - Headquarters' or 'ICT Branch') under General Manager's Office
SET @has_ict_under_gm = (
    SELECT COUNT(*)
    FROM ORG_UNIT
    WHERE parent_org_unit_id = @gm_office_id
      AND unit_name = 'ICT Branch'
);

UPDATE ORG_UNIT
SET unit_name = 'ICT Branch',
    unit_type = 'branch',
    parent_org_unit_id = @gm_office_id,
    status = 'active'
WHERE org_unit_id = 1
  AND unit_name IN ('ICT Division - Headquarters', 'ICT Branch')
  AND @gm_office_id IS NOT NULL
  AND @has_ict_under_gm = 0;

-- 5. Re-parent any existing #1..#28 Divisions / Branches / Units cleanly under General Manager's Office
UPDATE ORG_UNIT
SET parent_org_unit_id = @gm_office_id,
    unit_type = CASE
        WHEN unit_name IN (
            'GMR office',
            'AGM (Administration)',
            'AGM (Operation)',
            'AGM (Mechanical)',
            'DGM (Administration)',
            'Director (Admin)'
        ) THEN 'division'
        WHEN unit_name IN (
            'Railway Pro. Service',
            'Sales and Marketing Unit',
            'Internal Audit Unit',
            'German Tech.',
            'ROTMI',
            'Planning Unit',
            'P.C.O. Unit',
            'Flying Squad Unit'
        ) THEN 'unit'
        ELSE 'branch'
    END,
    status = 'active'
WHERE @gm_office_id IS NOT NULL
  AND unit_name IN (
      'GMR office',
      'AGM (Administration)',
      'AGM (Operation)',
      'AGM (Mechanical)',
      'DGM (Administration)',
      'Director (Admin)',
      'Appointment Branch (I & II)',
      'Transfer Branch',
      'Disciplinary Branch',
      'Employee Relations Branch',
      'Legal Branch',
      'Pension Branch',
      'General Adm. Branch',
      'General Adm. Branch (II)',
      'Coordination Secretary',
      'Dispatch Branch',
      'Establishment Branch',
      'Translator Branch',
      'Cabinet Branch',
      'Training Branch',
      'Railway Pro. Service',
      'Sales and Marketing Unit',
      'Internal Audit Unit',
      'German Tech.',
      'ROTMI',
      'Planning Unit',
      'P.C.O. Unit',
      'Flying Squad Unit'
  )
  AND (parent_org_unit_id IS NULL OR parent_org_unit_id != @gm_office_id)
  AND NOT EXISTS (
      SELECT 1 FROM (
          SELECT unit_name AS existing_name
          FROM ORG_UNIT
          WHERE parent_org_unit_id = @gm_office_id
      ) existing
      WHERE existing.existing_name = ORG_UNIT.unit_name
  );

-- 6. Insert any of the 29 Divisions / Branches / Units not yet present under General Manager's Office
INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status)
SELECT @gm_office_id, seed.unit_name, seed.unit_type, 'active'
FROM (
    SELECT 'GMR office' AS unit_name, 'division' AS unit_type
    UNION ALL SELECT 'AGM (Administration)', 'division'
    UNION ALL SELECT 'AGM (Operation)', 'division'
    UNION ALL SELECT 'AGM (Mechanical)', 'division'
    UNION ALL SELECT 'DGM (Administration)', 'division'
    UNION ALL SELECT 'Director (Admin)', 'division'
    UNION ALL SELECT 'Appointment Branch (I & II)', 'branch'
    UNION ALL SELECT 'Transfer Branch', 'branch'
    UNION ALL SELECT 'Disciplinary Branch', 'branch'
    UNION ALL SELECT 'Employee Relations Branch', 'branch'
    UNION ALL SELECT 'Legal Branch', 'branch'
    UNION ALL SELECT 'Pension Branch', 'branch'
    UNION ALL SELECT 'General Adm. Branch', 'branch'
    UNION ALL SELECT 'General Adm. Branch (II)', 'branch'
    UNION ALL SELECT 'Coordination Secretary', 'branch'
    UNION ALL SELECT 'Dispatch Branch', 'branch'
    UNION ALL SELECT 'Establishment Branch', 'branch'
    UNION ALL SELECT 'Translator Branch', 'branch'
    UNION ALL SELECT 'Cabinet Branch', 'branch'
    UNION ALL SELECT 'Training Branch', 'branch'
    UNION ALL SELECT 'Railway Pro. Service', 'unit'
    UNION ALL SELECT 'Sales and Marketing Unit', 'unit'
    UNION ALL SELECT 'Internal Audit Unit', 'unit'
    UNION ALL SELECT 'German Tech.', 'unit'
    UNION ALL SELECT 'ROTMI', 'unit'
    UNION ALL SELECT 'Planning Unit', 'unit'
    UNION ALL SELECT 'P.C.O. Unit', 'unit'
    UNION ALL SELECT 'Flying Squad Unit', 'unit'
    UNION ALL SELECT 'ICT Branch', 'branch'
) AS seed
WHERE @gm_office_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM ORG_UNIT o
      WHERE o.parent_org_unit_id = @gm_office_id
        AND o.unit_name = seed.unit_name
  );
