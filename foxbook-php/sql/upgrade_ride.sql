-- ----------------------------
-- 顺风车出行信息撮合：增量升级脚本
-- 已有环境执行本脚本；全新安装直接导入 database.sql 即可。
-- 仅提供信息展示与撮合，不涉及订单、报名和平台支付。
-- ----------------------------

SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------
-- Table structure for fox_ride
-- ----------------------------
DROP TABLE IF EXISTS `fox_ride`;
CREATE TABLE `fox_ride`  (
  `id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '发布用户ID',
  `type` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1车找人 2人找车',
  `title` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '标题',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '补充说明',
  `depart` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '出发地',
  `destination` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '目的地',
  `depart_time` datetime NOT NULL COMMENT '出发时间',
  `seats` tinyint(1) unsigned NOT NULL DEFAULT 1 COMMENT '座位数/乘车人数',
  `fee` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '费用（分），0表示免费或面议',
  `images` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '图片 object key 数组 JSON',
  `image_tags` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL COMMENT '图片标签 JSON：{objectKey:[{text,x,y,aspect}]}',
  `contact` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '联系信息（仅登录用户可见）',
  `status` tinyint(1) NOT NULL DEFAULT 10 COMMENT '10待审核 20拼车中 40已结束 50已下架 60已驳回',
  `reject_reason` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '驳回原因',
  `view_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '浏览量',
  `favorite_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '收藏数',
  `message_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '留言数',
  `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_ride_user`(`user_id`, `status`) USING BTREE,
  INDEX `idx_ride_status_time`(`status`, `created_at`) USING BTREE,
  INDEX `idx_ride_type_status`(`type`, `status`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC COMMENT = '顺风车出行信息';

-- ----------------------------
-- Table structure for fox_ride_favorite
-- ----------------------------
DROP TABLE IF EXISTS `fox_ride_favorite`;
CREATE TABLE `fox_ride_favorite`  (
  `id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `item_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '顺风车信息ID',
  `user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '用户ID',
  `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `uk_ride_favorite_user_item`(`user_id`, `item_id`) USING BTREE,
  INDEX `idx_ride_favorite_item`(`item_id`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC COMMENT = '顺风车收藏';

-- ----------------------------
-- Table structure for fox_ride_message
-- ----------------------------
DROP TABLE IF EXISTS `fox_ride_message`;
CREATE TABLE `fox_ride_message`  (
  `id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `item_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '顺风车信息ID',
  `from_user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '发送用户ID',
  `to_user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '接收用户ID',
  `content` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '留言内容',
  `is_read` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0未读 1已读',
  `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_ride_message_item`(`item_id`, `created_at`) USING BTREE,
  INDEX `idx_ride_message_from`(`from_user_id`) USING BTREE,
  INDEX `idx_ride_message_to`(`to_user_id`, `is_read`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC COMMENT = '顺风车留言';

-- ----------------------------
-- 后台菜单与接口权限
-- ----------------------------
DELETE FROM `fox_admins_permission` WHERE `id` LIKE 'RIDE_%';

INSERT INTO `fox_admins_permission` VALUES ('RIDE_MENU_ROOT', '0', 'ride', '顺风车管理', 'CarOutlined', '##', '##', '{"title":"顺风车管理"}', 6, 1, 1, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('RIDE_MENU_ITEM', 'RIDE_MENU_ROOT', 'ride:item', '顺风车信息', '', '/ride/item', 'ride/Item', '{"title":"顺风车信息"}', 1, 1, 1, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('RIDE_MENU_MESSAGE', 'RIDE_MENU_ROOT', 'ride:message', '顺风车留言', '', '/ride/message', 'ride/Message', '{"title":"顺风车留言"}', 2, 1, 1, '2026-12-30 00:00:00', '2026-12-30 00:00:00');

INSERT INTO `fox_admins_permission` VALUES ('RIDE_API_ITEM_LIST', 'RIDE_MENU_ITEM', 'rideItem:getListByPage', '顺风车列表', '', '/adminapi/rideItem/getListByPage', '', '{"title":"顺风车列表"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('RIDE_API_ITEM_DETAIL', 'RIDE_MENU_ITEM', 'rideItem:getItemDetail', '顺风车详情', '', '/adminapi/rideItem/getItemDetail', '', '{"title":"顺风车详情"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('RIDE_API_ITEM_AUDIT', 'RIDE_MENU_ITEM', 'rideItem:auditItem', '审核顺风车', '', '/adminapi/rideItem/auditItem', '', '{"title":"审核顺风车"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('RIDE_API_ITEM_OFFSHELF', 'RIDE_MENU_ITEM', 'rideItem:offShelf', '下架顺风车', '', '/adminapi/rideItem/offShelf', '', '{"title":"下架顺风车"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('RIDE_API_ITEM_DELETE', 'RIDE_MENU_ITEM', 'rideItem:deleteItem', '删除顺风车', '', '/adminapi/rideItem/deleteItem', '', '{"title":"删除顺风车"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('RIDE_API_ITEM_BATCH_DELETE', 'RIDE_MENU_ITEM', 'rideItem:batchDeleteItems', '批量删除', '', '/adminapi/rideItem/batchDeleteItems', '', '{"title":"批量删除"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');

INSERT INTO `fox_admins_permission` VALUES ('RIDE_API_MSG_LIST', 'RIDE_MENU_MESSAGE', 'rideMessage:getListByPage', '留言列表', '', '/adminapi/rideMessage/getListByPage', '', '{"title":"留言列表"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('RIDE_API_MSG_DELETE', 'RIDE_MENU_MESSAGE', 'rideMessage:deleteMessage', '删除留言', '', '/adminapi/rideMessage/deleteMessage', '', '{"title":"删除留言"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');

SET FOREIGN_KEY_CHECKS = 1;