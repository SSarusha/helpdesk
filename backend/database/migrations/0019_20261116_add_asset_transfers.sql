-- Migration: 0019_20261116_add_asset_transfers.sql
-- Purpose: Record permanent and temporary asset transfers with return and expiry tracking.

-- UP
CREATE TABLE ASSET_TRANSFER (
    asset_transfer_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    transfer_type ENUM('permanent', 'temporary') NOT NULL,
    status ENUM('completed', 'active', 'returned') NOT NULL,
    source_org_unit_id INT UNSIGNED NOT NULL,
    source_location_org_unit_id INT UNSIGNED NOT NULL,
    destination_org_unit_id INT UNSIGNED NOT NULL,
    transferred_by INT UNSIGNED NOT NULL,
    transferred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    due_date DATE NULL,
    returned_at DATETIME NULL,
    returned_by INT UNSIGNED NULL,
    expiry_notified_at DATETIME NULL,
    FOREIGN KEY (asset_id) REFERENCES ASSET (asset_id),
    FOREIGN KEY (source_org_unit_id) REFERENCES ORG_UNIT (org_unit_id),
    FOREIGN KEY (source_location_org_unit_id) REFERENCES ORG_UNIT (org_unit_id),
    FOREIGN KEY (destination_org_unit_id) REFERENCES ORG_UNIT (org_unit_id),
    FOREIGN KEY (transferred_by) REFERENCES APP_USER (user_id),
    FOREIGN KEY (returned_by) REFERENCES APP_USER (user_id),
    INDEX idx_asset_transfer_asset_date (asset_id, transferred_at),
    INDEX idx_asset_transfer_expiry (status, transfer_type, due_date, expiry_notified_at),
    INDEX idx_asset_transfer_destination (destination_org_unit_id, status)
) ENGINE=InnoDB;

-- DOWN
-- DROP TABLE ASSET_TRANSFER;
