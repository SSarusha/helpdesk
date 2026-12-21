-- Migration: 0006_20261030_add_subject_department_review
-- Description: Add department-scoped SUBJECT accounts and AO/BO ticket approval.
-- Historical compatibility: migrate.php maps the former 0005 filename to this version
-- when it is already recorded in schema_migrations.

-- UP
INSERT IGNORE INTO APP_ROLE (role_name, description)
VALUES ('SUBJECT', 'Department staff who submit and track their own ICT support tickets.');

UPDATE APP_ROLE
SET description = 'AO/BO who manages subject accounts, reviews department tickets, submits tickets, and tracks resolutions.'
WHERE role_name = 'SYSTEM_USER';

ALTER TABLE TICKET
    ADD COLUMN department_review_status ENUM('not_required', 'pending', 'accepted', 'rejected')
        NOT NULL DEFAULT 'not_required' AFTER acceptance_status,
    ADD COLUMN department_reviewed_by INT UNSIGNED NULL AFTER department_review_status,
    ADD COLUMN department_reviewed_at DATETIME NULL AFTER department_reviewed_by,
    ADD COLUMN department_review_reason TEXT NULL AFTER department_reviewed_at,
    ADD CONSTRAINT fk_ticket_department_reviewer
        FOREIGN KEY (department_reviewed_by) REFERENCES APP_USER (user_id),
    ADD INDEX idx_ticket_department_review (department_review_status, created_at);

-- DOWN
ALTER TABLE TICKET
    DROP FOREIGN KEY fk_ticket_department_reviewer,
    DROP INDEX idx_ticket_department_review,
    DROP COLUMN department_review_reason,
    DROP COLUMN department_reviewed_at,
    DROP COLUMN department_reviewed_by,
    DROP COLUMN department_review_status;

DELETE FROM APP_ROLE
WHERE role_name = 'SUBJECT'
  AND NOT EXISTS (
      SELECT 1 FROM APP_USER WHERE APP_USER.role_id = APP_ROLE.role_id
  );

UPDATE APP_ROLE
SET description = 'AO/BO who submits tickets and tracks resolutions on behalf of railway workers.'
WHERE role_name = 'SYSTEM_USER';
