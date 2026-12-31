-- ----------------------------
-- 二手闲置信息撮合：增量升级脚本
-- 已有环境执行本脚本；全新安装直接导入 database.sql 即可。
-- 仅提供信息展示与撮合，不涉及资金、订单和平台担保交易。
-- ----------------------------

SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------
-- Table structure for fox_secondhand_category
-- ----------------------------
DROP TABLE IF EXISTS `fox_secondhand_category`;
CREATE TABLE `fox_secondhand_category`  (
  `id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `name` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '分类名称',
  `icon` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '分类图标',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序，越小越靠前',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1启用 0禁用',
  `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `uk_secondhand_category_name`(`name`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC COMMENT = '二手闲置分类';

-- ----------------------------
-- Records of fox_secondhand_category
-- ----------------------------
INSERT INTO `fox_secondhand_category` VALUES ('0195f8a7-2000-7000-8000-000000000001', '数码电子', '📱', 1, 1, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_secondhand_category` VALUES ('0195f8a7-2000-7000-8000-000000000002', '家居日用', '🏠', 2, 1, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_secondhand_category` VALUES ('0195f8a7-2000-7000-8000-000000000003', '服饰鞋包', '👕', 3, 1, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_secondhand_category` VALUES ('0195f8a7-2000-7000-8000-000000000004', '图书文具', '📚', 4, 1, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_secondhand_category` VALUES ('0195f8a7-2000-7000-8000-000000000005', '运动户外', '⚽', 5, 1, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_secondhand_category` VALUES ('0195f8a7-2000-7000-8000-000000000006', '母婴玩具', '🧸', 6, 1, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_secondhand_category` VALUES ('0195f8a7-2000-7000-8000-000000000007', '其他闲置', '📦', 7, 1, '2026-03-18 00:00:00', '2026-03-18 00:00:00');

-- ----------------------------
-- Table structure for fox_secondhand_item
-- ----------------------------
DROP TABLE IF EXISTS `fox_secondhand_item`;
CREATE TABLE `fox_secondhand_item`  (
  `id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '发布用户ID',
  `category_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '分类ID',
  `title` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '标题',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '描述',
  `price` int(10) unsigned NOT NULL COMMENT '价格（分）',
  `condition_level` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1全新 2几乎全新 3轻微使用 4明显使用',
  `images` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '图片 object key 数组 JSON',
  `region_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '地区编码',
  `region_text` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '地区名称',
  `trade_mode` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1面交 2邮寄 3面交/邮寄',
  `contact` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '联系信息（仅登录用户可见）',
  `status` tinyint(1) NOT NULL DEFAULT 10 COMMENT '10待审核 20在售 30交易中(预留) 40已售出 50已下架 60已驳回',
  `reject_reason` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '驳回原因',
  `view_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '浏览量',
  `favorite_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '收藏数',
  `message_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '留言数',
  `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_secondhand_item_user`(`user_id`, `status`) USING BTREE,
  INDEX `idx_secondhand_item_category`(`category_id`, `status`) USING BTREE,
  INDEX `idx_secondhand_item_status_time`(`status`, `created_at`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC COMMENT = '二手闲置信息';

-- ----------------------------
-- Table structure for fox_secondhand_favorite
-- ----------------------------
DROP TABLE IF EXISTS `fox_secondhand_favorite`;
CREATE TABLE `fox_secondhand_favorite`  (
  `id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `item_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '闲置ID',
  `user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '用户ID',
  `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `uk_secondhand_favorite_user_item`(`user_id`, `item_id`) USING BTREE,
  INDEX `idx_secondhand_favorite_item`(`item_id`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC COMMENT = '二手闲置收藏';

-- ----------------------------
-- Table structure for fox_secondhand_message
-- ----------------------------
DROP TABLE IF EXISTS `fox_secondhand_message`;
CREATE TABLE `fox_secondhand_message`  (
  `id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `item_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '闲置ID',
  `from_user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '发送用户ID',
  `to_user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '接收用户ID',
  `content` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '留言内容',
  `is_read` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0未读 1已读',
  `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_secondhand_message_item`(`item_id`, `created_at`) USING BTREE,
  INDEX `idx_secondhand_message_from`(`from_user_id`) USING BTREE,
  INDEX `idx_secondhand_message_to`(`to_user_id`, `is_read`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC COMMENT = '二手闲置留言';

-- ----------------------------
-- 后台菜单与接口权限
-- ----------------------------
DELETE FROM `fox_admins_permission` WHERE `id` LIKE 'SECONDHAND_%';

INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_MENU_ROOT', '0', 'secondhand', '二手管理', 'ShopOutlined', '##', '##', '{"title":"二手管理"}', 5, 1, 1, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_MENU_CATEGORY', 'SECONDHAND_MENU_ROOT', 'secondhand:category', '分类管理', '', '/secondhand/category', 'secondhand/Category', '{"title":"分类管理"}', 1, 1, 1, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_MENU_ITEM', 'SECONDHAND_MENU_ROOT', 'secondhand:item', '闲置管理', '', '/secondhand/item', 'secondhand/Item', '{"title":"闲置管理"}', 2, 1, 1, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_MENU_MESSAGE', 'SECONDHAND_MENU_ROOT', 'secondhand:message', '留言管理', '', '/secondhand/message', 'secondhand/Message', '{"title":"留言管理"}', 3, 1, 1, '2026-03-18 00:00:00', '2026-03-18 00:00:00');

INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_CAT_LIST', 'SECONDHAND_MENU_CATEGORY', 'secondhandCategory:getListByPage', '分类列表', '', '/adminapi/secondhandCategory/getListByPage', '', '{"title":"分类列表"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_CAT_DETAIL', 'SECONDHAND_MENU_CATEGORY', 'secondhandCategory:getCategoryDetail', '分类详情', '', '/adminapi/secondhandCategory/getCategoryDetail', '', '{"title":"分类详情"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_CAT_CREATE', 'SECONDHAND_MENU_CATEGORY', 'secondhandCategory:createCategory', '新增分类', '', '/adminapi/secondhandCategory/createCategory', '', '{"title":"新增分类"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_CAT_UPDATE', 'SECONDHAND_MENU_CATEGORY', 'secondhandCategory:updateCategory', '编辑分类', '', '/adminapi/secondhandCategory/updateCategory', '', '{"title":"编辑分类"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_CAT_DELETE', 'SECONDHAND_MENU_CATEGORY', 'secondhandCategory:deleteCategory', '删除分类', '', '/adminapi/secondhandCategory/deleteCategory', '', '{"title":"删除分类"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_CAT_OPTIONS', 'SECONDHAND_MENU_CATEGORY', 'secondhandCategory:getCategoryOptions', '分类选项', '', '/adminapi/secondhandCategory/getCategoryOptions', '', '{"title":"分类选项"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');

INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_ITEM_LIST', 'SECONDHAND_MENU_ITEM', 'secondhandItem:getListByPage', '闲置列表', '', '/adminapi/secondhandItem/getListByPage', '', '{"title":"闲置列表"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_ITEM_DETAIL', 'SECONDHAND_MENU_ITEM', 'secondhandItem:getItemDetail', '闲置详情', '', '/adminapi/secondhandItem/getItemDetail', '', '{"title":"闲置详情"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_ITEM_AUDIT', 'SECONDHAND_MENU_ITEM', 'secondhandItem:auditItem', '审核闲置', '', '/adminapi/secondhandItem/auditItem', '', '{"title":"审核闲置"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_ITEM_OFFSHELF', 'SECONDHAND_MENU_ITEM', 'secondhandItem:offShelf', '下架闲置', '', '/adminapi/secondhandItem/offShelf', '', '{"title":"下架闲置"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_ITEM_DELETE', 'SECONDHAND_MENU_ITEM', 'secondhandItem:deleteItem', '删除闲置', '', '/adminapi/secondhandItem/deleteItem', '', '{"title":"删除闲置"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_ITEM_BATCH_DELETE', 'SECONDHAND_MENU_ITEM', 'secondhandItem:batchDeleteItems', '批量删除闲置', '', '/adminapi/secondhandItem/batchDeleteItems', '', '{"title":"批量删除闲置"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');

INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_MSG_LIST', 'SECONDHAND_MENU_MESSAGE', 'secondhandMessage:getListByPage', '留言列表', '', '/adminapi/secondhandMessage/getListByPage', '', '{"title":"留言列表"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('SECONDHAND_API_MSG_DELETE', 'SECONDHAND_MENU_MESSAGE', 'secondhandMessage:deleteMessage', '删除留言', '', '/adminapi/secondhandMessage/deleteMessage', '', '{"title":"删除留言"}', 0, 1, 2, '2026-03-18 00:00:00', '2026-03-18 00:00:00');

SET FOREIGN_KEY_CHECKS = 1;