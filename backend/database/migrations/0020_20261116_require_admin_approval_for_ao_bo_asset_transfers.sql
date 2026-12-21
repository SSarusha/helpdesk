-- Migration: 0020_20261116_require_admin_approval_for_ao_bo_asset_transfers.sql
-- Purpose: Keep AO/BO asset transfers pending until an Admin approves or rejects them.

-- UP
ALTER TABLE ASSET_TRANSFER
    MODIFY status ENUM('pending_approval', 'completed', 'active', 'returned', 'rejected') NOT NULL,
    MODIFY transferred_at DATETIME NULL DEFAULT NULL,
    ADD COLUMN requested_at DATETIME NULL AFTER transferred_by,
    ADD COLUMN decision_by INT UNSIGNED NULL AFTER returned_by,
    ADD COLUMN decided_at DATETIME NULL AFTER decision_by,
    ADD CONSTRAINT fk_asset_transfer_decision_user
        FOREIGN KEY (decision_by) REFERENCES APP_USER (user_id),
    ADD INDEX idx_asset_transfer_pending (status, requested_at);

UPDATE ASSET_TRANSFER
SET requested_at = COALESCE(transferred_at, CURRENT_TIMESTAMP)
WHERE requested_at IS NULL;

ALTER TABLE ASSET_TRANSFER
    MODIFY requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- DOWN
-- Intentionally irreversible: rolling back would erase request and decision history or misrepresent
-- pending/rejected requests as completed transfers. Archive and resolve these records before designing
-- a project-specific rollback.
