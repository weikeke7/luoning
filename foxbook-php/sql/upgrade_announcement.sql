-- 公告配置升级脚本（已有环境执行一次；新安装直接导入 database.sql）
INSERT IGNORE INTO `fox_platform_config` (`id`, `name`, `key`, `value`, `created_at`, `updated_at`) VALUES
('31c6d8f2-7c63-7d75-9070-7f2b3c5b7f12', '公告配置', 'announcement', '{"enabled": false, "title": "站点公告", "content": ""}', '2026-12-30 00:00:00', '2026-12-30 00:00:00');

INSERT IGNORE INTO `fox_admins_permission` VALUES
('ANNOUNCEMENT_MENU', '5', 'platformConfigs:announcement', '公告配置', '', '/platform_configs/announcement', 'config/Announcement', '{"title":"公告配置"}', 1, 1, 1, '2026-12-30 00:00:00', '2026-12-30 00:00:00'),
('ANNOUNCEMENT_API_GET', 'ANNOUNCEMENT_MENU', 'announcementConfig:getConfig', '读取公告配置', '', '/adminapi/AnnouncementConfig/getConfig', '', '{"title":"读取公告配置"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00'),
('ANNOUNCEMENT_API_SAVE', 'ANNOUNCEMENT_MENU', 'announcementConfig:saveConfig', '保存公告配置', '', '/adminapi/AnnouncementConfig/saveConfig', '', '{"title":"保存公告配置"}', 0, 1, 2, '2026-12-30 14:00:00', '2026-12-30 14:00:00');
