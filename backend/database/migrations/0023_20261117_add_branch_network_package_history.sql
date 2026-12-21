-- Migration: 0023_20261117_add_branch_network_package_history.sql
-- Purpose: Store expired branch network packages as read-only history.

-- UP
CREATE TABLE IF NOT EXISTS BRANCH_NETWORK_HISTORY (
    history_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    org_unit_id INT UNSIGNED NOT NULL,
    connection_type ENUM('fiber_optic', 'wan', 'lan', 'wifi') NOT NULL,
    package_name VARCHAR(255) NOT NULL,
    reload_date DATE NOT NULL,
    expiry_date DATE NOT NULL,
    package_updated_by INT UNSIGNED NULL,
    package_updated_at DATETIME NULL,
    archived_by INT UNSIGNED NULL,
    archived_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    archive_reason ENUM('expired', 'replaced', 'deleted') NOT NULL,
    KEY idx_branch_network_history_org_expiry (org_unit_id, expiry_date),
    KEY idx_branch_network_history_updated_by (package_updated_by),
    KEY idx_branch_network_history_archived_by (archived_by),
    CONSTRAINT fk_branch_network_history_org_unit
        FOREIGN KEY (org_unit_id) REFERENCES ORG_UNIT (org_unit_id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_branch_network_history_updated_by
        FOREIGN KEY (package_updated_by) REFERENCES APP_USER (user_id)
        ON DELETE SET NULL,
    CONSTRAINT fk_branch_network_history_archived_by
        FOREIGN KEY (archived_by) REFERENCES APP_USER (user_id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- DOWN
DROP TABLE BRANCH_NETWORK_HISTORY;
