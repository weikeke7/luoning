-- 个人主页背景图（已有环境升级使用）
ALTER TABLE `fox_users`
  ADD COLUMN `background_image` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '个人主页背景图' AFTER `avatar`;
