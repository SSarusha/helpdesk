-- Migration: 0024_20261118_add_asset_reference_photos
-- Description: Store a private reference-photo filename for registered assets.

-- UP
ALTER TABLE ASSET
    ADD COLUMN asset_photo_path VARCHAR(255) NULL AFTER printer_duplex;

-- DOWN
ALTER TABLE ASSET
    DROP COLUMN asset_photo_path;
