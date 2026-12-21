-- Migration: 0007_20261103_org_unit_metadata_and_user_profile_expansion
-- Description: Extends ORG_UNIT with rich contact/network metadata to support Department,
--              Branch, and Sub-Department management. Extends APP_USER with personnel
--              profile fields (employee number, designation, contact number, joined date,
--              retired date). Existing data and foreign keys are fully preserved.

-- UP
ALTER TABLE ORG_UNIT
    ADD COLUMN address       VARCHAR(255) NULL COMMENT 'Physical office / building address'           AFTER status,
    ADD COLUMN contact_phone VARCHAR(50)  NULL COMMENT 'Main department or branch telephone number'   AFTER address,
    ADD COLUMN contact_email VARCHAR(150) NULL COMMENT 'Official contact e-mail address'              AFTER contact_phone,
    ADD COLUMN network_info  TEXT         NULL COMMENT 'IP range, VLAN, switch port, node details'    AFTER contact_email,
    ADD COLUMN head_of_unit  VARCHAR(150) NULL COMMENT 'Name or designation of department/branch head' AFTER network_info,
    ADD COLUMN notes         TEXT         NULL COMMENT 'Free-form administrative notes'               AFTER head_of_unit;

ALTER TABLE APP_USER
    ADD COLUMN employee_number VARCHAR(50)  NULL COMMENT 'Official SLR employee / service number'       AFTER org_unit_id,
    ADD COLUMN designation     VARCHAR(150) NULL COMMENT 'Job title or post (e.g. Administrative Officer)' AFTER employee_number,
    ADD COLUMN contact_number  VARCHAR(50)  NULL COMMENT 'Direct mobile or office extension'            AFTER designation,
    ADD COLUMN joined_date     DATE         NULL COMMENT 'Date of service commencement'                  AFTER contact_number,
    ADD COLUMN retired_date    DATE         NULL COMMENT 'NULL = active; set = retired (triggers inactive)' AFTER joined_date;

ALTER TABLE APP_USER
    ADD UNIQUE KEY uq_user_employee_number (employee_number);

-- DOWN
ALTER TABLE APP_USER
    DROP KEY uq_user_employee_number;

ALTER TABLE APP_USER
    DROP COLUMN retired_date,
    DROP COLUMN joined_date,
    DROP COLUMN contact_number,
    DROP COLUMN designation,
    DROP COLUMN employee_number;

ALTER TABLE ORG_UNIT
    DROP COLUMN notes,
    DROP COLUMN head_of_unit,
    DROP COLUMN network_info,
    DROP COLUMN contact_email,
    DROP COLUMN contact_phone,
    DROP COLUMN address;
