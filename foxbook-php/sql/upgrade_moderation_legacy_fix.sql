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
