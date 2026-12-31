# Foxbook 项目开发指南

本文是仓库级架构说明与 AI 协作约定，适用于根目录及全部子目录。后续开发必须先确定改动归属，再阅读对应入口与同类实现；不要凭通用框架经验猜测本项目行为。

## 1. 开发原则

- 代码应规范、可维护、可复用；公共逻辑适度封装，避免过度设计。
- 优先复用现有组件、服务、请求封装和成熟依赖，不重复造轮子。
- 适当添加中文注释，重点解释业务规则、事务边界和不直观原因，不给显而易见的代码逐行注释。
- 不做兜底式、补丁式开发。先定位根因，再在真正拥有该职责的层修复。
- 不确定时先查源码、配置、数据库定义和调用方；若仍存在会改变产品行为的歧义，再向用户确认。
- 开始前执行 `git status --short`。工作区可能已有用户改动，禁止覆盖、回退或顺手格式化无关文件。
- 改动尽量限制在所属子项目；跨端功能按“数据库（如需要）→ 后端契约/业务 → 前端消费者 → 配置/部署产物”推进。

## 2. 项目全景

Foxbook 是一个社区系统，仓库包含四个实际运行面：

```text
foxbook-admin (Vue 3 管理端，/admin/)
        │ /adminapi/*、/common/*
        ▼
foxbook-php (Webman 2.1，业务与数据真源)
        ▲
        │ /api/*、/common/*
foxbook-uni (uni-app 用户端，小程序/H5/App)

foxbook-php/app/web (Think Template 服务端渲染 PC Web)
        │ 显式 Web 路由、Cookie/Session
        └──────────► 同一套 service/model/database
```

主要基础设施：MySQL、Redis、Redis Queue、阿里云 OSS、阿里云邮件推送、微信小程序。后端默认监听 `0.0.0.0:8011`，时区为 `Asia/Shanghai`。

### 顶层目录

- `foxbook-php/`：Webman 后端、服务端渲染 PC Web、数据库初始化文件、管理端已构建静态文件。
- `foxbook-admin/`：Vue 3 + Vite + Pinia + Ant Design Vue 管理后台源码。
- `foxbook-uni/`：Vue 3 uni-app 用户端，内置 Wot Design Uni 组件库。
- `images/`、根目录图片：README 展示素材，不参与运行。
- `.codex/skills/foxbook-dev/`：项目开发参考资料；涉及本仓库开发时优先参考。

## 3. 需求归属速查

- API 契约、鉴权、业务规则、事务、持久化：`foxbook-php/app/`。
- 管理员 CRUD、配置页面、权限菜单：`foxbook-admin/src/` + `foxbook-php/app/adminapi/`，通常还涉及 `database.sql` 的权限数据。
- 用户小程序/H5/App 页面：`foxbook-uni/` + `foxbook-php/app/api/`。
- PC 官网/论坛页面：`foxbook-php/app/web/`、`foxbook-php/public/web/`、`config/route.php`。
- 多端上传：前端本地上传工具 + `app/common/controller/AlibabaCloud.php` + 平台 OSS 配置。
- 表结构和初始化数据：`foxbook-php/database.sql`。仓库当前没有独立 migration 目录。
- 活动消息群发：管理端页面 → `adminapi/ActivityMessage` → `ActivityMessageService` → Redis Queue → `ActivityMessagePush` → `fox_message`。

## 4. 后端：`foxbook-php`

### 4.1 技术与入口

- PHP `>= 8.1`，Webman Framework `^2.1`，Eloquent 风格 ORM。
- 依赖定义：`composer.json`；环境模板：`.env.example`。
- Linux/部署入口：`php start.php start`；Windows 开发入口：`windows.bat`（内部执行 `php windows.php`）。
- HTTP 进程配置：`config/process.php`；数据库：`config/database.php`；Redis：`config/redis.php`。
- `.env`、`vendor/`、`runtime/`、`install.lock` 均不应提交；禁止把真实密钥写入源码或示例文件。

### 4.2 模块边界

```text
app/
├─ api/controller/       用户端 JSON API，前缀 /api
├─ adminapi/controller/  管理端 JSON API，前缀 /adminapi
├─ common/controller/    多端共享能力，前缀 /common
├─ web/controller/       服务端渲染 PC Web 控制器
├─ web/view/pc/          Think Template 页面与局部模板
├─ service/              可复用业务、事务和外部集成
├─ model/                数据模型、关联、cast、派生字段
├─ middleware/           跨域、安装检查、鉴权、操作日志
└─ queue/redis/          Redis 队列消费者
```

业务逻辑不得堆在控制器中：控制器负责输入、权限、调用编排和响应；事务、计数一致性、批处理、外部服务等进入 `app/service/`。已有服务应优先复用，例如：

- `PostInteractionService`：点赞/收藏切换、事务和计数锁。
- `CommentService`、`MessageService`：评论与消息副作用。
- `PostContentService`：正文渲染与摘要。
- `PlatformConfigService`：站点、OSS、邮件、微信配置归一化。
- `RequestAuthService`、`AdminPermissionService`、`WebAuthService`：三种登录上下文与权限。
- `FrontendPageDataService`：PC Web 公共页面数据。
- `ActivityMessageService`：活动消息建单、入队、分批投递和幂等。

### 4.3 路由约定

- `config/route.php` 主要显式声明 `/admin[/{path:.*}]` 的 SPA 入口，以及 `/`、`/post/{id}`、`/account/*` 等 PC Web 路由。
- `api`、`adminapi`、`common` 默认按“模块/控制器/方法”映射，不要为普通 JSON 接口额外发明 REST 路由。例如：
  - `/api/post/getListByPage`
  - `/api/auth/mnpLogin`
  - `/adminapi/post/setTop`
  - `/common/AlibabaCloud/credential`
- 新接口先选对模块，再沿用相邻控制器命名和大小写。前端 API 工厂只传 `controller/action`，不要传 `/admin/...` 或完整 URL。

### 4.4 控制器与响应

- 公共基类是 `app/BaseController.php`；`BaseApi` 和 `BaseAdminApi` 仅作模块语义基类。
- 标准 CRUD 列表优先配置：
  - `protected $dataModel`
  - `protected array $with`
  - `protected array $allowSearch`
  - `protected array $searchConfig`
- 搜索统一走 `handleSearchConditions()`；支持精确、`like`、比较、`between`、`in`、`date_range`，不要在每个控制器复制同一套过滤代码。
- 分页入参是 `page`、`pageSize`、`queryForm`，返回 `result.list/total/page/pageSize/lastPage/hasMore`。
- JSON 包络统一为：成功 `success()` → `{code: 200, message, result}`；失败 `fail()` → `{code, message}`。
- 业务码 `2001` 表示登录缺失、无效或过期；`403` 表示管理权限不足。不要随意创造第二套包络或过期码。
- 输入校验沿用当前 validation/`BusinessException` 机制；不要只依靠前端校验。

### 4.5 鉴权、中间件与权限

- 全局中间件：`AccessControl`、`InstallCheck`。
- `/api/*`：`OperationLog`；需要用户身份的 action 通过 `getUserId()`/`RequestAuthService` 主动要求登录。
- `/adminapi/*`：`AuthCheck` + `OperationLog`。
- 管理端 token 请求头为小写约定 `authorization`；uni-app 用户 token 为 `Authorization`。后端解析两种大小写，但前端保持各自现有写法。
- token 到用户/管理员 ID 的映射保存在 Redis。
- 管理员权限不是“有页面就能访问”：`AuthCheck` 按请求 path 查找 `fox_admins_permission.type = 2`，再核对角色绑定；创始角色 `is_founder = 1` 具有全部权限。
- 新增管理能力通常需要同时补齐菜单权限（`type = 1`）、API 权限（`type = 2`）与角色绑定。
- 操作日志会记录请求数据；新增敏感字段时同步更新脱敏逻辑，绝不能记录密码、token、密钥或验证码。

### 4.6 模型与数据库访问

- 模型统一继承 `app/model/BaseModel.php`。
- 新记录主键由 BaseModel 自动生成 UUID v7 字符串；历史初始化数据包含非 UUID ID，业务代码不要假设所有旧 ID 都符合 UUID 格式。
- 物理表使用 `fox_` 前缀，运行时由 `DB_PREFIX=fox_` 注入；模型 `$table` 必须写逻辑名，如 `post`、`users`、`admins_permission`，禁止再加 `fox_`。
- 时间字段通常 cast 为 Unix 秒供前端显示；JSON 字段应在模型中 cast 为数组，例如 `post.media`、`platform_config.value`。
- 新字段要同时检查：SQL、模型 cast/hidden/appends/fillable、关联、控制器响应和所有消费端。
- 涉及计数器、关系切换或群发时使用事务、行锁/唯一索引和批处理，不通过前端乐观结果代替数据库一致性。

### 4.7 PC Web

- `app/web` 是独立的服务端渲染前端，不等同于 `foxbook-uni`。
- `BaseFrontendController` 使用 Think Template，公共模板数据、站点配置、导航、用户格式化和媒体 URL 在此及 `FrontendPageDataService` 复用。
- 登录态使用 Web Cookie/Session，由 `WebAuthService`/`RequestAuthService` 管理；不要套用 uni-app token 跳转逻辑。
- 模板在 `app/web/view/pc/`，公共脚本和样式在 `public/web/assets/`。页面专属样式放 `assets/pages/`，公共交互优先复用 `site.js`。
- Web 表单写操作应保留服务端校验、flash 消息和登录检查。

### 4.8 队列

- Redis Queue 进程由 `config/plugin/webman/redis-queue/` 配置，消费者目录是 `app/queue/redis/`。
- 耗时群发等工作应入队；消费者必须可重试、可幂等，避免一次加载全量用户。
- 修改活动消息时同时检查 `fox_activity_message`、`fox_message.activity_message_id`、唯一索引、队列状态与失败原因。

## 5. 管理端：`foxbook-admin`

### 5.1 技术与入口

- Vue 3 Composition API、Vite 7、Pinia、pinia 持久化、Vue Router、Ant Design Vue 4。
- 入口：`src/main.js`；别名 `@` 指向 `src`；Vite base 为 `/admin/`。
- API 地址来自 `VITE_API_BASE_URL`，OSS 地址来自 `VITE_OSS_BASE_URL`。
- 全局注册 Ant Design 图标和 `DataList`，同类页面保持现有 Composition API 风格。

### 5.2 动态路由与菜单

- 静态路由只包含登录、布局壳、个人中心、账户设置等基础页。
- 业务路由由 `stores/menu.js` 调用 `auth/getMenus` 后动态注入 `Layout`。
- 数据库菜单的 `component` 对应 `src/views` 下相对路径：如 `content/Post` → `src/views/content/Post.vue`。
- 新增业务页面不能只创建 Vue 文件；必须同步菜单记录、组件路径、API 权限和角色权限，否则页面不可达或接口返回 403。
- 路由 history 是 `createWebHistory('/admin/')`，部署代理必须保留 `/admin/*` 回退到 `public/admin/index.html`。

### 5.3 请求与 CRUD 页面

- 统一通过 `src/api/api.js`：`baseAPI` 对应 `/adminapi/*`，`commonAPI` 对应 `/common/*`。
- `src/utils/request.js` 负责 axios baseURL、token、业务码和全局错误处理；页面不要直接新建 axios 实例。
- 普通表格页复用 `DataList.vue` 和 `SearchForm.vue`：
  1. 页面声明 `searchFields`、`columns`。
  2. `DataList` 的 `api` 使用 `controller/action`。
  3. 搜索调用 `dataListRef.search({ queryForm: params })`。
  4. 后端返回标准分页包络。
- 公共逻辑优先提取到 `components/`、`utils/` 或 store，但仅在至少有清晰复用点时封装。
- Unix 时间使用 `dayjs.unix(...)`；OSS 媒体显示使用 `getImageUrl()`。
- 上传先用 `commonAPI.get('AlibabaCloud/credential')` 取得临时凭证，再由 `utils/ossUpload.js` 直传 OSS；不要把长期 AccessKey 放到浏览器。

### 5.4 构建与部署边界

- `npm run dev`：本地 Vite 服务，默认端口 3000。
- `npm run build`：输出 `foxbook-admin/dist/`，该目录被忽略。
- Webman 的 `/admin` 实际服务 `foxbook-php/public/admin/index.html`；该目录是已跟踪部署产物。
- Vite 构建不会自动同步到 `foxbook-php/public/admin/`。只有任务明确包含部署产物时，才在构建成功后更新该目录，并先确认旧 hash 资源的清理范围，避免误删用户文件。

## 6. 用户端：`foxbook-uni`

### 6.1 工程形态

- Vue 3 uni-app 工程，入口 `main.js`，没有仓库级 npm 构建脚本，通常通过 HBuilderX/uni-app 工具链运行和发行。
- `manifest.json` 管理各平台配置；微信小程序 appid 在此。修改平台配置前区分 H5、MP-WEIXIN、App 条件编译。
- `uni_modules/wot-design-uni/` 是第三方组件库源码，原则上不直接修改；通过现有 API 和项目组件适配。
- `pages.json` 启用 easycom：`q-*` 映射本地业务组件，`wd-*` 映射 Wot Design Uni。

### 6.2 页面与导航

- 所有新页面必须先注册到 `pages.json`，否则 `navigateTo` 无法生效。
- 主 tab 是发现、话题、消息、我的；项目使用自定义 tabBar，并在中间增加发布入口。
- tab 页面使用 `uni.switchTab`，普通页面使用 `uni.navigateTo`；返回行为复用 `utils.navigateBack()`。
- 保留页面现有 `navigationStyle: custom`、下拉刷新和平台条件编译设置。
- 列表通常在 `onLoad`、`onReachBottom`、`onPullDownRefresh` 中维护页码和 `hasMore`；不要把纯页面临时状态全部塞入 Pinia。
- 站点标题通过 `useSiteStore().applyNavigationTitle(...)` 更新，避免在每页硬编码品牌名。

### 6.3 请求、登录与状态

- `api/index.js` 暴露 `baseAPI`（`/api/*`）和 `commonAPI`（`/common/*`）；页面不得拼接完整 API 地址。
- 根域名、OSS 域名在 `core/config.js`；不要在页面里散落环境地址。
- `utils/request.js` 统一调用 `uni.request`、注入 `Authorization`、处理 `2001` 并退出登录。
- 跨页面状态：`store/user.js` 管登录用户，`store/site.js` 管公开站点配置，`store/tabbar.js` 管 tab 与未读数。
- 登录跳转复用 `utils.doLogin()`：微信小程序进入授权登录，其他平台进入账号登录。
- 图片 URL、头像兜底、预览复用 `utils.imgPath()`、`getAvatarPath()`、`previewImage()`。
- 上传复用 `utils/upload.js`，通过临时 OSS 凭证直传，最终在业务数据中保存 object key。

## 7. 数据库：`foxbook-php/database.sql`

`database.sql` 是当前表结构和初始化数据的唯一仓库真源。修改表结构时必须更新该文件，并说明已有环境如何升级；不要只让新安装生效。

### 7.1 表域

- 管理与权限：`fox_admins`、`fox_admins_roles`、`fox_admins_permission`、`fox_admins_role_permission`、`fox_operation_logs`。
- 内容：`fox_category`、`fox_post`、`fox_discuss`、`fox_comments`、`fox_sensitive_word`、`fox_media_check`、`fox_agreement`、`fox_link`、`fox_web_top_nav`。
- 用户与互动：`fox_users`、`fox_likes`、`fox_favorites`、`fox_comment_likes`、`fox_user_follow`、`fox_auth_tag`、`fox_user_auth_tag`。
- 消息：`fox_activity_message`、`fox_message`。
- 平台配置：`fox_platform_config`，当前 key 包含 `wechat_mnp`、`aliyun_oss`、`site_settings`、`aliyun_direct_mail`。

### 7.2 关键关系

- 帖子属于用户，可选分类和话题；媒体在 `fox_post.media` 中以 JSON 文本保存。
- 评论通过 `parent_id`、`root_id` 组成回复树，并维护回复、点赞等计数。
- 点赞、收藏、评论点赞、关注均为独立关系表；新增切换逻辑要维护唯一性和汇总计数。
- 用户认证标签通过 `fox_user_auth_tag` 多对多关联 `fox_auth_tag`。
- `fox_message` 同时承载互动、系统和活动消息；活动消息通过 `activity_message_id` 关联群发源记录。
- 管理菜单和 API 权限共用 `fox_admins_permission`：`type = 1` 为菜单，`type = 2` 为接口权限；角色绑定在 `fox_admins_role_permission`。

## 8. 常见跨端开发流程

### 新增管理端 CRUD

1. 在 `database.sql` 确认/增加表、字段、索引和初始化数据。
2. 在后端增加/调整 Model，配置 table、cast、关联。
3. 在 `app/adminapi/controller` 使用 BaseController CRUD 模式；复杂逻辑下沉 service。
4. 增加 `type = 2` API 权限数据。
5. 在 `foxbook-admin/src/views` 复用 `SearchForm`、`DataList` 和 API 工厂。
6. 增加 `type = 1` 菜单及角色绑定，确认 `component` 精确匹配 Vue 文件。
7. 验证普通角色和创始角色，不只验证页面显示。

### 新增用户端功能

1. 先定义 `/api/controller/action` 的请求、响应、登录要求和错误码。
2. 后端复用 service/model，保证业务约束在服务端成立。
3. uni-app 页面通过 `baseAPI` 消费；新增页登记 `pages.json`。
4. 检查未登录、空数据、加载中、分页到底、失败重试和下拉刷新状态。
5. 若 PC Web 也需要该能力，复用同一 service/model，但按 Web 路由、Cookie 和模板交互单独实现。

### 修改字段或响应结构

1. 用 `rg` 查完整字段名和接口路径，列出所有管理端、uni-app、PC Web 消费者。
2. 同步 SQL、Model、Service/Controller、前端展示/提交和初始化数据。
3. 优先保持向后兼容；确需破坏性调整时明确升级步骤，不用前端兜底掩盖后端不一致。

## 9. 验证与交付

仓库当前没有自动化测试套件，因此每次改动必须做与风险相称的定向验证，并在交付时说明实际执行结果。

### 后端

- 对所有改动的 PHP 文件执行 `php -l <file>`。
- 有可用依赖和环境时启动 Webman，至少验证目标接口、鉴权失败、权限失败和正常路径。
- 数据变更检查外键语义、唯一索引、事务回滚、重复请求和历史数据兼容。
- 队列改动验证入队、消费、失败重试、重复消费和大批量内存边界。

### 管理端

- 在 `foxbook-admin/` 执行 `npm run build`。
- 手动验证动态菜单注入、刷新后路由恢复、搜索/重置、分页、编辑/删除和 403/2001 行为。
- 上传功能验证凭证获取、直传、object key 保存与最终 URL 展示。

### uni-app

- 使用目标平台工具链至少编译一次；涉及条件编译时验证对应平台。
- 手动验证页面注册与跳转、登录过期、返回路径、下拉刷新、触底分页、空/错/加载状态和安全区。

### 最终检查

- `git diff --check` 无空白错误。
- `git status --short` 中只出现本任务预期改动；不得把 `.env`、密钥、`vendor/`、`node_modules/`、`unpackage/` 或临时文件纳入提交。
- 文档、数据库种子、权限数据与实现保持一致。

## 10. 禁止事项

- 禁止绕过现有 API 工厂，在 Vue/uni 页面散落原始 HTTP 请求。
- 禁止把管理端业务页面只加到静态 router，绕开数据库动态菜单。
- 禁止给普通 JSON controller/action 再造一套 `/admin/...` REST 路由。
- 禁止在模型 `$table` 中写物理 `fox_` 前缀。
- 禁止只改前端状态或计数来掩盖数据库一致性问题。
- 禁止直接修改第三方依赖目录：`vendor/`、`node_modules/`、`foxbook-uni/uni_modules/wot-design-uni/`。
- 禁止提交真实数据库、Redis、OSS、邮件、微信密钥或登录 token。
- 禁止未经确认批量删除管理端已构建 hash 资源或覆盖用户未提交改动。
