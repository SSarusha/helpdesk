-- Migration: 0012_20261111_track_subject_account_creator
-- Description: Record which AO/BO created each subject account.

-- UP
ALTER TABLE APP_USER
    ADD COLUMN created_by_user_id INT UNSIGNED NULL AFTER org_unit_id,
    ADD KEY idx_app_user_created_by (created_by_user_id),
    ADD CONSTRAINT fk_app_user_created_by
        FOREIGN KEY (created_by_user_id) REFERENCES APP_USER (user_id)
        ON DELETE SET NULL;

-- DOWN
ALTER TABLE APP_USER
    DROP FOREIGN KEY fk_app_user_created_by,
    DROP KEY idx_app_user_created_by,
    DROP COLUMN created_by_user_id;
