SET @avatar_path_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'avatar_path'
);
SET @avatar_path_sql = IF(
    @avatar_path_exists = 0,
    'ALTER TABLE users ADD COLUMN avatar_path VARCHAR(64) NULL AFTER username',
    'SELECT 1'
);
PREPARE avatar_path_statement FROM @avatar_path_sql;
EXECUTE avatar_path_statement;
DEALLOCATE PREPARE avatar_path_statement;
