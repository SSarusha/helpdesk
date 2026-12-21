-- UP
-- Seed standard ticket problem types and common ICT asset types without changing the SRS schema.

-- 1. Standard Common Problems
INSERT INTO COMMON_PROBLEM (problem_name, description, is_active)
SELECT 'Hardware failure', 'Physical damage, device failure, or an internal component not working.', TRUE
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM COMMON_PROBLEM WHERE problem_name = 'Hardware failure'
);

INSERT INTO COMMON_PROBLEM (problem_name, description, is_active)
SELECT 'Software or application issue', 'An application error, installation problem, or software not working as expected.', TRUE
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM COMMON_PROBLEM WHERE problem_name = 'Software or application issue'
);

INSERT INTO COMMON_PROBLEM (problem_name, description, is_active)
SELECT 'Network or connectivity issue', 'No network access, slow connection, Wi-Fi, or wired connectivity problem.', TRUE
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM COMMON_PROBLEM WHERE problem_name = 'Network or connectivity issue'
);

INSERT INTO COMMON_PROBLEM (problem_name, description, is_active)
SELECT 'Printer or peripheral issue', 'Printer, scanner, keyboard, mouse, display, or other connected device problem.', TRUE
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM COMMON_PROBLEM WHERE problem_name = 'Printer or peripheral issue'
);

INSERT INTO COMMON_PROBLEM (problem_name, description, is_active)
SELECT 'Email or account access issue', 'Email access, password, account sign-in, or permission problem.', TRUE
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM COMMON_PROBLEM WHERE problem_name = 'Email or account access issue'
);

INSERT INTO COMMON_PROBLEM (problem_name, description, is_active)
SELECT 'Power or UPS issue', 'Power supply, battery, or uninterruptible power supply problem.', TRUE
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM COMMON_PROBLEM WHERE problem_name = 'Power or UPS issue'
);

-- 2. Standard Active Asset Types
INSERT INTO ASSET_TYPE (type_name, description, is_active)
SELECT 'Desktop Computer', 'Workstation or desktop computer unit', TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ASSET_TYPE WHERE type_name = 'Desktop Computer');

INSERT INTO ASSET_TYPE (type_name, description, is_active)
SELECT 'Laptop Computer', 'Portable laptop or notebook computer', TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ASSET_TYPE WHERE type_name = 'Laptop Computer');

INSERT INTO ASSET_TYPE (type_name, description, is_active)
SELECT 'Ticket Printer', 'Ticketing counter thermal or receipt printer', TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ASSET_TYPE WHERE type_name = 'Ticket Printer');

INSERT INTO ASSET_TYPE (type_name, description, is_active)
SELECT 'Network Switch / Router', 'Operational network switch, router, or access point', TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ASSET_TYPE WHERE type_name = 'Network Switch / Router');

INSERT INTO ASSET_TYPE (type_name, description, is_active)
SELECT 'UPS / Power Backup', 'Uninterruptible power supply system', TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ASSET_TYPE WHERE type_name = 'UPS / Power Backup');

INSERT INTO ASSET_TYPE (type_name, description, is_active)
SELECT 'Barcode / QR Scanner', 'Handheld or fixed optical barcode scanner', TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ASSET_TYPE WHERE type_name = 'Barcode / QR Scanner');

-- DOWN
-- Preserve any seeded problem type already used by a ticket.
DELETE cp FROM COMMON_PROBLEM cp
LEFT JOIN TICKET t ON t.common_problem_id = cp.common_problem_id
WHERE t.ticket_id IS NULL
  AND (
      (cp.problem_name = 'Hardware failure' AND cp.description = 'Physical damage, device failure, or an internal component not working.')
      OR (cp.problem_name = 'Software or application issue' AND cp.description = 'An application error, installation problem, or software not working as expected.')
      OR (cp.problem_name = 'Network or connectivity issue' AND cp.description = 'No network access, slow connection, Wi-Fi, or wired connectivity problem.')
      OR (cp.problem_name = 'Printer or peripheral issue' AND cp.description = 'Printer, scanner, keyboard, mouse, display, or other connected device problem.')
      OR (cp.problem_name = 'Email or account access issue' AND cp.description = 'Email access, password, account sign-in, or permission problem.')
      OR (cp.problem_name = 'Power or UPS issue' AND cp.description = 'Power supply, battery, or uninterruptible power supply problem.')
  );

-- Preserve any seeded asset type already associated with registered assets.
DELETE at FROM ASSET_TYPE at
LEFT JOIN ASSET a ON a.asset_type_id = at.asset_type_id
WHERE a.asset_id IS NULL
  AND at.type_name IN (
      'Desktop Computer', 'Laptop Computer', 'Ticket Printer',
      'Network Switch / Router', 'UPS / Power Backup', 'Barcode / QR Scanner'
  );
