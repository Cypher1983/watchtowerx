-- =====================================================================
-- WatchTowerX: prod DB update for release v3.29.0.0:
-- the fleet security overview permission (2026-12-14)
-- Brings prod from migration 2026_12_14_000004 up to 2026_12_14_000005
-- (1 migration, one batch). Run in SQLyog against the prod DB.
-- =====================================================================

-- This is the manual twin of
--   database/migrations/2026_12_14_000005_create_view_security_permission.php
-- Run the migration normally if you prefer; this script is for deployments
-- that apply migrations manually. It is idempotent and only adds.
--
--   2026_12_14_000005: the "view security" permission, granted to admin.
--     Then the Spatie permission cache rows are cleared.


-- ---------------------------------------------------------------------
-- PREFLIGHT (run on its own first)
-- ---------------------------------------------------------------------
-- SELECT MAX(migration) FROM migrations;
--   expect 2026_12_14_000004_schedule_releases_sync
-- SELECT id FROM permissions WHERE name = 'view security';
--   expect no rows


SET @batch := (SELECT MAX(batch) + 1 FROM migrations);

-- 2026_12_14_000005_create_view_security_permission
INSERT INTO `permissions` (`name`, `guard_name`, `created_at`, `updated_at`)
SELECT 'view security', 'web', NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `permissions`
    WHERE `name` = 'view security' AND `guard_name` = 'web'
);

INSERT INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT p.id, r.id
FROM `permissions` p
JOIN `roles` r
    ON r.name = 'admin'
    AND r.guard_name = 'web'
    AND r.deleted_at IS NULL
WHERE p.name = 'view security'
  AND p.guard_name = 'web'
  AND NOT EXISTS (
      SELECT 1 FROM `role_has_permissions` x
      WHERE x.permission_id = p.id AND x.role_id = r.id
  );

INSERT INTO `migrations` (`migration`, `batch`)
VALUES ('2026_12_14_000005_create_view_security_permission', @batch);

DELETE FROM `cache`
WHERE `key` LIKE '%spatie.permission.cache%';


-- ---------------------------------------------------------------------
-- POST-FLIGHT (run after the update)
-- ---------------------------------------------------------------------
-- SELECT batch, COUNT(*) AS migrations_added
-- FROM migrations
-- WHERE batch = @batch
-- GROUP BY batch;
--   expect 1
--
-- SELECT r.name AS role, p.name AS permission
-- FROM role_has_permissions rp
-- JOIN roles r ON r.id = rp.role_id
-- JOIN permissions p ON p.id = rp.permission_id
-- WHERE p.name = 'view security';
--   expect admin
