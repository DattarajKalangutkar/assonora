-- Keep the provider listing compatible with the provider category field
-- expected by the current API. Safe to run more than once.
SET @provider_category_column_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'provider_profiles'
      AND column_name = 'provider_category_id'
);
SET @provider_category_column_ddl = IF(
    @provider_category_column_exists = 0,
    'ALTER TABLE provider_profiles ADD COLUMN provider_category_id BIGINT UNSIGNED NULL AFTER user_id',
    'SELECT 1'
);
PREPARE provider_category_column_statement FROM @provider_category_column_ddl;
EXECUTE provider_category_column_statement;
DEALLOCATE PREPARE provider_category_column_statement;

SET @provider_category_index_exists = (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'provider_profiles'
      AND index_name = 'idx_provider_category'
);
SET @provider_category_index_ddl = IF(
    @provider_category_index_exists = 0,
    'ALTER TABLE provider_profiles ADD KEY idx_provider_category (provider_category_id)',
    'SELECT 1'
);
PREPARE provider_category_index_statement FROM @provider_category_index_ddl;
EXECUTE provider_category_index_statement;
DEALLOCATE PREPARE provider_category_index_statement;

UPDATE provider_profiles p
JOIN (
    SELECT ps.provider_id, MIN(s.category_id) AS category_id
    FROM provider_services ps
    JOIN services s ON s.id = ps.service_id
    GROUP BY ps.provider_id
) existing_provider_categories ON existing_provider_categories.provider_id = p.user_id
SET p.provider_category_id = existing_provider_categories.category_id
WHERE p.provider_category_id IS NULL;
