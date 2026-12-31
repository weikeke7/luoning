-- Idempotent moderation API/menu permissions. Permission primary key is fox_admins_permission.id.
INSERT INTO fox_admins_permission
  (id,parent_id,name,title,icon,path,component,meta,sort,status,type,created_at,updated_at)
VALUES
  ('MOD_DISCUSS_MENU','4','content:discuss','话题管理','','/content/discuss','content/Discuss','{"title":"话题管理"}',3,1,1,NOW(),NOW()),
  ('MOD_DISCUSS_LIST','MOD_DISCUSS_MENU','discuss:getListByPage','话题列表','','/adminapi/discuss/getListByPage','', '{"title":"话题列表"}',0,1,2,NOW(),NOW()),
  ('MOD_DISCUSS_DETAIL','MOD_DISCUSS_MENU','discuss:getDiscussDetail','话题详情','','/adminapi/discuss/getDiscussDetail','', '{"title":"话题详情"}',0,1,2,NOW(),NOW()),
  ('MOD_DISCUSS_AUDIT','MOD_DISCUSS_MENU','discuss:auditContent','审核话题','','/adminapi/discuss/auditContent','', '{"title":"审核话题"}',0,1,2,NOW(),NOW()),
  ('MOD_POST_AUDIT','RI78513FWRIQDQSTO4ZZBNY1OLHJ27IA','post:auditContent','审核帖子','','/adminapi/post/auditContent','', '{"title":"审核帖子"}',0,1,2,NOW(),NOW()),
  ('MOD_COMMENT_AUDIT','5UHLRGTFU0NMTE0QFSQX57YK6RUQ8YPW','comment:auditContent','审核评论','','/adminapi/comment/auditContent','', '{"title":"审核评论"}',0,1,2,NOW(),NOW()),
  ('MOD_JOB_AUDIT','JOB_MENU_ITEM','jobItem:auditContent','审核招聘','','/adminapi/jobItem/auditContent','', '{"title":"审核招聘"}',0,1,2,NOW(),NOW()),
  ('MOD_RIDE_AUDIT','RIDE_MENU_ITEM','rideItem:auditContent','审核顺风车','','/adminapi/rideItem/auditContent','', '{"title":"审核顺风车"}',0,1,2,NOW(),NOW()),
  ('MOD_SECONDHAND_AUDIT','SECONDHAND_MENU_ITEM','secondhandItem:auditContent','审核闲置','','/adminapi/secondhandItem/auditContent','', '{"title":"审核闲置"}',0,1,2,NOW(),NOW()),
  ('MOD_JOB_MESSAGE_AUDIT','JOB_MENU_MESSAGE','jobMessage:auditContent','审核招聘留言','','/adminapi/jobMessage/auditContent','', '{"title":"审核招聘留言"}',0,1,2,NOW(),NOW()),
  ('MOD_RIDE_MESSAGE_AUDIT','RIDE_MENU_MESSAGE','rideMessage:auditContent','审核车留言','','/adminapi/rideMessage/auditContent','', '{"title":"审核顺风车留言"}',0,1,2,NOW(),NOW()),
  ('MOD_SECONDHAND_MESSAGE_AUDIT','SECONDHAND_MENU_MESSAGE','secondhandMessage:auditContent','审核闲置留言','','/adminapi/secondhandMessage/auditContent','', '{"title":"审核闲置留言"}',0,1,2,NOW(),NOW())
ON DUPLICATE KEY UPDATE
  parent_id=VALUES(parent_id), name=VALUES(name), title=VALUES(title), icon=VALUES(icon),
  path=VALUES(path), component=VALUES(component), meta=VALUES(meta), sort=VALUES(sort),
  status=VALUES(status), type=VALUES(type), updated_at=NOW();
