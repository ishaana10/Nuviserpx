-- Each company keeps its own connection to All Pest (the fumigation app): its address and the secret shared with it.
ALTER TABLE `tenants` ADD COLUMN IF NOT EXISTS `allpest_url` varchar(190) DEFAULT NULL;
ALTER TABLE `tenants` ADD COLUMN IF NOT EXISTS `allpest_secret` varchar(190) DEFAULT NULL;
