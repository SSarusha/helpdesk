-- Initial SRS database baseline.
-- Run from the backend/database/migrations directory with the MySQL client.

-- UP
SOURCE ../schema.sql;

-- DOWN
-- The baseline is destructive because it rebuilds the complete schema.
-- Restore a database backup instead of running an automatic rollback.
