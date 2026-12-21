-- UP
-- Add severity classification column and index to TICKET table
ALTER TABLE TICKET
ADD COLUMN severity ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'medium'
AFTER problem_details;

CREATE INDEX idx_ticket_severity ON TICKET (severity);

-- DOWN
-- Revert severity classification column and index
DROP INDEX idx_ticket_severity ON TICKET;

ALTER TABLE TICKET
DROP COLUMN severity;
