-- Migration: 0009_20261105_add_ticket_soft_deletion
-- Description: Allow ticket submitters to hide eligible tickets while retaining audit history.

-- UP
ALTER TABLE TICKET
    ADD COLUMN deleted_at DATETIME NULL AFTER updated_at,
    ADD COLUMN deleted_by INT UNSIGNED NULL AFTER deleted_at,
    ADD CONSTRAINT fk_ticket_deleted_by
        FOREIGN KEY (deleted_by) REFERENCES APP_USER (user_id),
    ADD INDEX idx_ticket_deleted_at (deleted_at);

-- DOWN
ALTER TABLE TICKET
    DROP FOREIGN KEY fk_ticket_deleted_by,
    DROP INDEX idx_ticket_deleted_at,
    DROP COLUMN deleted_by,
    DROP COLUMN deleted_at;
