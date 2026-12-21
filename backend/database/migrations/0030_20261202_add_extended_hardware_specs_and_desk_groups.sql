-- UP
CREATE TABLE ASSET_DESK_GROUP (
    desk_group_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    org_unit_id INT UNSIGNED NOT NULL,
    group_name VARCHAR(120) NOT NULL,
    desk_location VARCHAR(150) NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (org_unit_id) REFERENCES ORG_UNIT (org_unit_id),
    FOREIGN KEY (created_by) REFERENCES APP_USER (user_id),
    INDEX idx_desk_group_org (org_unit_id)
) ENGINE=InnoDB;

CREATE TABLE ASSET_STORAGE (
    asset_storage_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    storage_type ENUM('hdd', 'ssd', 'nvme') NOT NULL,
    capacity_gb INT UNSIGNED NOT NULL,
    sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (asset_id) REFERENCES ASSET (asset_id) ON DELETE CASCADE,
    INDEX idx_asset_storage_asset (asset_id)
) ENGINE=InnoDB;

ALTER TABLE ASSET
    ADD COLUMN desk_group_id INT UNSIGNED NULL AFTER current_location_org_unit_id,
    ADD COLUMN ram_ddr VARCHAR(20) NULL AFTER ram_gb,
    ADD COLUMN processor_generation VARCHAR(50) NULL AFTER processor_type,
    ADD CONSTRAINT fk_asset_desk_group FOREIGN KEY (desk_group_id) REFERENCES ASSET_DESK_GROUP (desk_group_id) ON DELETE SET NULL;

-- DOWN
ALTER TABLE ASSET
    DROP FOREIGN KEY fk_asset_desk_group,
    DROP COLUMN processor_generation,
    DROP COLUMN ram_ddr,
    DROP COLUMN desk_group_id;

DROP TABLE IF EXISTS ASSET_STORAGE;
DROP TABLE IF EXISTS ASSET_DESK_GROUP;
