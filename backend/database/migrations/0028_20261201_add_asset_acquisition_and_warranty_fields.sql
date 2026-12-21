-- Migration: 0028_20261201_add_asset_acquisition_and_warranty_fields.sql
-- Purpose: Add acquisition_condition (Brand New / Used), acquisition_remark, purchasing_date,
--          warranty_period_months, and branch_received_date to ASSET.

-- UP
SET @asset_acq_changes = CONCAT_WS(
    ', ',
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ASSET' AND COLUMN_NAME = 'purchasing_date') = 0,
        'ADD COLUMN purchasing_date DATE NULL AFTER warranty_expiry_date',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ASSET' AND COLUMN_NAME = 'warranty_period_months') = 0,
        'ADD COLUMN warranty_period_months SMALLINT UNSIGNED NULL AFTER purchasing_date',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ASSET' AND COLUMN_NAME = 'branch_received_date') = 0,
        'ADD COLUMN branch_received_date DATE NULL AFTER warranty_period_months',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ASSET' AND COLUMN_NAME = 'acquisition_condition') = 0,
        'ADD COLUMN acquisition_condition ENUM(''brand_new'', ''used'') NULL AFTER current_condition',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ASSET' AND COLUMN_NAME = 'acquisition_remark') = 0,
        'ADD COLUMN acquisition_remark TEXT NULL AFTER acquisition_condition',
        NULL
    )
);

SET @asset_acq_stmt = IF(
    COALESCE(@asset_acq_changes, '') = '',
    'SET @slr_asset_acq_noop = 1',
    CONCAT('ALTER TABLE ASSET ', @asset_acq_changes)
);
PREPARE stmt_asset_acq FROM @asset_acq_stmt;
EXECUTE stmt_asset_acq;
DEALLOCATE PREPARE stmt_asset_acq;

-- DOWN
ALTER TABLE ASSET
    DROP COLUMN acquisition_remark,
    DROP COLUMN acquisition_condition,
    DROP COLUMN branch_received_date,
    DROP COLUMN warranty_period_months,
    DROP COLUMN purchasing_date;
