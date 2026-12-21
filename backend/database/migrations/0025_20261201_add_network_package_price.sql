-- Migration: 0025_20261201_add_network_package_price.sql
-- Purpose: Add package_price to BRANCH_NETWORK_CONNECTION and BRANCH_NETWORK_HISTORY.

-- UP
SET @conn_price_stmt = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'BRANCH_NETWORK_CONNECTION' AND COLUMN_NAME = 'package_price') = 0,
    'ALTER TABLE BRANCH_NETWORK_CONNECTION ADD COLUMN package_price DECIMAL(10, 2) NULL AFTER package_name',
    'SET @slr_conn_price_noop = 1'
);
PREPARE stmt_conn_price FROM @conn_price_stmt;
EXECUTE stmt_conn_price;
DEALLOCATE PREPARE stmt_conn_price;

SET @hist_price_stmt = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'BRANCH_NETWORK_HISTORY' AND COLUMN_NAME = 'package_price') = 0,
    'ALTER TABLE BRANCH_NETWORK_HISTORY ADD COLUMN package_price DECIMAL(10, 2) NULL AFTER package_name',
    'SET @slr_hist_price_noop = 1'
);
PREPARE stmt_hist_price FROM @hist_price_stmt;
EXECUTE stmt_hist_price;
DEALLOCATE PREPARE stmt_hist_price;

-- DOWN
ALTER TABLE BRANCH_NETWORK_HISTORY
    DROP COLUMN package_price;

ALTER TABLE BRANCH_NETWORK_CONNECTION
    DROP COLUMN package_price;
