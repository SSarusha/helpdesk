-- Migration: 0017_20261112_add_ticket_remote_sessions.sql
-- Description: Add TICKET_REMOTE_SESSION table for logging remote assistance (AnyDesk, TeamViewer, RDP)
-- Author: Sri Lanka Railways ICT Support & Maintenance Management System

-- UP
CREATE TABLE IF NOT EXISTS TICKET_REMOTE_SESSION (
    session_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    technician_id INT UNSIGNED NOT NULL,
    tool_name VARCHAR(100) NOT NULL DEFAULT 'AnyDesk',
    session_code VARCHAR(100) NULL,
    initiated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ended_at DATETIME NULL,
    duration_minutes SMALLINT UNSIGNED NULL,
    outcome ENUM('resolved', 'partial', 'escalated', 'failed', 'ongoing') NOT NULL DEFAULT 'ongoing',
    session_notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES TICKET (ticket_id) ON DELETE CASCADE,
    FOREIGN KEY (technician_id) REFERENCES APP_USER (user_id),
    INDEX idx_remote_session_ticket (ticket_id, initiated_at),
    INDEX idx_remote_session_technician (technician_id)
) ENGINE=InnoDB;

-- DOWN
-- DROP TABLE IF EXISTS TICKET_REMOTE_SESSION;

