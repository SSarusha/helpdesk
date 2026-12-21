-- Migration: 0011_20261111_restructure_slr_subdepartments_and_branches.sql
-- Purpose: Establish the 9 official SLR Sub-Departments at root level, reconcile General Manager's Office
--          as the first Sub-Department, place all 29 official Divisions/Branches/Units (#1 GMR office
--          through #29 ICT Branch) directly under General Manager's Office, remove the unreferenced
--          duplicate root row, and map baseline org_unit_id = 1 cleanly to ICT Branch.

-- UP
-- 1. Remove the unreferenced duplicate 'ICT Division - Headquarters' row (org_unit_id = 2) if safe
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

-- 2. Ensure all 9 official SLR Sub-Departments exist at root level (parent_org_unit_id IS NULL)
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

-- 3. Convert legacy baseline org_unit_id = 1 ('ICT Division - Headquarters') into 'ICT Branch' (#29)
--    under General Manager's Office so baseline seed accounts (IDs 1..4) and assets remain intact.
SET @has_ict_branch = (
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
  AND unit_name = 'ICT Division - Headquarters'
  AND @gm_office_id IS NOT NULL
  AND @has_ict_branch = 0;

-- 4. Re-parent existing Divisions / Branches / Units (#1..#28 from 0008) directly under General Manager's Office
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
  AND NOT EXISTS (
      SELECT 1 FROM (
          SELECT unit_name AS existing_name
          FROM ORG_UNIT
          WHERE parent_org_unit_id = @gm_office_id
      ) existing
      WHERE existing.existing_name = ORG_UNIT.unit_name
  );

-- 5. Insert any of the 29 Divisions / Branches / Units not yet present under General Manager's Office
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

-- DOWN
-- Revert General Manager's Office restructuring back toward 0008 baseline if safe
SET @gm_office_id = (
    SELECT org_unit_id
    FROM ORG_UNIT
    WHERE parent_org_unit_id IS NULL
      AND unit_name = 'General Manager\'s Office'
    LIMIT 1
);

-- 1. Restore legacy root ICT Division - Headquarters on org_unit_id = 1 if applicable
UPDATE ORG_UNIT
SET unit_name = 'ICT Division - Headquarters',
    unit_type = 'division',
    parent_org_unit_id = NULL
WHERE org_unit_id = 1
  AND unit_name = 'ICT Branch'
  AND parent_org_unit_id = @gm_office_id;

-- 2. Restore GMR office to root
UPDATE ORG_UNIT
SET parent_org_unit_id = NULL,
    unit_type = 'division'
WHERE unit_name = 'GMR office'
  AND parent_org_unit_id = @gm_office_id;

SET @gmr_id = (SELECT org_unit_id FROM ORG_UNIT WHERE unit_name = 'GMR office' AND parent_org_unit_id IS NULL LIMIT 1);

-- 3. Restore AGM divisions and GMR units under GMR office
UPDATE ORG_UNIT
SET parent_org_unit_id = @gmr_id
WHERE @gmr_id IS NOT NULL
  AND parent_org_unit_id = @gm_office_id
  AND unit_name IN (
      'AGM (Administration)',
      'AGM (Operation)',
      'AGM (Mechanical)',
      'Railway Pro. Service',
      'Sales and Marketing Unit',
      'Internal Audit Unit',
      'German Tech.',
      'ROTMI',
      'Planning Unit',
      'P.C.O. Unit',
      'Flying Squad Unit'
  );

SET @agm_admin_id = (SELECT org_unit_id FROM ORG_UNIT WHERE unit_name = 'AGM (Administration)' AND parent_org_unit_id = @gmr_id LIMIT 1);

UPDATE ORG_UNIT
SET parent_org_unit_id = @agm_admin_id
WHERE @agm_admin_id IS NOT NULL
  AND parent_org_unit_id = @gm_office_id
  AND unit_name = 'DGM (Administration)';

SET @dgm_admin_id = (SELECT org_unit_id FROM ORG_UNIT WHERE unit_name = 'DGM (Administration)' AND parent_org_unit_id = @agm_admin_id LIMIT 1);

UPDATE ORG_UNIT
SET parent_org_unit_id = @dgm_admin_id
WHERE @dgm_admin_id IS NOT NULL
  AND parent_org_unit_id = @gm_office_id
  AND unit_name = 'Director (Admin)';

SET @dir_admin_id = (SELECT org_unit_id FROM ORG_UNIT WHERE unit_name = 'Director (Admin)' AND parent_org_unit_id = @dgm_admin_id LIMIT 1);

UPDATE ORG_UNIT
SET parent_org_unit_id = @dir_admin_id
WHERE @dir_admin_id IS NOT NULL
  AND parent_org_unit_id = @gm_office_id
  AND unit_name IN (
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
      'Training Branch'
  );

-- 4. Remove General Manager's Office if completely unreferenced
SET @gm_refs = IF(@gm_office_id IS NULL, 1, (
    (SELECT COUNT(*) FROM ORG_UNIT WHERE parent_org_unit_id = @gm_office_id) +
    (SELECT COUNT(*) FROM APP_USER WHERE org_unit_id = @gm_office_id) +
    (SELECT COUNT(*) FROM ASSET WHERE home_org_unit_id = @gm_office_id OR current_location_org_unit_id = @gm_office_id) +
    (SELECT COUNT(*) FROM MAINTENANCE_VISIT WHERE location_org_unit_id = @gm_office_id) +
    (SELECT COUNT(*) FROM SERVICE_JOB WHERE section_org_unit_id = @gm_office_id)
));

DELETE FROM ORG_UNIT
WHERE org_unit_id = @gm_office_id
  AND @gm_refs = 0;

