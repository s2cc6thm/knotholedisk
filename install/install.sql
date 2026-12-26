DROP TABLE IF EXISTS `kd_config`;
CREATE TABLE `kd_config` (
  `k` varchar(32) NOT NULL,
  `v` text NULL,
  PRIMARY KEY  (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `kd_config` VALUES ('admin_user', 'admin');
INSERT INTO `kd_config` VALUES ('blackip', '');
INSERT INTO `kd_config` VALUES ('title', '树洞网盘');
INSERT INTO `kd_config` VALUES ('keywords', '外链网盘,免费外链,免费图床,图片外链');
INSERT INTO `kd_config` VALUES ('description', '树洞网盘提供大容量云存储服务');
INSERT INTO `kd_config` VALUES ('ip_type', '0');
INSERT INTO `kd_config` VALUES ('home_notice', '');
INSERT INTO `kd_config` VALUES ('analytics_code', '');
INSERT INTO `kd_config` VALUES ('version', '1.0.0');
INSERT INTO `kd_config` VALUES ('filesearch', '1');
INSERT INTO `kd_config` VALUES ('storage', 'local');
INSERT INTO `kd_config` VALUES ('filepath', '');
INSERT INTO `kd_config` VALUES ('aliyun_ak', '');
INSERT INTO `kd_config` VALUES ('aliyun_sk', '');
INSERT INTO `kd_config` VALUES ('name_block', '');
INSERT INTO `kd_config` VALUES ('type_block', '');
INSERT INTO `kd_config` VALUES ('type_image', 'png|jpg|jpeg|gif|bmp|webp|ico|svg|svgz|tif|tiff|heic|exif');
INSERT INTO `kd_config` VALUES ('type_audio', 'mp3|wav|ogg|m4a|flac|aac');
INSERT INTO `kd_config` VALUES ('type_video', 'mp4|webm|flv|f4v|mov|3gp|3gpp|avi|mpg|mpeg|wmv|mkv|ts|dat|asf|mts|m2ts|m3u8|m4v');
INSERT INTO `kd_config` VALUES ('green_check', '0');
INSERT INTO `kd_config` VALUES ('green_check_region_aliyun', 'cn-beijing');
INSERT INTO `kd_config` VALUES ('green_check_region_qcloud', 'ap-beijing');
INSERT INTO `kd_config` VALUES ('green_check_porn', '0');
INSERT INTO `kd_config` VALUES ('green_check_terrorism', '0');
INSERT INTO `kd_config` VALUES ('green_label_porn', 'sexy,porn');
INSERT INTO `kd_config` VALUES ('green_label_terrorism', 'bloody,explosion,outfit,logo,weapon,politics');
INSERT INTO `kd_config` VALUES ('guest_notice', '欢迎使用游客中心，游客上传的文件会保存在当前浏览器记录中。');
INSERT INTO `kd_config` VALUES ('file_notice', '网站所有文件内容均由用户自行上传分享本站严格遵守国家相关法律法规，尊重著作权、版权等第三方权利，如果当前文件侵犯了您的相关权利，请邮件反馈至@qq.com，我们将及时处理。');
INSERT INTO `kd_config` VALUES ('user_storage_quota', '1024');
INSERT INTO `kd_config` VALUES ('user_traffic_quota', '1024');
INSERT INTO `kd_config` VALUES ('traffic_quota_reset_interval', '30');
INSERT INTO `kd_config` VALUES ('traffic_log_enabled', '1');
INSERT INTO `kd_config` VALUES ('traffic_alert_threshold', '80');
INSERT INTO `kd_config` VALUES ('traffic_alert_enabled', '1');
INSERT INTO `kd_config` VALUES ('traffic_anomaly_detection', '1');
INSERT INTO `kd_config` VALUES ('traffic_anomaly_window', '60');
INSERT INTO `kd_config` VALUES ('traffic_anomaly_count', '50');
INSERT INTO `kd_config` VALUES ('traffic_anomaly_avg_size', '100');
INSERT INTO `kd_config` VALUES ('guest_ban_duration', '86400');
INSERT INTO `kd_config` VALUES ('user_anomaly_ban_enabled', '0');
INSERT INTO `kd_config` VALUES ('user_anomaly_ban_duration', '86400');
INSERT INTO `kd_config` VALUES ('login_apiurl', '');
INSERT INTO `kd_config` VALUES ('login_appid', '');
INSERT INTO `kd_config` VALUES ('login_appkey', '');
INSERT INTO `kd_config` VALUES ('login_qq', '0');
INSERT INTO `kd_config` VALUES ('login_wx', '0');
INSERT INTO `kd_config` VALUES ('uploadfile_type', '0');
INSERT INTO `kd_config` VALUES ('downfile_type', '0');
INSERT INTO `kd_config` VALUES ('downfile_protocol', '0');
INSERT INTO `kd_config` VALUES ('downfile_domain', '');
INSERT INTO `kd_config` VALUES ('oss_ak', '');
INSERT INTO `kd_config` VALUES ('oss_sk', '');
INSERT INTO `kd_config` VALUES ('oss_endpoint', '');
INSERT INTO `kd_config` VALUES ('oss_bucket', '');
INSERT INTO `kd_config` VALUES ('qcloud_id', '');
INSERT INTO `kd_config` VALUES ('qcloud_key', '');
INSERT INTO `kd_config` VALUES ('qcloud_region', '');
INSERT INTO `kd_config` VALUES ('qcloud_bucket', '');
INSERT INTO `kd_config` VALUES ('obs_ak', '');
INSERT INTO `kd_config` VALUES ('obs_sk', '');
INSERT INTO `kd_config` VALUES ('obs_endpoint', '');
INSERT INTO `kd_config` VALUES ('obs_bucket', '');
INSERT INTO `kd_config` VALUES ('upyun_name', '');
INSERT INTO `kd_config` VALUES ('upyun_user', '');
INSERT INTO `kd_config` VALUES ('upyun_pwd', '');
INSERT INTO `kd_config` VALUES ('qiniu_ak', '');
INSERT INTO `kd_config` VALUES ('qiniu_sk', '');
INSERT INTO `kd_config` VALUES ('qiniu_bucket', '');
INSERT INTO `kd_config` VALUES ('qiniu_domain', '');
INSERT INTO `kd_config` VALUES ('rainyun_ak', '');
INSERT INTO `kd_config` VALUES ('rainyun_sk', '');
INSERT INTO `kd_config` VALUES ('rainyun_bucket', '');
INSERT INTO `kd_config` VALUES ('rainyun_endpoint', '');

DROP TABLE IF EXISTS `kd_file`;
CREATE TABLE `kd_file` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `type` varchar(50) DEFAULT NULL,
  `size` bigint(20) unsigned NOT NULL DEFAULT '0',
  `hash` varchar(32) NOT NULL,
  `addtime` datetime NOT NULL,
  `lasttime` datetime DEFAULT NULL,
  `ip` varchar(64) NOT NULL DEFAULT '',
  `hide` int(1) NOT NULL DEFAULT '0',
  `pwd` varchar(255) DEFAULT NULL,
  `block` int(1) NOT NULL DEFAULT '0',
  `count` int(11) unsigned NOT NULL DEFAULT '0',
  `uid` int(11) unsigned NOT NULL DEFAULT '0',
  `folder_id` int(11) unsigned NOT NULL DEFAULT '0',
  `sort` int(11) NOT NULL DEFAULT '0',
  `guest_token` varchar(32) DEFAULT NULL,
  `share_key` varchar(64) DEFAULT NULL,
  `share_type` tinyint(1) NOT NULL DEFAULT 0,
  `share_notice` text,
  `share_count` int(11) unsigned NOT NULL DEFAULT 0,
  `direct_share_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `normal_share_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `share_expires_at` datetime DEFAULT NULL,
  `pay_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `pay_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `lifecycle_status` varchar(20) NOT NULL DEFAULT 'active',
  `deleted_at` datetime DEFAULT NULL,
  `purge_after` datetime DEFAULT NULL,
  `description` text,
   PRIMARY KEY (`id`),
   KEY `hash` (`hash`),
   KEY `uid` (`uid`),
   KEY `folder_id` (`folder_id`),
   KEY `idx_guest_token` (`guest_token`),
   KEY `idx_share_key` (`share_key`),
   KEY `idx_file_public_share` (`direct_share_enabled`,`normal_share_enabled`,`share_expires_at`),
   KEY `idx_file_lifecycle_owner` (`uid`,`lifecycle_status`,`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `kd_folder`;
CREATE TABLE `kd_folder` (
  `folder_id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL,
  `parent_id` int(11) unsigned NOT NULL DEFAULT '0',
  `name` varchar(255) NOT NULL,
  `sort` int(11) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `perm_read` tinyint(1) NOT NULL DEFAULT '1',
  `perm_write` tinyint(1) NOT NULL DEFAULT '1',
  `perm_exec` tinyint(1) NOT NULL DEFAULT '1',
  `share_key` varchar(64) DEFAULT NULL,
  `share_need_pwd` tinyint(1) NOT NULL DEFAULT 0,
  `share_pwd` varchar(255) DEFAULT NULL,
  `share_notice` text,
  PRIMARY KEY (`folder_id`),
  KEY `uid` (`uid`),
  KEY `parent_id` (`parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `kd_log`;
CREATE TABLE `kd_log` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL,
  `action` varchar(50) NOT NULL,
  `details` text,
  `ip` varchar(50) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `kd_user`;
CREATE TABLE `kd_user` (
  `uid` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `nickname` varchar(255) NOT NULL,
  `faceimg` varchar(255) DEFAULT NULL,
  `qq_openid` varchar(150) DEFAULT NULL,
  `wx_openid` varchar(150) DEFAULT NULL,
  `enable` tinyint(1) NOT NULL DEFAULT '1',
  `ban_until` datetime DEFAULT NULL,
  `level` tinyint(4) NOT NULL DEFAULT '0',
  `regip` varchar(64) NOT NULL DEFAULT '',
  `loginip` varchar(64) NOT NULL DEFAULT '',
  `login_count` int(11) NOT NULL DEFAULT '0',
  `addtime` datetime NOT NULL,
  `lasttime` datetime NOT NULL,
  `storage_used` bigint(20) unsigned NOT NULL DEFAULT '0',
  `traffic_used` bigint(20) unsigned NOT NULL DEFAULT '0',
  `u_storage_quota` bigint(20) unsigned NOT NULL DEFAULT '0',
  `u_traffic_quota` bigint(20) unsigned NOT NULL DEFAULT '0',
  `last_traffic_reset_time` datetime DEFAULT NULL,
  `u_storage_expire` datetime DEFAULT NULL,
  `u_traffic_expire` datetime DEFAULT NULL,
  PRIMARY KEY (`uid`),
  UNIQUE KEY `username` (`username`),
  KEY `qq_openid` (`qq_openid`),
  KEY `wx_openid` (`wx_openid`),
  KEY `enable` (`enable`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 AUTO_INCREMENT=1000;

DROP TABLE IF EXISTS `kd_migrations`;
CREATE TABLE `kd_migrations` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `version` varchar(120) NOT NULL,
  `executed_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_version` (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `kd_updates`;
CREATE TABLE `kd_updates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `version_code` int(11) unsigned NOT NULL,
  `version_name` varchar(50) NOT NULL,
  `changelog` text,
  `file_path` varchar(255) DEFAULT NULL,
  `sql_path` varchar(255) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `version_code` (`version_code`),
  KEY `status` (`status`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `kd_traffic_log`;
CREATE TABLE `kd_traffic_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `file_id` int(11) unsigned NOT NULL,
  `file_hash` varchar(32) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_size` bigint(20) unsigned NOT NULL,
  `file_type` varchar(50) DEFAULT NULL,
  `owner_uid` int(11) unsigned NOT NULL DEFAULT '0',
  `visitor_uid` int(11) unsigned NOT NULL DEFAULT '0',
  `visitor_ip` varchar(50) NOT NULL,
  `access_type` varchar(20) NOT NULL,
  `traffic_size` bigint(20) unsigned NOT NULL,
  `range_start` bigint(20) unsigned DEFAULT NULL,
  `range_end` bigint(20) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `file_id` (`file_id`),
  KEY `file_hash` (`file_hash`),
  KEY `owner_uid` (`owner_uid`),
  KEY `visitor_uid` (`visitor_uid`),
  KEY `visitor_ip` (`visitor_ip`),
  KEY `access_type` (`access_type`),
  KEY `created_at` (`created_at`),
  KEY `owner_date` (`owner_uid`, `created_at`),
  KEY `visitor_date` (`visitor_uid`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `kd_quota_alert_log`;
CREATE TABLE `kd_quota_alert_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL,
  `alert_type` varchar(40) NOT NULL,
  `period_key` varchar(64) NOT NULL,
  `sent_message` tinyint(1) NOT NULL DEFAULT 0,
  `sent_email` tinyint(1) NOT NULL DEFAULT 0,
  `detail` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_uid_type_period` (`uid`, `alert_type`, `period_key`),
  KEY `uid_created` (`uid`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `kd_card`;
CREATE TABLE `kd_card` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `card_code` varchar(32) NOT NULL,
  `card_type` varchar(20) NOT NULL,
  `storage_quota` bigint(20) unsigned NOT NULL DEFAULT '0',
  `traffic_quota` bigint(20) unsigned NOT NULL DEFAULT '0',
  `status` tinyint(1) NOT NULL DEFAULT '0',
  `used_uid` int(11) unsigned DEFAULT NULL,
  `used_time` datetime DEFAULT NULL,
  `created_by` int(11) unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  `expire_time` datetime DEFAULT NULL,
  `expire_days` int(11) unsigned DEFAULT '0',
  `remark` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `card_code` (`card_code`),
  KEY `card_type` (`card_type`),
  KEY `status` (`status`),
  KEY `used_uid` (`used_uid`),
  KEY `created_at` (`created_at`),
  KEY `expire_time` (`expire_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `kd_ip_ban`;
CREATE TABLE `kd_ip_ban` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip` varchar(50) NOT NULL,
  `ip_type` tinyint(1) NOT NULL DEFAULT '0',
  `ban_type` varchar(20) NOT NULL DEFAULT 'auto',
  `ban_reason` varchar(255) DEFAULT NULL,
  `ban_start` datetime NOT NULL,
  `ban_end` datetime DEFAULT NULL,
  `trigger_count` int(11) unsigned NOT NULL DEFAULT '1',
  `traffic_limit` bigint(20) unsigned NOT NULL DEFAULT '0',
  `traffic_used` bigint(20) unsigned NOT NULL DEFAULT '0',
  `status` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` int(11) unsigned DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `unbanned_at` datetime DEFAULT NULL,
  `unban_reason` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_ip` (`ip`),
  KEY `ip` (`ip`),
  KEY `ban_type` (`ban_type`),
  KEY `ban_end` (`ban_end`),
  KEY `status` (`status`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `kd_ip_ban_log`;
CREATE TABLE `kd_ip_ban_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip` varchar(50) NOT NULL,
  `action` varchar(20) NOT NULL,
  `ban_type` varchar(20) DEFAULT NULL,
  `ban_reason` varchar(255) DEFAULT NULL,
  `ban_end` datetime DEFAULT NULL,
  `operator_uid` int(11) unsigned DEFAULT '0',
  `operator_name` varchar(50) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ip` (`ip`),
  KEY `action` (`action`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


DROP TABLE IF EXISTS `kd_email_config`;
CREATE TABLE `kd_email_config` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `smtp_server` varchar(255) NOT NULL DEFAULT 'smtp.qq.com',
  `smtp_port` int(11) unsigned NOT NULL DEFAULT 587,
  `smtp_user` varchar(255) NOT NULL DEFAULT '',
  `smtp_pass` varchar(255) NOT NULL DEFAULT '',
  `smtp_secure` varchar(10) NOT NULL DEFAULT 'tls',
  `from_email` varchar(255) NOT NULL DEFAULT '',
  `from_name` varchar(255) NOT NULL DEFAULT '',
  `is_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


INSERT INTO `kd_email_config` (`smtp_server`, `smtp_port`, `smtp_user`, `smtp_pass`, `smtp_secure`, `from_email`, `from_name`, `is_enabled`, `updated_at`)
VALUES ('smtp.qq.com', 587, '', '', 'tls', '', '树洞网盘', 0, NOW());


DROP TABLE IF EXISTS `kd_email_verify`;
CREATE TABLE `kd_email_verify` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `code` varchar(10) NOT NULL,
  `type` varchar(20) NOT NULL,
  `ip` varchar(50) NOT NULL,
  `uid` int(11) unsigned NOT NULL DEFAULT 0,
  `is_used` tinyint(1) NOT NULL DEFAULT 0,
  `used_at` datetime DEFAULT NULL,
  `expire_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `email` (`email`),
  KEY `code` (`code`),
  KEY `type` (`type`),
  KEY `ip` (`ip`),
  KEY `uid` (`uid`),
  KEY `expire_at` (`expire_at`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


DROP TABLE IF EXISTS `kd_user_announcement`;
CREATE TABLE `kd_user_announcement` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL DEFAULT '',
  `content` text NOT NULL,
  `type` tinyint(1) NOT NULL DEFAULT '1',
  `status` tinyint(1) NOT NULL DEFAULT '1',
  `sort` int(11) NOT NULL DEFAULT '0',
  `start_time` datetime DEFAULT NULL,
  `end_time` datetime DEFAULT NULL,
  `create_time` datetime NOT NULL,
  `update_time` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `status` (`status`),
  KEY `sort` (`sort`),
  KEY `start_time` (`start_time`),
  KEY `end_time` (`end_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


INSERT INTO `kd_user_announcement` (`title`, `content`, `type`, `status`, `sort`, `start_time`, `end_time`, `create_time`, `update_time`) VALUES
('欢迎使用用户中心', '<p>欢迎使用用户中心！您可以在这里管理个人资料、查看资源配额、兑换卡密等。</p>', 1, 1, 10, NULL, NULL, NOW(), NOW()),
('系统公告功能已上线', '<p>用户中心现在支持公告栏功能啦！管理员可以在后台发布重要通知。</p>', 2, 1, 5, NULL, NULL, NOW(), NOW());


CREATE TABLE IF NOT EXISTS `kd_shop_product` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(120) NOT NULL,
  `description` text NULL,
  `product_type` varchar(20) NOT NULL DEFAULT 'storage',
  `storage_quota` bigint(20) unsigned NOT NULL DEFAULT 0,
  `traffic_quota` bigint(20) unsigned NOT NULL DEFAULT 0,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sort` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `status_sort` (`status`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `kd_shop_order` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_no` varchar(40) NOT NULL,
  `uid` int(11) unsigned NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `product_title` varchar(120) NOT NULL,
  `product_type` varchar(20) NOT NULL,
  `storage_quota` bigint(20) unsigned NOT NULL DEFAULT 0,
  `traffic_quota` bigint(20) unsigned NOT NULL DEFAULT 0,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_type` varchar(20) NOT NULL,
  `payment_method` varchar(20) DEFAULT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'pending_payment',
  `epay_trade_no` varchar(100) DEFAULT NULL,
  `reject_reason` varchar(500) DEFAULT NULL,
  `reviewed_by` varchar(100) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `delay_email_sent_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `paid_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `order_no` (`order_no`), KEY `uid_created` (`uid`,`created_at`), KEY `status_created` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `kd_user_message` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `recipient_uid` int(11) unsigned NOT NULL DEFAULT 0,
  `recipient_role` varchar(20) NOT NULL DEFAULT 'user',
  `sender_uid` int(11) unsigned NOT NULL DEFAULT 0,
  `sender_role` varchar(20) NOT NULL DEFAULT 'system',
  `title` varchar(180) NOT NULL,
  `content` text NOT NULL,
  `reply_to` bigint(20) unsigned DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `is_deleted` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `recipient_box` (`recipient_role`,`recipient_uid`,`is_deleted`,`created_at`), KEY `reply_to` (`reply_to`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `kd_order_cleanup_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category` varchar(24) NOT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  `order_uid` int(11) unsigned NOT NULL DEFAULT 0,
  `order_status` varchar(30) NOT NULL,
  `order_summary` varchar(500) NOT NULL,
  `reminded_at` datetime NOT NULL,
  `cleaned_at` datetime DEFAULT NULL,
  `retention_reason` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `category_order` (`category`, `order_id`),
  KEY `reminded_at` (`reminded_at`),
  KEY `order_uid` (`order_uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `kd_file_entitlement` (`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,`file_id` bigint(20) unsigned NOT NULL,`subject_type` varchar(16) NOT NULL,`subject_id` varchar(64) NOT NULL,`order_id` bigint(20) unsigned NOT NULL,`amount` decimal(10,2) NOT NULL DEFAULT 0.00,`status` varchar(16) NOT NULL DEFAULT 'active',`granted_at` datetime NOT NULL,`revoked_at` datetime DEFAULT NULL,`revoke_reason` varchar(255) DEFAULT NULL,PRIMARY KEY (`id`),UNIQUE KEY `file_subject` (`file_id`,`subject_type`,`subject_id`),KEY `order_id` (`order_id`),KEY `subject_status` (`subject_type`,`subject_id`,`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `kd_file_payment_order` (`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,`order_no` varchar(48) NOT NULL,`file_id` bigint(20) unsigned NOT NULL,`owner_uid` int(11) unsigned NOT NULL,`buyer_uid` int(11) unsigned DEFAULT NULL,`buyer_token` varchar(64) DEFAULT NULL,`amount` decimal(10,2) NOT NULL,`payment_type` varchar(20) NOT NULL,`payment_method` varchar(20) DEFAULT NULL,`status` varchar(24) NOT NULL DEFAULT 'pending_payment',`epay_trade_no` varchar(100) DEFAULT NULL,`reject_reason` varchar(500) DEFAULT NULL,`reviewed_by` varchar(100) DEFAULT NULL,`created_at` datetime NOT NULL,`paid_at` datetime DEFAULT NULL,`reviewed_at` datetime DEFAULT NULL,`delay_email_sent_at` datetime DEFAULT NULL,PRIMARY KEY (`id`),UNIQUE KEY `order_no` (`order_no`),KEY `file_buyer` (`file_id`,`buyer_uid`,`status`),KEY `token_file` (`file_id`,`buyer_token`,`status`),KEY `status_created` (`status`,`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `kd_withdrawal` (`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,`uid` int(11) unsigned NOT NULL,`amount` decimal(10,2) NOT NULL,`qr_path` varchar(255) NOT NULL,`status` varchar(20) NOT NULL DEFAULT 'pending_review',`reject_reason` varchar(500) DEFAULT NULL,`reviewed_by` varchar(100) DEFAULT NULL,`created_at` datetime NOT NULL,`reviewed_at` datetime DEFAULT NULL,PRIMARY KEY (`id`),KEY `uid_created` (`uid`,`created_at`),KEY `status_created` (`status`,`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `kd_business_event` (`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,`entity_type` varchar(32) NOT NULL,`entity_id` bigint(20) unsigned NOT NULL DEFAULT 0,`action` varchar(64) NOT NULL,`actor_type` varchar(20) NOT NULL DEFAULT 'system',`actor_id` bigint(20) unsigned NOT NULL DEFAULT 0,`metadata` text NULL,`ip` varchar(64) DEFAULT NULL,`created_at` datetime NOT NULL,PRIMARY KEY (`id`),KEY `entity_action` (`entity_type`,`entity_id`,`created_at`),KEY `actor_created` (`actor_type`,`actor_id`,`created_at`),KEY `action_created` (`action`,`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `kd_storage_blob` (`hash` char(32) NOT NULL,`size` bigint(20) unsigned NOT NULL DEFAULT 0,`ref_count` bigint(20) unsigned NOT NULL DEFAULT 0,`created_at` datetime NOT NULL,`updated_at` datetime NOT NULL,PRIMARY KEY (`hash`),KEY `ref_count` (`ref_count`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `kd_usage_ledger` (`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,`uid` int(11) unsigned NOT NULL,`usage_type` varchar(20) NOT NULL,`delta_bytes` bigint(20) NOT NULL,`reason` varchar(64) NOT NULL,`file_id` bigint(20) unsigned DEFAULT NULL,`reference_type` varchar(32) DEFAULT NULL,`reference_id` bigint(20) unsigned DEFAULT NULL,`created_at` datetime NOT NULL,PRIMARY KEY (`id`),KEY `uid_type_created` (`uid`,`usage_type`,`created_at`),KEY `file_created` (`file_id`,`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `kd_webdav_account` (`id` int(11) unsigned NOT NULL AUTO_INCREMENT,`uid` int(11) unsigned NOT NULL,`name` varchar(80) NOT NULL,`username` varchar(48) NOT NULL,`password_hash` varchar(255) NOT NULL,`root_folder_id` int(11) unsigned NOT NULL DEFAULT 0,`enabled` tinyint(1) NOT NULL DEFAULT 1,`created_at` datetime NOT NULL,`updated_at` datetime NOT NULL,PRIMARY KEY (`id`),UNIQUE KEY `username` (`username`),KEY `uid` (`uid`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `kd_wallet_account` (`uid` int(11) unsigned NOT NULL,`balance` decimal(12,2) NOT NULL DEFAULT 0.00,`updated_at` datetime NOT NULL,PRIMARY KEY (`uid`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `kd_wallet_ledger` (`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,`uid` int(11) unsigned NOT NULL,`direction` varchar(8) NOT NULL,`transaction_type` varchar(32) NOT NULL,`amount` decimal(12,2) NOT NULL,`balance_after` decimal(12,2) NOT NULL,`counterparty_uid` int(11) unsigned DEFAULT NULL,`reference_type` varchar(30) DEFAULT NULL,`reference_id` bigint(20) unsigned DEFAULT NULL,`remark` varchar(255) DEFAULT NULL,`created_at` datetime NOT NULL,PRIMARY KEY (`id`),KEY `uid_created` (`uid`,`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
