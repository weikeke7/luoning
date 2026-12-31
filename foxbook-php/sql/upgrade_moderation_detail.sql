-- 管理端机审详情接口权限；可重复执行，不改角色绑定。
INSERT INTO `fox_admins_permission`
(`id`,`parent_id`,`name`,`title`,`icon`,`path`,`component`,`meta`,`sort`,`status`,`type`,`created_at`,`updated_at`)
SELECT 'MOD_DETAIL_API', '4', 'contentModeration:getDetail', '查看审核详情', '', '/adminapi/contentModeration/getDetail', '', '{"title":"查看审核详情"}', 0, 1, 2, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `fox_admins_permission` WHERE `id` = 'MOD_DETAIL_API');
