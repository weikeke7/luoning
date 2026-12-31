-- ----------------------------
-- 图片标签：增量升级脚本
-- 已有环境执行本脚本；全新安装直接导入 database.sql 即可。
-- 标签单独存储，不改变原有 media / images / image_key 图片字段。
-- ----------------------------

SET FOREIGN_KEY_CHECKS = 0;

ALTER TABLE `fox_discuss`
  ADD COLUMN `media_tags` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL COMMENT '图片标签映射 JSON（图片 object key → 标签数组）' AFTER `media`;

ALTER TABLE `fox_post`
  ADD COLUMN `media_tags` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL COMMENT '图片标签映射 JSON（图片 object key → 标签数组）' AFTER `media`;

ALTER TABLE `fox_post_poll_option`
  ADD COLUMN `image_tags` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL COMMENT '图片标签数组 JSON' AFTER `image_key`;

ALTER TABLE `fox_secondhand_item`
  ADD COLUMN `image_tags` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL COMMENT '图片标签映射 JSON（图片 object key → 标签数组）' AFTER `images`;

SET FOREIGN_KEY_CHECKS = 1;
