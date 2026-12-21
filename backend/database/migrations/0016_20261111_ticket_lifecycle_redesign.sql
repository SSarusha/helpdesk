-- Migration: 0016_20261111_ticket_lifecycle_redesign
-- Description: Extend TICKET status ENUM with lifecycle states (under_inspection, handover_requested, device_in_transit, device_received, ready_to_collect) and extend EQUIPMENT_HANDOVER for chain-of-custody tracking

-- UP
ALTER TABLE TICKET
  MODIFY COLUMN status ENUM(
    'submitted','rejected','accepted','assigned','in_progress',
    'resolved','reopened','closed',
    'under_inspection','handover_requested','device_in_transit',
    'device_received','ready_to_collect'
  ) NOT NULL DEFAULT 'submitted';

ALTER TABLE EQUIPMENT_HANDOVER
  MODIFY COLUMN handed_over_by_name VARCHAR(150) NULL,
  MODIFY COLUMN received_by_name VARCHAR(150) NULL,
  MODIFY COLUMN device_condition VARCHAR(100) NULL,
  ADD COLUMN dispatch_status ENUM('pending_dispatch','dispatched','received','cancelled')
      NOT NULL DEFAULT 'pending_dispatch' AFTER handover_type,
  ADD COLUMN carrier_name VARCHAR(150) NULL AFTER dispatch_status,
  ADD COLUMN carrier_contact VARCHAR(50) NULL AFTER carrier_name,
  ADD COLUMN expected_recipient_name VARCHAR(150) NULL AFTER carrier_contact,
  ADD COLUMN dispatched_by INT UNSIGNED NULL AFTER expected_recipient_name,
  ADD COLUMN dispatched_at DATETIME NULL AFTER dispatched_by,
  ADD COLUMN received_confirmed_by INT UNSIGNED NULL AFTER dispatched_at,
  ADD COLUMN received_confirmed_at DATETIME NULL AFTER received_confirmed_by,
  ADD COLUMN receipt_notes TEXT NULL AFTER received_confirmed_at,
  ADD CONSTRAINT fk_handover_dispatched_by
      FOREIGN KEY (dispatched_by) REFERENCES APP_USER (user_id),
  ADD CONSTRAINT fk_handover_received_by
      FOREIGN KEY (received_confirmed_by) REFERENCES APP_USER (user_id);

UPDATE EQUIPMENT_HANDOVER 
SET dispatch_status = 'received' 
WHERE received_by_name IS NOT NULL AND received_by_name != '';

-- DOWN
ALTER TABLE EQUIPMENT_HANDOVER
  DROP FOREIGN KEY fk_handover_dispatched_by,
  DROP FOREIGN KEY fk_handover_received_by,
  DROP COLUMN dispatch_status,
  DROP COLUMN carrier_name,
  DROP COLUMN carrier_contact,
  DROP COLUMN expected_recipient_name,
  DROP COLUMN dispatched_by,
  DROP COLUMN dispatched_at,
  DROP COLUMN received_confirmed_by,
  DROP COLUMN received_confirmed_at,
  DROP COLUMN receipt_notes,
  MODIFY COLUMN handed_over_by_name VARCHAR(150) NOT NULL DEFAULT '',
  MODIFY COLUMN received_by_name VARCHAR(150) NOT NULL DEFAULT '',
  MODIFY COLUMN device_condition VARCHAR(100) NOT NULL DEFAULT '';

ALTER TABLE TICKET
  MODIFY COLUMN status ENUM(
    'submitted','rejected','accepted','assigned','in_progress',
    'resolved','reopened','closed'
  ) NOT NULL DEFAULT 'submitted';
