-- Migration: 0015_20261111_add_ticket_inspections
-- Description: Add TICKET_INSPECTION and TICKET_INSPECTION_NOTE tables for multi-stage technician diagnostic inspections and lifecycle tracking

-- UP
CREATE TABLE IF NOT EXISTS TICKET_INSPECTION (
    inspection_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    technician_id INT UNSIGNED NOT NULL,
    inspection_type ENUM('on_site', 'workshop', 'remote', 'follow_up') NOT NULL DEFAULT 'on_site',
    location_name VARCHAR(150) NULL,
    observed_condition ENUM('working', 'degraded', 'faulty', 'critical', 'beyond_repair') NOT NULL DEFAULT 'faulty',
    findings TEXT NOT NULL,
    comments TEXT NULL,
    inspected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES TICKET (ticket_id),
    FOREIGN KEY (technician_id) REFERENCES APP_USER (user_id),
    INDEX idx_inspection_ticket (ticket_id, inspected_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS TICKET_INSPECTION_NOTE (
    note_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    inspection_id INT UNSIGNED NOT NULL,
    ticket_id INT UNSIGNED NOT NULL,
    author_user_id INT UNSIGNED NOT NULL,
    note_text TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (inspection_id) REFERENCES TICKET_INSPECTION (inspection_id) ON DELETE CASCADE,
    FOREIGN KEY (ticket_id) REFERENCES TICKET (ticket_id),
    FOREIGN KEY (author_user_id) REFERENCES APP_USER (user_id),
    INDEX idx_note_inspection (inspection_id, created_at)
) ENGINE=InnoDB;

-- DOWN
DROP TABLE IF EXISTS TICKET_INSPECTION_NOTE;
DROP TABLE IF EXISTS TICKET_INSPECTION;

