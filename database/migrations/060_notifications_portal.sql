-- Portal notifications: customer and employee portal users get their own bell.
-- audience: 'staff' (existing rows), 'customer' (recipient_id = party id) or 'employee' (recipient_id = employee id).
ALTER TABLE `notifications` ADD COLUMN IF NOT EXISTS `audience` varchar(10) NOT NULL DEFAULT 'staff' AFTER `tenant_id`;
ALTER TABLE `notifications` ADD COLUMN IF NOT EXISTS `recipient_id` int(11) DEFAULT NULL AFTER `audience`;
ALTER TABLE `notifications` ADD INDEX IF NOT EXISTS `idx_notification_portal` (`tenant_id`,`audience`,`recipient_id`,`read_at`);
