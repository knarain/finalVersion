-- Read-only metadata checks. No application rows or secrets are selected.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'u698690732_stg_rs'
  AND TABLE_NAME IN ('albums', 'album_images', 'album_comments', 'album_favorites', 'album_auth_tokens')
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = 'u698690732_stg_rs'
  AND TABLE_NAME IN ('album_comments', 'album_favorites', 'album_auth_tokens')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;
