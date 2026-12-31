-- ----------------------------
-- 本地兼职招聘信息撮合：增量升级脚本
-- 已有环境执行本脚本；全新安装直接导入 database.sql 即可。
-- 仅提供信息展示、留言与报名撮合，不涉及订单和平台支付。
-- ----------------------------

SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------
-- Table structure for fox_job
-- ----------------------------
DROP TABLE IF EXISTS `fox_job`;
CREATE TABLE `fox_job`  (
  `id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '发布用户ID',
  `type` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1兼职 2全职 3临时工',
  `category` tinyint(1) NOT NULL DEFAULT 7 COMMENT '1餐饮服务 2零售促销 3教师家教 4司机物流 5文员客服 6技工普工 7其他',
  `title` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '岗位标题',
  `company` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '招聘单位或商家名称',
  `location` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '工作地点',
  `salary` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '薪资（分），0表示面议',
  `salary_unit` tinyint(1) NOT NULL DEFAULT 4 COMMENT '1月薪 2日薪 3时薪 4面议',
  `headcount` tinyint(1) unsigned NOT NULL DEFAULT 1 COMMENT '招聘人数',
  `work_time` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT '' COMMENT '工作时间说明',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '岗位说明',
  `images` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '图片 object key 数组 JSON',
  `image_tags` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL COMMENT '图片标签 JSON：{objectKey:[{text,x,y,aspect}]}',
  `contact` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '联系信息（仅登录用户可见）',
  `status` tinyint(1) NOT NULL DEFAULT 10 COMMENT '10待审核 20招聘中 40已结束 50已下架 60已驳回',
  `reject_reason` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '驳回原因',
  `view_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '浏览量',
  `favorite_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '收藏数',
  `message_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '留言数',
  `apply_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '报名数',
  `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_job_user`(`user_id`, `status`) USING BTREE,
  INDEX `idx_job_status_time`(`status`, `created_at`) USING BTREE,
  INDEX `idx_job_type_status`(`type`, `status`) USING BTREE,
  INDEX `idx_job_category_status`(`category`, `status`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC COMMENT = '本地招聘信息';

-- ----------------------------
-- Table structure for fox_job_favorite
-- ----------------------------
DROP TABLE IF EXISTS `fox_job_favorite`;
CREATE TABLE `fox_job_favorite`  (
  `id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `item_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '招聘信息ID',
  `user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '用户ID',
  `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `uk_job_favorite_user_item`(`user_id`, `item_id`) USING BTREE,
  INDEX `idx_job_favorite_item`(`item_id`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC COMMENT = '招聘收藏';

-- ----------------------------
-- Table structure for fox_job_message
-- ----------------------------
DROP TABLE IF EXISTS `fox_job_message`;
CREATE TABLE `fox_job_message`  (
  `id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `item_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '招聘信息ID',
  `from_user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '发送用户ID',
  `to_user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '接收用户ID',
  `content` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '留言内容',
  `is_read` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0未读 1已读',
  `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_job_message_item`(`item_id`, `created_at`) USING BTREE,
  INDEX `idx_job_message_from`(`from_user_id`) USING BTREE,
  INDEX `idx_job_message_to`(`to_user_id`, `is_read`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC COMMENT = '招聘留言';

-- ----------------------------
-- Table structure for fox_job_application
-- ----------------------------
DROP TABLE IF EXISTS `fox_job_application`;
CREATE TABLE `fox_job_application`  (
  `id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `job_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '招聘信息ID',
  `user_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '报名用户ID',
  `employer_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '招聘方用户ID',
  `name` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '报名人姓名',
  `phone` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '联系电话',
  `intro` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '自我介绍',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0待处理 1合适 2不合适',
  `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `uk_job_application_job_user`(`job_id`, `user_id`) USING BTREE,
  INDEX `idx_job_application_employer`(`employer_id`, `status`) USING BTREE,
  INDEX `idx_job_application_user`(`user_id`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC COMMENT = '招聘报名';

-- ----------------------------
-- 后台菜单与接口权限
-- ----------------------------
DELETE FROM `fox_admins_permission` WHERE `id` LIKE 'JOB_%';

INSERT INTO `fox_admins_permission` VALUES ('JOB_MENU_ROOT', '0', 'job', '招聘管理', 'SolutionOutlined', '##', '##', '{"title":"招聘管理"}', 7, 1, 1, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('JOB_MENU_ITEM', 'JOB_MENU_ROOT', 'job:item', '招聘信息', '', '/job/item', 'job/Item', '{"title":"招聘信息"}', 1, 1, 1, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('JOB_MENU_APPLICATION', 'JOB_MENU_ROOT', 'job:application', '报名管理', '', '/job/application', 'job/Application', '{"title":"报名管理"}', 2, 1, 1, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('JOB_MENU_MESSAGE', 'JOB_MENU_ROOT', 'job:message', '招聘留言', '', '/job/message', 'job/Message', '{"title":"招聘留言"}', 3, 1, 1, '2026-12-30 00:00:00', '2026-12-30 00:00:00');

INSERT INTO `fox_admins_permission` VALUES ('JOB_API_ITEM_LIST', 'JOB_MENU_ITEM', 'jobItem:getListByPage', '招聘列表', '', '/adminapi/jobItem/getListByPage', '', '{"title":"招聘列表"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('JOB_API_ITEM_DETAIL', 'JOB_MENU_ITEM', 'jobItem:getItemDetail', '招聘详情', '', '/adminapi/jobItem/getItemDetail', '', '{"title":"招聘详情"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('JOB_API_ITEM_AUDIT', 'JOB_MENU_ITEM', 'jobItem:auditItem', '审核招聘', '', '/adminapi/jobItem/auditItem', '', '{"title":"审核招聘"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('JOB_API_ITEM_OFFSHELF', 'JOB_MENU_ITEM', 'jobItem:offShelf', '下架招聘', '', '/adminapi/jobItem/offShelf', '', '{"title":"下架招聘"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('JOB_API_ITEM_DELETE', 'JOB_MENU_ITEM', 'jobItem:deleteItem', '删除招聘', '', '/adminapi/jobItem/deleteItem', '', '{"title":"删除招聘"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('JOB_API_ITEM_BATCH_DELETE', 'JOB_MENU_ITEM', 'jobItem:batchDeleteItems', '批量删除', '', '/adminapi/jobItem/batchDeleteItems', '', '{"title":"批量删除"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');

INSERT INTO `fox_admins_permission` VALUES ('JOB_API_APP_LIST', 'JOB_MENU_APPLICATION', 'jobApplication:getListByPage', '报名列表', '', '/adminapi/jobApplication/getListByPage', '', '{"title":"报名列表"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('JOB_API_APP_DELETE', 'JOB_MENU_APPLICATION', 'jobApplication:deleteApplication', '删除报名', '', '/adminapi/jobApplication/deleteApplication', '', '{"title":"删除报名"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');

INSERT INTO `fox_admins_permission` VALUES ('JOB_API_MSG_LIST', 'JOB_MENU_MESSAGE', 'jobMessage:getListByPage', '留言列表', '', '/adminapi/jobMessage/getListByPage', '', '{"title":"留言列表"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');
INSERT INTO `fox_admins_permission` VALUES ('JOB_API_MSG_DELETE', 'JOB_MENU_MESSAGE', 'jobMessage:deleteMessage', '删除留言', '', '/adminapi/jobMessage/deleteMessage', '', '{"title":"删除留言"}', 0, 1, 2, '2026-12-30 00:00:00', '2026-12-30 00:00:00');

SET FOREIGN_KEY_CHECKS = 1;