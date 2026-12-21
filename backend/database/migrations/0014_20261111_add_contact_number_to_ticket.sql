-- Migration: 0014_20261111_add_contact_number_to_ticket
-- Description: Add contact_number to TICKET to record direct mobile/intercom for the ticket.

-- UP
ALTER TABLE TICKET
    ADD COLUMN contact_number VARCHAR(50) NULL AFTER affected_worker_employee_no;

-- DOWN
ALTER TABLE TICKET
    DROP COLUMN contact_number;

