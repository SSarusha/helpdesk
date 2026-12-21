-- Migration: 0027_20261201_add_asset_transfer_pending_receipt.sql
-- Purpose: Add pending_receipt status and receipt tracking for 3-way inter-branch asset transfers.

-- UP
ALTER TABLE ASSET_TRANSFER
    MODIFY status ENUM('pending_approval', 'pending_receipt', 'completed', 'active', 'returned', 'rejected') NOT NULL;

SET @transfer_receipt_changes = CONCAT_WS(
    ', ',
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ASSET_TRANSFER' AND COLUMN_NAME = 'received_by') = 0,
        'ADD COLUMN received_by INT UNSIGNED NULL AFTER decided_at',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ASSET_TRANSFER' AND COLUMN_NAME = 'received_at') = 0,
        'ADD COLUMN received_at DATETIME NULL AFTER received_by',
        NULL
    ),
    IF(
        (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'ASSET_TRANSFER'
           AND CONSTRAINT_NAME = 'fk_asset_transfer_received_user' AND CONSTRAINT_TYPE = 'FOREIGN KEY') = 0,
        'ADD CONSTRAINT fk_asset_transfer_received_user FOREIGN KEY (received_by) REFERENCES APP_USER (user_id)',
        NULL
    )
);

SET @transfer_receipt_stmt = IF(
    COALESCE(@transfer_receipt_changes, '') = '',
    'SET @slr_transfer_receipt_noop = 1',
    CONCAT('ALTER TABLE ASSET_TRANSFER ', @transfer_receipt_changes)
);
PREPARE stmt_transfer_receipt FROM @transfer_receipt_stmt;
EXECUTE stmt_transfer_receipt;
DEALLOCATE PREPARE stmt_transfer_receipt;

-- DOWN
ALTER TABLE ASSET_TRANSFER
    DROP FOREIGN KEY fk_asset_transfer_received_user,
    DROP COLUMN received_at,
    DROP COLUMN received_by,
    MODIFY status ENUM('pending_approval', 'completed', 'active', 'returned', 'rejected') NOT NULL;
