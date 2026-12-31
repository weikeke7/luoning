-- 统一内容审核。MySQL 5.7+；可重复执行；不重检、不改写旧数据的审核结论。
-- 九张业务表必须已由对应模块升级创建。此脚本不自动创建缺失的业务模块。
CREATE TABLE IF NOT EXISTS `fox_content_moderation_task` (
  `id` char(36) NOT NULL,
  `type` varchar(32) NOT NULL,
  `target_id` char(36) NOT NULL,
  `version` char(36) NOT NULL,
  `kind` varchar(8) NOT NULL COMMENT 'text/image',
  `object_key` varchar(1024) NOT NULL DEFAULT '',
  `object_hash` char(64) NOT NULL COMMENT 'object_key SHA256，仅作图片任务去重',
  `trace_id` varchar(128) NULL DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'pending' COMMENT 'pending/pass/manual/error',
  `result` json NULL,
  `errors` json NULL,
  `attempts` int unsigned NOT NULL DEFAULT 0,
  `submitted_at` datetime NULL,
  `completed_at` datetime NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_moderation_task_object` (`type`,`target_id`,`version`,`kind`,`object_hash`),
  UNIQUE KEY `uk_moderation_task_trace` (`trace_id`),
  KEY `idx_moderation_task_state` (`status`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='内容微信检测任务';

CREATE TABLE IF NOT EXISTS `fox_content_moderation_log` (
  `id` char(36) NOT NULL,
  `type` varchar(32) NOT NULL DEFAULT '',
  `target_id` char(36) NOT NULL DEFAULT '',
  `version` char(36) NULL DEFAULT NULL,
  `decision` varchar(32) NOT NULL COMMENT 'machine_N/approve/reject/published/callback_received',
  `admin_id` char(36) NULL DEFAULT NULL,
  `reason` varchar(500) NULL DEFAULT NULL,
  `trace_id` varchar(128) NULL DEFAULT NULL COMMENT '仅回调收件记录填写，其他审核日志为NULL',
  `payload` json NULL COMMENT '早到回调收件，保留人工复核证据',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_moderation_log_trace` (`trace_id`),
  KEY `idx_moderation_log_target` (`type`,`target_id`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='审核决定与微信回调收件日志';

-- 5.7 不支持 ADD COLUMN IF NOT EXISTS，使用 information_schema + PREPARE。
-- 存储过程仅用于本次升级，执行后删除，不引入运行时依赖。
DROP PROCEDURE IF EXISTS `fox_upgrade_content_moderation`;
DELIMITER $$
CREATE PROCEDURE `fox_upgrade_content_moderation`()
BEGIN
  DECLARE done INT DEFAULT 0;
  DECLARE table_name_value VARCHAR(64);
  DECLARE tables_cursor CURSOR FOR
    SELECT 'fox_post' UNION ALL SELECT 'fox_discuss' UNION ALL SELECT 'fox_comments'
    UNION ALL SELECT 'fox_secondhand_item' UNION ALL SELECT 'fox_ride' UNION ALL SELECT 'fox_job'
    UNION ALL SELECT 'fox_secondhand_message' UNION ALL SELECT 'fox_ride_message' UNION ALL SELECT 'fox_job_message';
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = 1;
  OPEN tables_cursor;
  table_loop: LOOP
    FETCH tables_cursor INTO table_name_value;
    IF done = 1 THEN LEAVE table_loop; END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = table_name_value AND column_name = 'moderation_status') THEN
      SET @moderation_sql = CONCAT('ALTER TABLE `', table_name_value, '` ADD COLUMN `moderation_status` tinyint NOT NULL DEFAULT 1 COMMENT ''0微信检测中 1通过 2人工 3驳回 4检测异常''');
      PREPARE moderation_stmt FROM @moderation_sql;
      EXECUTE moderation_stmt;
      DEALLOCATE PREPARE moderation_stmt;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = table_name_value AND column_name = 'moderation_reason') THEN
      SET @moderation_sql = CONCAT('ALTER TABLE `', table_name_value, '` ADD COLUMN `moderation_reason` varchar(500) NULL DEFAULT NULL');
      PREPARE moderation_stmt FROM @moderation_sql;
      EXECUTE moderation_stmt;
      DEALLOCATE PREPARE moderation_stmt;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = table_name_value AND column_name = 'moderation_version') THEN
      SET @moderation_sql = CONCAT('ALTER TABLE `', table_name_value, '` ADD COLUMN `moderation_version` char(36) NULL DEFAULT NULL');
      PREPARE moderation_stmt FROM @moderation_sql;
      EXECUTE moderation_stmt;
      DEALLOCATE PREPARE moderation_stmt;
    END IF;
  END LOOP;
  CLOSE tables_cursor;
END$$
DELIMITER ;
CALL `fox_upgrade_content_moderation`();
DROP PROCEDURE `fox_upgrade_content_moderation`;

-- 历史分类审核状态修正（幂等）
-- 修复旧分类待审记录被新增字段默认值误标为通过。
-- 仅处理没有新版审核版本的历史记录；绝不生成虚假的微信任务或放行内容。
UPDATE `fox_secondhand_item`
SET `moderation_status` = 4, `moderation_reason` = '历史待审内容尚未完成微信检测，请发布者使用微信登录后重新检测'
WHERE `moderation_version` IS NULL AND `status` = 10 AND `moderation_status` = 1;
UPDATE `fox_ride`
SET `moderation_status` = 4, `moderation_reason` = '历史待审内容尚未完成微信检测，请发布者使用微信登录后重新检测'
WHERE `moderation_version` IS NULL AND `status` = 10 AND `moderation_status` = 1;
UPDATE `fox_job`
SET `moderation_status` = 4, `moderation_reason` = '历史待审内容尚未完成微信检测，请发布者使用微信登录后重新检测'
WHERE `moderation_version` IS NULL AND `status` = 10 AND `moderation_status` = 1;

UPDATE `fox_secondhand_item`
SET `moderation_status` = 3, `moderation_reason` = COALESCE(NULLIF(`reject_reason`, ''), '历史人工审核已驳回')
WHERE `moderation_version` IS NULL AND `status` = 60 AND `moderation_status` = 1;
UPDATE `fox_ride`
SET `moderation_status` = 3, `moderation_reason` = COALESCE(NULLIF(`reject_reason`, ''), '历史人工审核已驳回')
WHERE `moderation_version` IS NULL AND `status` = 60 AND `moderation_status` = 1;
UPDATE `fox_job`
SET `moderation_status` = 3, `moderation_reason` = COALESCE(NULLIF(`reject_reason`, ''), '历史人工审核已驳回')
WHERE `moderation_version` IS NULL AND `status` = 60 AND `moderation_status` = 1;
