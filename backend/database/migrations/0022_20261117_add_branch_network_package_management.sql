-- Migration: 0022_20261117_add_branch_network_package_management.sql
-- Purpose: Store a branch's current network connection and package renewal details.

-- UP
SET @org_unit_network_changes = CONCAT_WS(
    ', ',
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ORG_UNIT' AND COLUMN_NAME = 'network_connection_type') = 0,
        'ADD COLUMN network_connection_type ENUM(''fiber_optic'', ''wan'', ''lan'', ''wifi'') NULL AFTER network_info',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ORG_UNIT' AND COLUMN_NAME = 'network_package') = 0,
        'ADD COLUMN network_package VARCHAR(255) NULL AFTER network_connection_type',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ORG_UNIT' AND COLUMN_NAME = 'network_package_reload_date') = 0,
        'ADD COLUMN network_package_reload_date DATE NULL AFTER network_package',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ORG_UNIT' AND COLUMN_NAME = 'network_package_expiry_date') = 0,
        'ADD COLUMN network_package_expiry_date DATE NULL AFTER network_package_reload_date',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ORG_UNIT' AND COLUMN_NAME = 'network_package_updated_by') = 0,
        'ADD COLUMN network_package_updated_by INT UNSIGNED NULL AFTER network_package_expiry_date',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ORG_UNIT' AND COLUMN_NAME = 'network_package_updated_at') = 0,
        'ADD COLUMN network_package_updated_at DATETIME NULL AFTER network_package_updated_by',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ORG_UNIT' AND INDEX_NAME = 'idx_org_unit_network_updated_by') = 0,
        'ADD KEY idx_org_unit_network_updated_by (network_package_updated_by)',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'ORG_UNIT'
             AND CONSTRAINT_NAME = 'fk_org_unit_network_updated_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY') = 0,
        'ADD CONSTRAINT fk_org_unit_network_updated_by FOREIGN KEY (network_package_updated_by) REFERENCES APP_USER (user_id) ON DELETE SET NULL',
        NULL
    )
);

SET @org_unit_network_statement = IF(
    COALESCE(@org_unit_network_changes, '') = '',
    'SET @slr_network_migration_noop = 1',
    CONCAT('ALTER TABLE ORG_UNIT ', @org_unit_network_changes)
);
PREPARE slr_network_migration_stmt FROM @org_unit_network_statement;
EXECUTE slr_network_migration_stmt;
DEALLOCATE PREPARE slr_network_migration_stmt;

-- DOWN
ALTER TABLE ORG_UNIT
    DROP FOREIGN KEY fk_org_unit_network_updated_by,
    DROP KEY idx_org_unit_network_updated_by,
    DROP COLUMN network_package_updated_at,
    DROP COLUMN network_package_updated_by,
    DROP COLUMN network_package_expiry_date,
    DROP COLUMN network_package_reload_date,
    DROP COLUMN network_package,
    DROP COLUMN network_connection_type;
