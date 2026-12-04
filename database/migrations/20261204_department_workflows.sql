UPDATE roles
SET permissions = JSON_ARRAY_APPEND(permissions, '$', 'purchasing.receive')
WHERE kode = 'purchasing'
  AND JSON_CONTAINS(permissions, '"purchasing.receive"') = 0;

UPDATE roles
SET permissions = JSON_ARRAY_APPEND(permissions, '$', 'purchasing.close')
WHERE kode = 'purchasing'
  AND JSON_CONTAINS(permissions, '"purchasing.close"') = 0;

INSERT INTO schema_migrations (version)
VALUES ('20261204_department_workflows')
ON DUPLICATE KEY UPDATE version = version;
