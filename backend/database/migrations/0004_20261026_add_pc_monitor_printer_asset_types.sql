-- UP
INSERT INTO ASSET_TYPE (type_name, description, is_active)
SELECT 'PC', 'Desktop or personal computer', TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ASSET_TYPE WHERE type_name = 'PC');

INSERT INTO ASSET_TYPE (type_name, description, is_active)
SELECT 'Monitor', 'Computer display or monitor', TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ASSET_TYPE WHERE type_name = 'Monitor');

INSERT INTO ASSET_TYPE (type_name, description, is_active)
SELECT 'Printer', 'Computer or office printer', TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM ASSET_TYPE WHERE type_name = 'Printer');

-- DOWN
DELETE at FROM ASSET_TYPE at
LEFT JOIN ASSET a ON a.asset_type_id = at.asset_type_id
WHERE a.asset_id IS NULL
  AND (
      (at.type_name = 'PC' AND at.description = 'Desktop or personal computer')
      OR (at.type_name = 'Monitor' AND at.description = 'Computer display or monitor')
      OR (at.type_name = 'Printer' AND at.description = 'Computer or office printer')
  );
