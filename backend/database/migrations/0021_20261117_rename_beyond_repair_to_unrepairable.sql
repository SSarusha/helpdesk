-- Migration: 0021_20261117_rename_beyond_repair_to_unrepairable.sql
-- Description: Rename hardware condition enum 'beyond_repair' to 'unrepairable' across ASSET, ASSET_CONDITION_HISTORY, and TICKET_INSPECTION

-- UP
ALTER TABLE ASSET
    MODIFY COLUMN current_condition ENUM('working', 'faulty', 'beyond_repair', 'unrepairable', 'unknown') NOT NULL DEFAULT 'unknown';

UPDATE ASSET
SET current_condition = 'unrepairable'
WHERE current_condition = 'beyond_repair';

ALTER TABLE ASSET
    MODIFY COLUMN current_condition ENUM('working', 'faulty', 'unrepairable', 'unknown') NOT NULL DEFAULT 'unknown';

ALTER TABLE ASSET_CONDITION_HISTORY
    MODIFY COLUMN condition_value ENUM('working', 'faulty', 'beyond_repair', 'unrepairable', 'unknown') NOT NULL;

UPDATE ASSET_CONDITION_HISTORY
SET condition_value = 'unrepairable'
WHERE condition_value = 'beyond_repair';

ALTER TABLE ASSET_CONDITION_HISTORY
    MODIFY COLUMN condition_value ENUM('working', 'faulty', 'unrepairable', 'unknown') NOT NULL;

ALTER TABLE TICKET_INSPECTION
    MODIFY COLUMN observed_condition ENUM('working', 'degraded', 'faulty', 'critical', 'beyond_repair', 'unrepairable') NOT NULL DEFAULT 'faulty';

UPDATE TICKET_INSPECTION
SET observed_condition = 'unrepairable'
WHERE observed_condition = 'beyond_repair';

ALTER TABLE TICKET_INSPECTION
    MODIFY COLUMN observed_condition ENUM('working', 'degraded', 'faulty', 'critical', 'unrepairable') NOT NULL DEFAULT 'faulty';

-- DOWN
ALTER TABLE TICKET_INSPECTION
    MODIFY COLUMN observed_condition ENUM('working', 'degraded', 'faulty', 'critical', 'beyond_repair', 'unrepairable') NOT NULL DEFAULT 'faulty';

UPDATE TICKET_INSPECTION
SET observed_condition = 'beyond_repair'
WHERE observed_condition = 'unrepairable';

ALTER TABLE TICKET_INSPECTION
    MODIFY COLUMN observed_condition ENUM('working', 'degraded', 'faulty', 'critical', 'beyond_repair') NOT NULL DEFAULT 'faulty';

ALTER TABLE ASSET_CONDITION_HISTORY
    MODIFY COLUMN condition_value ENUM('working', 'faulty', 'beyond_repair', 'unrepairable', 'unknown') NOT NULL;

UPDATE ASSET_CONDITION_HISTORY
SET condition_value = 'beyond_repair'
WHERE condition_value = 'unrepairable';

ALTER TABLE ASSET_CONDITION_HISTORY
    MODIFY COLUMN condition_value ENUM('working', 'faulty', 'beyond_repair', 'unknown') NOT NULL;

ALTER TABLE ASSET
    MODIFY COLUMN current_condition ENUM('working', 'faulty', 'beyond_repair', 'unrepairable', 'unknown') NOT NULL DEFAULT 'unknown';

UPDATE ASSET
SET current_condition = 'beyond_repair'
WHERE current_condition = 'unrepairable';

ALTER TABLE ASSET
    MODIFY COLUMN current_condition ENUM('working', 'faulty', 'beyond_repair', 'unknown') NOT NULL DEFAULT 'unknown';
