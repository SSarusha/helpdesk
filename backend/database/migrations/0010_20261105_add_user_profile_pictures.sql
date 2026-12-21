-- Migration: 0010_20261105_add_user_profile_pictures
-- Description: Store a private profile image reference for each application user.

-- UP
ALTER TABLE APP_USER
    ADD COLUMN profile_picture_path VARCHAR(255) NULL AFTER email;

-- DOWN
ALTER TABLE APP_USER
    DROP COLUMN profile_picture_path;
