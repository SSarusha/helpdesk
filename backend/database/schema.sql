CREATE DATABASE IF NOT EXISTS slr_ict_support
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE slr_ict_support;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS NOTIFICATION, ASSET_TRANSFER, ASSET_CONDITION_HISTORY, JOB_SERVICE_TYPE,
    SERVICE_TYPE, SERVICE_JOB, VISIT_ATTENDEE, MAINTENANCE_VISIT,
    BRANCH_NETWORK_CONNECTION,
    BRANCH_NETWORK_HISTORY,
    TICKET_REMOTE_SESSION, TICKET_INSPECTION_NOTE, TICKET_INSPECTION,
    REPAIR_DEPENDENCY, EQUIPMENT_HANDOVER, TICKET_EVENT,
    REASSIGNMENT_REQUEST, TICKET_ASSIGNMENT, TICKET_ATTACHMENT, TICKET,
    COMMON_PROBLEM, ASSET, ASSET_TYPE, AUTH_TOKEN, APP_USER, APP_ROLE, ORG_UNIT,
    support_tickets;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE ORG_UNIT (
    org_unit_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_org_unit_id INT UNSIGNED NULL,
    unit_name VARCHAR(150) NOT NULL,
    unit_type VARCHAR(50) NOT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    address VARCHAR(255) NULL,
    contact_phone VARCHAR(50) NULL,
    intercom_extension VARCHAR(4) NULL,
    contact_email VARCHAR(150) NULL,
    network_info TEXT NULL,
    network_connection_type ENUM('fiber_optic', 'wan', 'lan', 'wifi') NULL,
    network_package VARCHAR(255) NULL,
    network_package_reload_date DATE NULL,
    network_package_expiry_date DATE NULL,
    network_package_updated_by INT UNSIGNED NULL,
    network_package_updated_at DATETIME NULL,
    head_of_unit VARCHAR(150) NULL,
    notes TEXT NULL,
    UNIQUE KEY uq_org_unit_name_parent (unit_name, parent_org_unit_id),
    KEY idx_org_unit_network_updated_by (network_package_updated_by),
    FOREIGN KEY (parent_org_unit_id) REFERENCES ORG_UNIT (org_unit_id)
) ENGINE=InnoDB;

CREATE TABLE APP_ROLE (
    role_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_name VARCHAR(50) NOT NULL UNIQUE,
    description VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE APP_USER (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    org_unit_id INT UNSIGNED NOT NULL,
    created_by_user_id INT UNSIGNED NULL,
    employee_number VARCHAR(50) NULL,
    designation VARCHAR(150) NULL,
    contact_number VARCHAR(50) NULL,
    joined_date DATE NULL,
    retired_date DATE NULL,
    role_id INT UNSIGNED NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    username VARCHAR(100) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    profile_picture_path VARCHAR(255) NULL,
    password_hash VARCHAR(255) NOT NULL,
    account_status ENUM('active', 'inactive', 'locked') NOT NULL DEFAULT 'active',
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    failed_login_attempts INT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    UNIQUE KEY uq_user_employee_number (employee_number),
    FOREIGN KEY (org_unit_id) REFERENCES ORG_UNIT (org_unit_id),
    FOREIGN KEY (role_id) REFERENCES APP_ROLE (role_id),
    KEY idx_app_user_created_by (created_by_user_id),
    FOREIGN KEY (created_by_user_id) REFERENCES APP_USER (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

ALTER TABLE ORG_UNIT
    ADD CONSTRAINT fk_org_unit_network_updated_by
        FOREIGN KEY (network_package_updated_by) REFERENCES APP_USER (user_id)
        ON DELETE SET NULL;

CREATE TABLE BRANCH_NETWORK_CONNECTION (
    connection_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    org_unit_id INT UNSIGNED NOT NULL,
    connection_number VARCHAR(100) NOT NULL,
    service_provider ENUM('slt', 'dialog', 'mobitel', 'hutch') NOT NULL,
    connection_type ENUM('fiber_optic', 'wan', 'lan', 'wifi') NULL,
    package_name VARCHAR(255) NOT NULL,
    package_price DECIMAL(10, 2) NULL,
    reload_date DATE NOT NULL,
    expiry_date DATE NOT NULL,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_branch_network_conn_org_expiry (org_unit_id, expiry_date),
    KEY idx_branch_network_conn_updated_by (updated_by),
    CONSTRAINT fk_branch_network_conn_org_unit
        FOREIGN KEY (org_unit_id) REFERENCES ORG_UNIT (org_unit_id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_branch_network_conn_updated_by
        FOREIGN KEY (updated_by) REFERENCES APP_USER (user_id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE BRANCH_NETWORK_HISTORY (
    history_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    org_unit_id INT UNSIGNED NOT NULL,
    connection_id INT UNSIGNED NULL,
    connection_number VARCHAR(100) NULL,
    service_provider ENUM('slt', 'dialog', 'mobitel', 'hutch') NULL,
    connection_type ENUM('fiber_optic', 'wan', 'lan', 'wifi') NULL,
    package_name VARCHAR(255) NOT NULL,
    package_price DECIMAL(10, 2) NULL,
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

CREATE TABLE ASSET_TYPE (
    asset_type_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type_name VARCHAR(100) NOT NULL UNIQUE,
    description VARCHAR(255) NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;

CREATE TABLE ASSET (
    asset_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_type_id INT UNSIGNED NOT NULL,
    home_org_unit_id INT UNSIGNED NOT NULL,
    current_location_org_unit_id INT UNSIGNED NOT NULL,
    desk_group_id INT UNSIGNED NULL,
    registered_by INT UNSIGNED NOT NULL,
    serial_number VARCHAR(150) NOT NULL UNIQUE,
    manufacturer VARCHAR(100) NULL,
    model VARCHAR(100) NULL,
    warranty_expiry_date DATE NULL,
    purchasing_date DATE NULL,
    warranty_period_months SMALLINT UNSIGNED NULL,
    branch_received_date DATE NULL,
    ram_gb SMALLINT UNSIGNED NULL,
    ram_ddr VARCHAR(20) NULL,
    processor_type ENUM('intel', 'amd_ryzen') NULL,
    processor_generation VARCHAR(50) NULL,
    storage_type ENUM('hdd', 'ssd', 'nvme') NULL,
    printer_color_mode ENUM('color', 'black_white') NULL,
    printer_duplex BOOLEAN NULL,
    asset_photo_path VARCHAR(255) NULL,
    description TEXT NULL,
    lifecycle_status ENUM('in_service', 'under_repair', 'in_storage', 'retired') NOT NULL DEFAULT 'in_service',
    current_condition ENUM('working', 'faulty', 'unrepairable', 'unknown') NOT NULL DEFAULT 'unknown',
    acquisition_condition ENUM('brand_new', 'used') NULL,
    acquisition_remark TEXT NULL,
    registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (asset_type_id) REFERENCES ASSET_TYPE (asset_type_id),
    FOREIGN KEY (home_org_unit_id) REFERENCES ORG_UNIT (org_unit_id),
    FOREIGN KEY (current_location_org_unit_id) REFERENCES ORG_UNIT (org_unit_id),
    FOREIGN KEY (registered_by) REFERENCES APP_USER (user_id),
    INDEX idx_asset_condition (current_condition),
    INDEX idx_asset_lifecycle (lifecycle_status)
) ENGINE=InnoDB;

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
    ADD CONSTRAINT fk_asset_desk_group FOREIGN KEY (desk_group_id) REFERENCES ASSET_DESK_GROUP (desk_group_id) ON DELETE SET NULL;

CREATE TABLE COMMON_PROBLEM (
    common_problem_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    problem_name VARCHAR(150) NOT NULL UNIQUE,
    description TEXT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;

CREATE TABLE TICKET (
    ticket_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    submitted_by INT UNSIGNED NOT NULL,
    common_problem_id INT UNSIGNED NULL,
    origin_service_job_id INT UNSIGNED NULL,
    ticket_number VARCHAR(50) NOT NULL UNIQUE,
    affected_worker_name VARCHAR(150) NULL,
    affected_worker_employee_no VARCHAR(50) NULL,
    contact_number VARCHAR(50) NULL,
    manual_problem_description TEXT NULL,
    problem_details TEXT NOT NULL,
    severity ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'medium',
    status ENUM('submitted', 'rejected', 'accepted', 'assigned', 'in_progress', 'resolved', 'reopened', 'closed', 'under_inspection', 'handover_requested', 'device_in_transit', 'device_received', 'ready_to_collect') NOT NULL DEFAULT 'submitted',
    resolution_summary TEXT NULL,
    replaced_components TEXT NULL,
    acceptance_status ENUM('pending', 'accepted', 'rejected', 'not_required') NOT NULL DEFAULT 'pending',
    department_review_status ENUM('not_required', 'pending', 'accepted', 'rejected') NOT NULL DEFAULT 'not_required',
    department_reviewed_by INT UNSIGNED NULL,
    department_reviewed_at DATETIME NULL,
    department_review_reason TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    deleted_by INT UNSIGNED NULL,
    resolved_at DATETIME NULL,
    closed_at DATETIME NULL,
    FOREIGN KEY (asset_id) REFERENCES ASSET (asset_id),
    FOREIGN KEY (submitted_by) REFERENCES APP_USER (user_id),
    FOREIGN KEY (department_reviewed_by) REFERENCES APP_USER (user_id),
    FOREIGN KEY (deleted_by) REFERENCES APP_USER (user_id),
    FOREIGN KEY (common_problem_id) REFERENCES COMMON_PROBLEM (common_problem_id),
    INDEX idx_ticket_status (status),
    INDEX idx_ticket_severity (severity),
    INDEX idx_ticket_asset (asset_id),
    INDEX idx_ticket_department_review (department_review_status, created_at),
    INDEX idx_ticket_deleted_at (deleted_at),
    CONSTRAINT chk_ticket_problem_source CHECK (common_problem_id IS NOT NULL OR manual_problem_description IS NOT NULL)
) ENGINE=InnoDB;

CREATE TABLE TICKET_ATTACHMENT (
    attachment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    uploaded_by INT UNSIGNED NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    storage_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES TICKET (ticket_id),
    FOREIGN KEY (uploaded_by) REFERENCES APP_USER (user_id)
) ENGINE=InnoDB;

CREATE TABLE TICKET_ASSIGNMENT (
    assignment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    technician_id INT UNSIGNED NOT NULL,
    assigned_by INT UNSIGNED NOT NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at DATETIME NULL,
    work_started_at DATETIME NULL,
    work_ended_at DATETIME NULL,
    ended_at DATETIME NULL,
    assignment_status ENUM('assigned', 'acknowledged', 'working', 'completed', 'reassigned', 'cancelled') NOT NULL DEFAULT 'assigned',
    FOREIGN KEY (ticket_id) REFERENCES TICKET (ticket_id),
    FOREIGN KEY (technician_id) REFERENCES APP_USER (user_id),
    FOREIGN KEY (assigned_by) REFERENCES APP_USER (user_id),
    INDEX idx_assignment_ticket (ticket_id, assignment_status)
) ENGINE=InnoDB;

CREATE TABLE REASSIGNMENT_REQUEST (
    request_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id INT UNSIGNED NOT NULL,
    requested_by INT UNSIGNED NOT NULL,
    proposed_technician_id INT UNSIGNED NULL,
    reviewed_by INT UNSIGNED NULL,
    reason TEXT NOT NULL,
    request_status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    FOREIGN KEY (assignment_id) REFERENCES TICKET_ASSIGNMENT (assignment_id),
    FOREIGN KEY (requested_by) REFERENCES APP_USER (user_id),
    FOREIGN KEY (proposed_technician_id) REFERENCES APP_USER (user_id),
    FOREIGN KEY (reviewed_by) REFERENCES APP_USER (user_id)
) ENGINE=InnoDB;

CREATE TABLE TICKET_EVENT (
    event_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    actor_user_id INT UNSIGNED NULL,
    event_type VARCHAR(50) NOT NULL,
    from_status VARCHAR(50) NULL,
    to_status VARCHAR(50) NULL,
    event_details TEXT NULL,
    reason TEXT NULL,
    occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES TICKET (ticket_id),
    FOREIGN KEY (actor_user_id) REFERENCES APP_USER (user_id),
    INDEX idx_event_ticket_time (ticket_id, occurred_at)
) ENGINE=InnoDB;

CREATE TABLE EQUIPMENT_HANDOVER (
    handover_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    recorded_by INT UNSIGNED NOT NULL,
    handover_type ENUM('inward', 'outward') NOT NULL,
    dispatch_status ENUM('pending_dispatch', 'dispatched', 'received', 'cancelled') NOT NULL DEFAULT 'pending_dispatch',
    carrier_name VARCHAR(150) NULL,
    carrier_contact VARCHAR(50) NULL,
    expected_recipient_name VARCHAR(150) NULL,
    dispatched_by INT UNSIGNED NULL,
    dispatched_at DATETIME NULL,
    received_confirmed_by INT UNSIGNED NULL,
    received_confirmed_at DATETIME NULL,
    receipt_notes TEXT NULL,
    handed_over_by_name VARCHAR(150) NULL,
    handed_over_by_employee_no VARCHAR(50) NULL,
    received_by_name VARCHAR(150) NULL,
    received_by_employee_no VARCHAR(50) NULL,
    device_condition VARCHAR(100) NULL,
    recipient_acknowledged BOOLEAN NOT NULL DEFAULT FALSE,
    acknowledged_at DATETIME NULL,
    handover_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notes TEXT NULL,
    FOREIGN KEY (ticket_id) REFERENCES TICKET (ticket_id),
    FOREIGN KEY (recorded_by) REFERENCES APP_USER (user_id),
    FOREIGN KEY (dispatched_by) REFERENCES APP_USER (user_id),
    FOREIGN KEY (received_confirmed_by) REFERENCES APP_USER (user_id)
) ENGINE=InnoDB;

CREATE TABLE REPAIR_DEPENDENCY (
    dependency_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    recorded_by INT UNSIGNED NOT NULL,
    dependency_type VARCHAR(50) NOT NULL,
    description TEXT NOT NULL,
    vendor_name VARCHAR(150) NULL,
    reference_number VARCHAR(100) NULL,
    dependency_status ENUM('open', 'in_progress', 'resolved', 'cancelled') NOT NULL DEFAULT 'open',
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    FOREIGN KEY (ticket_id) REFERENCES TICKET (ticket_id),
    FOREIGN KEY (recorded_by) REFERENCES APP_USER (user_id)
) ENGINE=InnoDB;

CREATE TABLE TICKET_INSPECTION (
    inspection_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    technician_id INT UNSIGNED NOT NULL,
    inspection_type ENUM('on_site', 'workshop', 'remote', 'follow_up') NOT NULL DEFAULT 'on_site',
    location_name VARCHAR(150) NULL,
    observed_condition ENUM('working', 'degraded', 'faulty', 'critical', 'unrepairable') NOT NULL DEFAULT 'faulty',
    findings TEXT NOT NULL,
    comments TEXT NULL,
    inspected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES TICKET (ticket_id),
    FOREIGN KEY (technician_id) REFERENCES APP_USER (user_id),
    INDEX idx_inspection_ticket (ticket_id, inspected_at)
) ENGINE=InnoDB;

CREATE TABLE TICKET_INSPECTION_NOTE (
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

CREATE TABLE TICKET_REMOTE_SESSION (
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

CREATE TABLE MAINTENANCE_VISIT (
    visit_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    location_org_unit_id INT UNSIGNED NOT NULL,
    scheduled_by INT UNSIGNED NOT NULL,
    visit_date DATE NOT NULL,
    actual_start_at DATETIME NULL,
    actual_end_at DATETIME NULL,
    status ENUM('scheduled', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled',
    notes TEXT NULL,
    FOREIGN KEY (location_org_unit_id) REFERENCES ORG_UNIT (org_unit_id),
    FOREIGN KEY (scheduled_by) REFERENCES APP_USER (user_id),
    INDEX idx_visit_date_status (visit_date, status)
) ENGINE=InnoDB;

CREATE TABLE VISIT_ATTENDEE (
    visit_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (visit_id, user_id),
    FOREIGN KEY (visit_id) REFERENCES MAINTENANCE_VISIT (visit_id),
    FOREIGN KEY (user_id) REFERENCES APP_USER (user_id)
) ENGINE=InnoDB;

CREATE TABLE SERVICE_JOB (
    job_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    visit_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NOT NULL,
    section_org_unit_id INT UNSIGNED NOT NULL,
    job_number VARCHAR(50) NOT NULL UNIQUE,
    comments TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (visit_id) REFERENCES MAINTENANCE_VISIT (visit_id),
    FOREIGN KEY (asset_id) REFERENCES ASSET (asset_id),
    FOREIGN KEY (section_org_unit_id) REFERENCES ORG_UNIT (org_unit_id),
    INDEX idx_job_visit (visit_id)
) ENGINE=InnoDB;

CREATE TABLE SERVICE_TYPE (
    service_type_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_name VARCHAR(100) NOT NULL UNIQUE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;

CREATE TABLE JOB_SERVICE_TYPE (
    job_id INT UNSIGNED NOT NULL,
    service_type_id INT UNSIGNED NOT NULL,
    other_description VARCHAR(255) NULL,
    PRIMARY KEY (job_id, service_type_id),
    FOREIGN KEY (job_id) REFERENCES SERVICE_JOB (job_id),
    FOREIGN KEY (service_type_id) REFERENCES SERVICE_TYPE (service_type_id)
) ENGINE=InnoDB;

CREATE TABLE ASSET_CONDITION_HISTORY (
    condition_history_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    verified_by INT UNSIGNED NOT NULL,
    ticket_id INT UNSIGNED NULL,
    service_job_id INT UNSIGNED NULL,
    condition_value ENUM('working', 'faulty', 'unrepairable', 'unknown') NOT NULL,
    verification_method VARCHAR(100) NOT NULL,
    observations TEXT NULL,
    verified_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (asset_id) REFERENCES ASSET (asset_id),
    FOREIGN KEY (verified_by) REFERENCES APP_USER (user_id),
    FOREIGN KEY (ticket_id) REFERENCES TICKET (ticket_id),
    FOREIGN KEY (service_job_id) REFERENCES SERVICE_JOB (job_id),
    INDEX idx_condition_asset_time (asset_id, verified_at)
) ENGINE=InnoDB;

CREATE TABLE ASSET_TRANSFER (
    asset_transfer_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    transfer_type ENUM('permanent', 'temporary') NOT NULL,
    status ENUM('pending_approval', 'pending_receipt', 'completed', 'active', 'returned', 'rejected') NOT NULL,
    source_org_unit_id INT UNSIGNED NOT NULL,
    source_location_org_unit_id INT UNSIGNED NOT NULL,
    destination_org_unit_id INT UNSIGNED NOT NULL,
    transferred_by INT UNSIGNED NOT NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    transferred_at DATETIME NULL DEFAULT NULL,
    due_date DATE NULL,
    returned_at DATETIME NULL,
    returned_by INT UNSIGNED NULL,
    decision_by INT UNSIGNED NULL,
    decided_at DATETIME NULL,
    received_by INT UNSIGNED NULL,
    received_at DATETIME NULL,
    expiry_notified_at DATETIME NULL,
    FOREIGN KEY (asset_id) REFERENCES ASSET (asset_id),
    FOREIGN KEY (source_org_unit_id) REFERENCES ORG_UNIT (org_unit_id),
    FOREIGN KEY (source_location_org_unit_id) REFERENCES ORG_UNIT (org_unit_id),
    FOREIGN KEY (destination_org_unit_id) REFERENCES ORG_UNIT (org_unit_id),
    FOREIGN KEY (transferred_by) REFERENCES APP_USER (user_id),
    FOREIGN KEY (returned_by) REFERENCES APP_USER (user_id),
    FOREIGN KEY (decision_by) REFERENCES APP_USER (user_id),
    INDEX idx_asset_transfer_asset_date (asset_id, transferred_at),
    INDEX idx_asset_transfer_expiry (status, transfer_type, due_date, expiry_notified_at),
    INDEX idx_asset_transfer_pending (status, requested_at),
    INDEX idx_asset_transfer_destination (destination_org_unit_id, status)
) ENGINE=InnoDB;

ALTER TABLE TICKET
    ADD CONSTRAINT fk_ticket_origin_job FOREIGN KEY (origin_service_job_id)
    REFERENCES SERVICE_JOB (job_id);

CREATE TABLE NOTIFICATION (
    notification_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    ticket_id INT UNSIGNED NULL,
    visit_id INT UNSIGNED NULL,
    notification_type VARCHAR(50) NOT NULL,
    message TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at DATETIME NULL,
    FOREIGN KEY (user_id) REFERENCES APP_USER (user_id),
    FOREIGN KEY (ticket_id) REFERENCES TICKET (ticket_id),
    FOREIGN KEY (visit_id) REFERENCES MAINTENANCE_VISIT (visit_id),
    INDEX idx_notification_user_read (user_id, read_at)
) ENGINE=InnoDB;

CREATE TABLE AUTH_TOKEN (
    token_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL,
    FOREIGN KEY (user_id) REFERENCES APP_USER (user_id) ON DELETE CASCADE,
    INDEX idx_auth_token_lookup (token_hash, revoked_at, expires_at),
    INDEX idx_auth_token_user (user_id)
) ENGINE=InnoDB;

INSERT INTO APP_ROLE (role_name, description) VALUES
    ('SUPER_ADMIN', 'Manages users, roles, organizational units, master data, and configuration.'),
    ('ADMIN', 'Reviews tickets, assigns technicians, schedules maintenance, and manages assets.'),
    ('TECHNICIAN', 'Diagnoses problems, performs repairs, and executes maintenance jobs.'),
    ('SYSTEM_USER', 'AO/BO who manages subject accounts, reviews department tickets, submits tickets, and tracks resolutions.'),
    ('SUBJECT', 'Department staff who submit and track their own ICT support tickets.');

INSERT INTO SERVICE_TYPE (service_name) VALUES
    ('Inspection'), ('Preventive maintenance'), ('Cleaning'), ('Testing');

-- Reserve org_unit_id = 1 for ICT Branch (#29 under General Manager's Office)
-- so baseline APP_USER accounts (1..4) link cleanly to ICT Branch.
INSERT INTO ORG_UNIT (org_unit_id, parent_org_unit_id, unit_name, unit_type, status) VALUES
    (1, NULL, 'ICT Branch', 'branch', 'active');

-- Official 9 SLR Sub-Departments
INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status) VALUES
    (NULL, 'General Manager\'s Office', 'sub_department', 'active'),
    (NULL, 'Chief Accountant\'s Sub-Department', 'sub_department', 'active'),
    (NULL, 'Commercial Superintendent\'s Sub-Department', 'sub_department', 'active'),
    (NULL, 'Chief Engineer – Motive Power', 'sub_department', 'active'),
    (NULL, 'Chief Engineer – Way & Works', 'sub_department', 'active'),
    (NULL, 'Chief Engineer – Signal & Telecommunication', 'sub_department', 'active'),
    (NULL, 'Superintendent of Railway Stores', 'sub_department', 'active'),
    (NULL, 'Chief Mechanical Engineer\'s Sub-Department', 'sub_department', 'active'),
    (NULL, 'Transportation Sub-Department', 'sub_department', 'active');

SET @gm_office_id = (
    SELECT org_unit_id
    FROM ORG_UNIT
    WHERE unit_name = 'General Manager\'s Office'
      AND parent_org_unit_id IS NULL
    LIMIT 1
);

UPDATE ORG_UNIT
SET parent_org_unit_id = @gm_office_id
WHERE org_unit_id = 1
  AND @gm_office_id IS NOT NULL;

INSERT INTO ORG_UNIT (parent_org_unit_id, unit_name, unit_type, status) VALUES
    (@gm_office_id, 'GMR office', 'division', 'active'),
    (@gm_office_id, 'AGM (Administration)', 'division', 'active'),
    (@gm_office_id, 'AGM (Operation)', 'division', 'active'),
    (@gm_office_id, 'AGM (Mechanical)', 'division', 'active'),
    (@gm_office_id, 'DGM (Administration)', 'division', 'active'),
    (@gm_office_id, 'Director (Admin)', 'division', 'active'),
    (@gm_office_id, 'Appointment Branch (I & II)', 'branch', 'active'),
    (@gm_office_id, 'Transfer Branch', 'branch', 'active'),
    (@gm_office_id, 'Disciplinary Branch', 'branch', 'active'),
    (@gm_office_id, 'Employee Relations Branch', 'branch', 'active'),
    (@gm_office_id, 'Legal Branch', 'branch', 'active'),
    (@gm_office_id, 'Pension Branch', 'branch', 'active'),
    (@gm_office_id, 'General Adm. Branch', 'branch', 'active'),
    (@gm_office_id, 'General Adm. Branch (II)', 'branch', 'active'),
    (@gm_office_id, 'Coordination Secretary', 'branch', 'active'),
    (@gm_office_id, 'Dispatch Branch', 'branch', 'active'),
    (@gm_office_id, 'Establishment Branch', 'branch', 'active'),
    (@gm_office_id, 'Translator Branch', 'branch', 'active'),
    (@gm_office_id, 'Cabinet Branch', 'branch', 'active'),
    (@gm_office_id, 'Training Branch', 'branch', 'active'),
    (@gm_office_id, 'Railway Pro. Service', 'unit', 'active'),
    (@gm_office_id, 'Sales and Marketing Unit', 'unit', 'active'),
    (@gm_office_id, 'Internal Audit Unit', 'unit', 'active'),
    (@gm_office_id, 'German Tech.', 'unit', 'active'),
    (@gm_office_id, 'ROTMI', 'unit', 'active'),
    (@gm_office_id, 'Planning Unit', 'unit', 'active'),
    (@gm_office_id, 'P.C.O. Unit', 'unit', 'active'),
    (@gm_office_id, 'Flying Squad Unit', 'unit', 'active');

INSERT INTO COMMON_PROBLEM (problem_name, description, is_active) VALUES
    ('Hardware failure', 'Physical damage, device failure, or an internal component not working.', TRUE),
    ('Software or application issue', 'An application error, installation problem, or software not working as expected.', TRUE),
    ('Network or connectivity issue', 'No network access, slow connection, Wi-Fi, or wired connectivity problem.', TRUE),
    ('Printer or peripheral issue', 'Printer, scanner, keyboard, mouse, display, or other connected device problem.', TRUE),
    ('Email or account access issue', 'Email access, password, account sign-in, or permission problem.', TRUE),
    ('Power or UPS issue', 'Power supply, battery, or uninterruptible power supply problem.', TRUE);

INSERT INTO ASSET_TYPE (type_name, description, is_active) VALUES
    ('PC', 'Desktop or personal computer', TRUE),
    ('Monitor', 'Computer display or monitor', TRUE),
    ('Printer', 'Computer or office printer', TRUE),
    ('Desktop Computer', 'Workstation or desktop computer unit', TRUE),
    ('Laptop Computer', 'Portable laptop or notebook computer', TRUE),
    ('Ticket Printer', 'Ticketing counter thermal or receipt printer', TRUE),
    ('Network Switch / Router', 'Operational network switch, router, or access point', TRUE),
    ('UPS / Power Backup', 'Uninterruptible power supply system', TRUE),
    ('Barcode / QR Scanner', 'Handheld or fixed optical barcode scanner', TRUE);

-- Seed initial test users for all 4 roles (Password: Password@123)
INSERT INTO APP_USER (org_unit_id, role_id, full_name, username, email, password_hash, account_status) VALUES
    (1, 1, 'SLR System Administrator', 'superadmin', 'superadmin@railway.gov.lk', '$2y$10$CAEZksk8obmDZtboc3a.gOHsRzIvL07zrkxkXNnjPEJHLyrbUBL7G', 'active'),
    (1, 2, 'ICT Support Admin', 'admin', 'admin@railway.gov.lk', '$2y$10$CAEZksk8obmDZtboc3a.gOHsRzIvL07zrkxkXNnjPEJHLyrbUBL7G', 'active'),
    (1, 3, 'Lead ICT Technician', 'technician', 'technician@railway.gov.lk', '$2y$10$CAEZksk8obmDZtboc3a.gOHsRzIvL07zrkxkXNnjPEJHLyrbUBL7G', 'active'),
    (1, 4, 'Divisional Administrative Officer', 'officer', 'officer@railway.gov.lk', '$2y$10$CAEZksk8obmDZtboc3a.gOHsRzIvL07zrkxkXNnjPEJHLyrbUBL7G', 'active');
