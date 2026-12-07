-- A company can link its customer portal to its own service request page (a partner app): page address, shared secret and button label.
ALTER TABLE `tenants` ADD COLUMN IF NOT EXISTS `request_link_url` varchar(190) DEFAULT NULL;
ALTER TABLE `tenants` ADD COLUMN IF NOT EXISTS `request_link_secret` varchar(190) DEFAULT NULL;
ALTER TABLE `tenants` ADD COLUMN IF NOT EXISTS `request_link_label` varchar(60) DEFAULT NULL;
-- Carry over a link saved under the earlier column names, then retire them.
UPDATE `tenants` SET `request_link_url` = CONCAT(`allpest_url`, '/public_allpest_request.php'), `request_link_secret` = `allpest_secret`, `request_link_label` = 'Request a fumigation' WHERE `allpest_url` IS NOT NULL AND `allpest_url` <> '' AND `request_link_url` IS NULL;
ALTER TABLE `tenants` DROP COLUMN IF EXISTS `allpest_url`;
ALTER TABLE `tenants` DROP COLUMN IF EXISTS `allpest_secret`;
