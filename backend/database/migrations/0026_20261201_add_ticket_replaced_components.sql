-- Migration: 0026_20261201_add_ticket_replaced_components.sql
-- Purpose: Store replaced component serial numbers (e.g. RAM, HDD/SSD) on resolved tickets.

-- UP
SET @tkt_replaced_stmt = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'TICKET' AND COLUMN_NAME = 'replaced_components') = 0,
    'ALTER TABLE TICKET ADD COLUMN replaced_components TEXT NULL COMMENT ''Replaced component serial numbers'' AFTER resolution_summary',
    'SET @slr_tkt_replaced_noop = 1'
);
PREPARE stmt_tkt_replaced FROM @tkt_replaced_stmt;
EXECUTE stmt_tkt_replaced;
DEALLOCATE PREPARE stmt_tkt_replaced;

-- DOWN
ALTER TABLE TICKET
    DROP COLUMN replaced_components;
