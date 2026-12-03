-- Grant supplier payment permission to purchasing role (already applied databases).
UPDATE roles
SET permissions = JSON_ARRAY_APPEND(permissions, '$', 'finance.payment.supplier')
WHERE nama = 'Staff Purchasing'
  AND JSON_CONTAINS(permissions, '"finance.payment.supplier"') = 0;
