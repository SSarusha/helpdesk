-- Migration: 0024_20261201_branch_intercom_multi_network_and_optional_reporter.sql
-- Purpose: Add 4-digit intercom extension to ORG_UNIT, support multiple internet/data connections
--          per branch via BRANCH_NETWORK_CONNECTION, extend BRANCH_NETWORK_HISTORY, and make
--          TICKET.affected_worker_name optional.

-- UP
SET @org_unit_intercom_stmt = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ORG_UNIT' AND COLUMN_NAME = 'intercom_extension') = 0,
    'ALTER TABLE ORG_UNIT ADD COLUMN intercom_extension VARCHAR(4) NULL COMMENT ''4-digit internal intercom extension'' AFTER contact_phone',
    'SET @slr_intercom_noop = 1'
);
PREPARE stmt_intercom FROM @org_unit_intercom_stmt;
EXECUTE stmt_intercom;
DEALLOCATE PREPARE stmt_intercom;

CREATE TABLE IF NOT EXISTS BRANCH_NETWORK_CONNECTION (
    connection_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    org_unit_id INT UNSIGNED NOT NULL,
    connection_number VARCHAR(100) NOT NULL,
    service_provider ENUM('slt', 'dialog', 'mobitel', 'hutch') NOT NULL,
    connection_type ENUM('fiber_optic', 'wan', 'lan', 'wifi') NULL,
    package_name VARCHAR(255) NOT NULL,
    reload_date DATE NOT NULL,
    expiry_date DATE NOT NULL,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_branch_network_conn_org_expiry (org_unit_id, expiry_date),
    KEY idx_branch_network_conn_updated_by (updated_by),
    CONSTRAINT fk_branch_network_conn_org_unit
        FOREIGN KEY (org_unit_id) REFERENCES ORG_UNIT (org_unit_id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_branch_network_conn_updated_by
        FOREIGN KEY (updated_by) REFERENCES APP_USER (user_id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO BRANCH_NETWORK_CONNECTION (
    org_unit_id,
    connection_number,
    service_provider,
    connection_type,
    package_name,
    reload_date,
    expiry_date,
    updated_by,
    updated_at
)
SELECT
    o.org_unit_id,
    CONCAT('LEGACY-', o.org_unit_id),
    'slt',
    o.network_connection_type,
    o.network_package,
    COALESCE(o.network_package_reload_date, CURRENT_DATE),
    COALESCE(o.network_package_expiry_date, CURRENT_DATE),
    o.network_package_updated_by,
    COALESCE(o.network_package_updated_at, CURRENT_TIMESTAMP)
FROM ORG_UNIT o
WHERE o.network_package IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM BRANCH_NETWORK_CONNECTION c WHERE c.org_unit_id = o.org_unit_id
  );

SET @history_conn_changes = CONCAT_WS(
    ', ',
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'BRANCH_NETWORK_HISTORY' AND COLUMN_NAME = 'connection_id') = 0,
        'ADD COLUMN connection_id INT UNSIGNED NULL AFTER org_unit_id',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'BRANCH_NETWORK_HISTORY' AND COLUMN_NAME = 'connection_number') = 0,
        'ADD COLUMN connection_number VARCHAR(100) NULL AFTER connection_id',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'BRANCH_NETWORK_HISTORY' AND COLUMN_NAME = 'service_provider') = 0,
        'ADD COLUMN service_provider ENUM(''slt'', ''dialog'', ''mobitel'', ''hutch'') NULL AFTER connection_number',
        NULL
    ),
    'MODIFY COLUMN connection_type ENUM(''fiber_optic'', ''wan'', ''lan'', ''wifi'') NULL'
);

SET @history_conn_stmt = CONCAT('ALTER TABLE BRANCH_NETWORK_HISTORY ', @history_conn_changes);
PREPARE stmt_history_conn FROM @history_conn_stmt;
EXECUTE stmt_history_conn;
DEALLOCATE PREPARE stmt_history_conn;

ALTER TABLE TICKET
    MODIFY COLUMN affected_worker_name VARCHAR(150) NULL;

-- DOWN
ALTER TABLE TICKET
    MODIFY COLUMN affected_worker_name VARCHAR(150) NOT NULL;

ALTER TABLE BRANCH_NETWORK_HISTORY
    DROP COLUMN service_provider,
    DROP COLUMN connection_number,
    DROP COLUMN connection_id;

DROP TABLE IF EXISTS BRANCH_NETWORK_CONNECTION;

ALTER TABLE ORG_UNIT
    DROP COLUMN intercom_extension;
