-- Migración aditiva para sincronización bidireccional de noticias y medios con bandamusicamoratalla.com
ALTER TABLE `news_events`
    ADD COLUMN `sync_uuid` VARCHAR(64) NULL DEFAULT NULL AFTER `source_url`,
    ADD COLUMN `linked_site` VARCHAR(50) NULL DEFAULT NULL AFTER `sync_uuid`,
    ADD COLUMN `linked_news_id` INT NULL DEFAULT NULL AFTER `linked_site`,
    ADD INDEX `idx_news_events_sync_uuid` (`sync_uuid`);

ALTER TABLE `news_images`
    ADD COLUMN `sync_media_uuid` VARCHAR(64) NULL DEFAULT NULL AFTER `author`,
    ADD COLUMN `linked_media_id` INT NULL DEFAULT NULL AFTER `sync_media_uuid`,
    ADD INDEX `idx_news_images_sync_media_uuid` (`sync_media_uuid`);
