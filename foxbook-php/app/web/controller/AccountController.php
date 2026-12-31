<?php

namespace app\web\controller;

use app\model\CategoryModel;
use app\model\DiscussModel;
use app\model\ActivityMessageModel;
use app\model\MessageModel;
use app\model\PostModel;
use app\model\UsersModel;
use app\service\CommentService;
use app\service\EmailVerificationService;
use app\service\ActivityMessageService;
use app\service\MessageService;
use app\service\PostService;
use app\service\UserAccountService;
use RuntimeException;
use support\Log;
use support\Request;

class AccountController extends BaseFrontendController
{
    private const LOGIN_TYPE_PASSWORD = 'password';
    private const LOGIN_TYPE_EMAIL_CODE = 'email_code';
    private const MESSAGE_FILTER_ALL = 'all';
    private const MESSAGE_FILTER_LIKE_AND_FAVORITE = 'like_and_favorite';
    private const MESSAGE_FILTER_FOLLOW = 'follow';
    private const MESSAGE_FILTER_COMMENT = 'comment';
    private const MESSAGE_FILTER_SYSTEM = 'system';
    private const MESSAGE_FILTER_ACTIVITY = 'activity';

    public function loginForm(Request $request)
    {
        if ($this->getCurrentUserModel()) {
            return redirect('/account');
        }

        return $this->fetch('account/login', [
            'page_title' => '登录 - 永宁一地通',
            'current_nav' => 'login',
        ]);
    }

    public function login(Request $request)
    {
        $loginType = (string) $request->post('login_type', self::LOGIN_TYPE_PASSWORD);

        if (!$request->post('agreement_accepted')) {
            $this->flashError('请先阅读并勾选用户协议。');

            return redirect('/account/login');
        }

        if ($loginType === self::LOGIN_TYPE_EMAIL_CODE) {
            return $this->loginByEmailCode($request);
        }

        $username = trim((string) $request->post('username', ''));
        $password = (string) $request->post('password', '');

        if ($username === '' || $password === '') {
            $this->flashError('请输入账号和密码。');

            return redirect('/account/login');
        }

        $user = UsersModel::where('username', $username)
            ->orWhere('email', $username)
            ->first();

        if (!$user || !password_verify($password, (string) $user->password)) {
            $this->flashError('账号或密码错误。');

            return redirect('/account/login');
        }

        try {
            $user = $this->accountService()->ensureCanLogin($user, '用户不存在');
            $this->accountService()->refreshLoginInfo($user, $request->getRealIp(), 3);
        } catch (\Throwable $exception) {
            $this->flashError($exception->getMessage());
            return redirect('/account/login');
        }

        return $this->issueAuthCookie(redirect('/account'), (string) $user->id);
    }

    public function registerForm(Request $request)
    {
        if ($this->getCurrentUserModel()) {
            return redirect('/account');
        }

        return $this->fetch('account/register', [
            'page_title' => '注册 - 永宁一地通',
            'current_nav' => 'register',
            'register_form' => $this->pullFormData('register', [
                'username' => '',
                'email' => '',
                'email_code' => '',
            ]),
        ]);
    }

    public function register(Request $request)
    {
        $username = trim((string) $request->post('username', ''));
        $email = trim((string) $request->post('email', ''));
        $emailCode = trim((string) $request->post('email_code', ''));
        $password = (string) $request->post('password', '');
        $confirmPassword = (string) $request->post('confirm_password', '');

        if (!$request->post('agreement_accepted')) {
            $this->flashRegisterForm($username, $email, $emailCode);
            $this->flashError('请先阅读并勾选用户协议。');

            return redirect('/account/register');
        }

        if ($username === '' || $email === '' || $password === '' || $emailCode === '') {
            $this->flashRegisterForm($username, $email, $emailCode);
            $this->flashError('请完整填写注册信息。');

            return redirect('/account/register');
        }

        if (!$this->isValidEmail($email)) {
            $this->flashRegisterForm($username, $email, $emailCode);
            $this->flashError('请输入正确的邮箱地址。');

            return redirect('/account/register');
        }

        if ($password !== $confirmPassword) {
            $this->flashRegisterForm($username, $email, $emailCode);
            $this->flashError('两次输入的密码不一致。');

            return redirect('/account/register');
        }

        if (mb_strlen($username) > 24) {
            $this->flashRegisterForm($username, $email, $emailCode);
            $this->flashError('用户名过长。');

            return redirect('/account/register');
        }

        if (mb_strlen($email) > 100) {
            $this->flashRegisterForm($username, $email, $emailCode);
            $this->flashError('邮箱长度超出限制。');

            return redirect('/account/register');
        }

        if (strlen($password) < 6) {
            $this->flashRegisterForm($username, $email, $emailCode);
            $this->flashError('密码至少需要 6 位。');

            return redirect('/account/register');
        }

        if (UsersModel::where('username', $username)->exists()) {
            $this->flashRegisterForm($username, $email, $emailCode);
            $this->flashError('该用户名已被使用。');

            return redirect('/account/register');
        }

        if (UsersModel::where('email', $email)->exists()) {
            $this->flashRegisterForm($username, $email, $emailCode);
            $this->flashError('该邮箱已被注册。');

            return redirect('/account/register');
        }

        if (!$this->verificationService()->verify($email, EmailVerificationService::SCENE_REGISTER, $emailCode)) {
            $this->flashRegisterForm($username, $email, $emailCode);
            $this->flashError('邮箱验证码无效或已过期。');

            return redirect('/account/register');
        }

        $user = UsersModel::create($this->accountService()->buildCreatePayload([
            'username' => $username,
            'nickname' => $username,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ], 3));
        $this->accountService()->refreshLoginInfo($user, $request->getRealIp(), 3);

        return $this->issueAuthCookie(redirect('/account'), (string) $user->id);
    }

    public function sendEmailCode(Request $request)
    {
        $email = trim((string) $request->post('email', ''));
        $scene = trim((string) $request->post('scene', EmailVerificationService::SCENE_REGISTER));

        if (!$this->isValidEmail($email)) {
            return $this->jsonError('请输入正确的邮箱地址。');
        }

        if (!in_array($scene, [EmailVerificationService::SCENE_LOGIN, EmailVerificationService::SCENE_REGISTER], true)) {
            return $this->jsonError('验证码场景不正确。');
        }

        if ($scene === EmailVerificationService::SCENE_LOGIN && !UsersModel::where('email', $email)->exists()) {
            return $this->jsonError('该邮箱尚未注册账号。');
        }

        if ($scene === EmailVerificationService::SCENE_REGISTER && UsersModel::where('email', $email)->exists()) {
            return $this->jsonError('该邮箱已被注册。');
        }

        try {
            $this->verificationService()->send($email, $scene, $request);
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
            if (str_contains($message, 'cURL error') || str_contains($message, 'Aliyun DirectMail')) {
                $message = '验证码发送失败，请稍后重试。';
            }

            return $this->jsonError($message);
        } catch (\Throwable $exception) {
            Log::error('Failed to send email verification code: ' . $exception->getMessage(), [
                'email' => $email,
                'scene' => $scene,
            ]);

            return $this->jsonError('验证码发送失败，请稍后重试。', 500);
        }

        return json([
            'code' => 200,
            'message' => '验证码已发送，请注意查收。',
        ]);
    }

    public function logout(Request $request)
    {
        return $this->clearAuthCookie(redirect('/'));
    }

    public function dashboard(Request $request)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $user = $this->getCurrentUserModel();

        return $this->renderAccountPage('account/dashboard', '个人中心 - 永宁一地通', 'dashboard', [
            'my_posts' => $this->getUserPostCards((string) $user->id),
            'my_likes' => $this->getUserLikedPosts((string) $user->id),
            'my_favorites' => $this->getUserFavoritePosts((string) $user->id),
            'my_comments' => array_slice($this->getUserComments((string) $user->id), 0, 6),
        ]);
    }

    public function profile(Request $request)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $user = $this->getCurrentUserModel();

        return $this->renderAccountPage('account/profile', '编辑资料 - 永宁一地通', 'profile', [
            'profile_form' => $this->pullFormData('profile', [
                'avatar' => (string) ($user->avatar ?: ''),
                'nickname' => (string) ($user->nickname ?: $user->username ?: ''),
                'email' => (string) ($user->email ?: ''),
                'phone' => (string) ($user->phone ?: ''),
                'introduction' => (string) ($user->introduction ?: ''),
            ]),
        ]);
    }

    public function comments(Request $request)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        return redirect('/account/profile');
    }

    public function favorites(Request $request)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        return redirect('/account/profile');
    }

    public function messages(Request $request)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $userId = (string) $this->currentUserId();
        $filterConfig = $this->resolveMessageFilter(trim((string) $request->get('filter', self::MESSAGE_FILTER_ALL)));
        $filterKey = (string) $filterConfig['key'];
        $page = max(1, (int) $request->get('page', 1));
        $pageSize = 10;

        $query = $this->buildMessageQuery($userId, $filterConfig['types']);
        $messageTotal = (int) $query->count();
        $messagePagination = $this->buildPagination(
            $page,
            $pageSize,
            $messageTotal,
            '/account/messages',
            ['filter' => $filterKey === self::MESSAGE_FILTER_ALL ? '' : $filterKey]
        );
        $messagePage = (int) $messagePagination['page'];

        $messageList = $query
            ->forPage($messagePage, $pageSize)
            ->get()
            ->map(fn ($message) => $this->formatMessageItem($message, $filterKey, $messagePage))
            ->all();

        $summary = $this->getMessageSummary($userId);

        return $this->fetch('account/messages', [
            'page_title' => '消息列表 - 永宁一地通',
            'current_nav' => 'account',
            'message_filters' => $this->buildMessageFilters($summary, $filterKey),
            'message_list' => $messageList,
            'message_total' => $messageTotal,
            'message_pagination' => $messagePagination,
            'current_message_filter' => $filterKey,
            'current_message_filter_label' => (string) $filterConfig['label'],
            'current_filter_unread_count' => $this->countUnreadMessages($userId, $filterConfig['types']),
        ]);
    }

    public function visitMessage(Request $request, string $id)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $userId = (string) $this->currentUserId();
        $fallback = trim((string) $request->get('redirect', ''));
        $message = $this->buildMessageQuery($userId)
            ->where('id', $id)
            ->first();

        if (!$message) {
            $this->flashError('消息不存在或已被删除。');

            return redirect($fallback !== '' ? $fallback : '/account/messages');
        }

        if ((int) ($message->is_read ?? 0) !== 1) {
            $message->is_read = 1;
            $message->save();
        }

        return redirect($this->resolveMessageTargetUrl($message, $fallback));
    }

    public function markAllMessagesRead(Request $request)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $userId = (string) $this->currentUserId();
        $filterConfig = $this->resolveMessageFilter(trim((string) $request->post('filter', self::MESSAGE_FILTER_ALL)));
        $page = max(1, (int) $request->post('page', 1));

        $this->buildMessageQuery($userId, $filterConfig['types'])
            ->where('is_read', 0)
            ->update(['is_read' => 1]);

        $this->flashNotice('当前分类消息已全部标为已读。');

        return redirect($this->buildUrl('/account/messages', [
            'filter' => $filterConfig['key'] === self::MESSAGE_FILTER_ALL ? '' : $filterConfig['key'],
            'page' => $page > 1 ? $page : '',
        ]));
    }

    public function activityDetail(Request $request, string $id)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $message = $this->buildMessageQuery((string) $this->currentUserId(), [MessageModel::TYPE_ACTIVITY])
            ->where('id', $id)
            ->first();

        if (!$message || !$message->activityMessage) {
            $this->flashError('活动消息不存在或已下线。');

            return redirect($this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_ACTIVITY]));
        }

        if ((int) ($message->is_read ?? 0) !== 1) {
            $message->update(['is_read' => 1]);
        }

        $activity = $message->activityMessage;
        if ((int) $activity->content_type === ActivityMessageModel::CONTENT_TYPE_URL && $activity->url) {
            return redirect((string) $activity->url);
        }

        $activityMeta = (new ActivityMessageService())->buildActivityMeta($activity);

        return $this->renderAccountPage('account/activity_detail', '活动消息 - 永宁一地通', 'messages', [
            'activity_detail' => [
                'title' => (string) $activity->title,
                // 详情页与消息列表统一走同一套封面归一化逻辑，避免一边能看一边坏链。
                'cover' => (string) ($activityMeta['cover'] ?? ''),
                'content' => (string) ($activity->content ?: ''),
                'created_at' => $this->formatDate($message->created_at),
                'back_url' => $this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_ACTIVITY]),
            ],
        ]);
    }

    public function saveProfile(Request $request)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $user = $this->getCurrentUserModel();
        $avatar = trim((string) $request->post('avatar', ''));
        $nickname = trim((string) $request->post('nickname', ''));
        $email = trim((string) $request->post('email', ''));
        $phone = trim((string) $request->post('phone', ''));
        $introduction = trim((string) $request->post('introduction', ''));
        $this->flashProfileForm($avatar, $nickname, $email, $phone, $introduction);

        if ($nickname === '') {
            $this->flashError('昵称不能为空。');

            return redirect('/account/profile');
        }

        if ($avatar !== '' && mb_strlen($avatar) > 255) {
            $this->flashError('头像地址超出限制。');

            return redirect('/account/profile');
        }

        if ($email !== '' && !$this->isValidEmail($email)) {
            $this->flashError('请输入正确的邮箱地址。');

            return redirect('/account/profile');
        }

        if (mb_strlen($email) > 100) {
            $this->flashError('邮箱长度超出限制。');

            return redirect('/account/profile');
        }

        if (mb_strlen($phone) > 20) {
            $this->flashError('手机号长度超出限制。');

            return redirect('/account/profile');
        }

        if ($email !== '' && UsersModel::where('email', $email)->where('id', '!=', $user->id)->exists()) {
            $this->flashError('该邮箱已被其他账号使用。');

            return redirect('/account/profile');
        }

        if ($phone !== '' && UsersModel::where('phone', $phone)->where('id', '!=', $user->id)->exists()) {
            $this->flashError('该手机号已被其他账号使用。');

            return redirect('/account/profile');
        }

        $user->update([
            'avatar' => $avatar !== '' ? $avatar : $user->avatar,
            'nickname' => $nickname,
            'email' => $email ?: null,
            'phone' => $phone ?: null,
            'introduction' => $introduction ?: null,
        ]);

        $this->flashNotice('资料已更新。');

        return redirect('/account/profile');
    }

    public function createPostForm(Request $request)
    {
        return redirect('/#post-composer');
    }

    public function createPost(Request $request)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $payload = $this->validatePostPayload($request);
        $redirectTo = $this->resolveCreatePostRedirect($request);

        if ($payload === null) {
            $this->flashHomePostForm($request);

            return redirect($redirectTo);
        }

        try {
            $post = (new PostService())->create((string) $this->currentUserId(), $payload);
        } catch (RuntimeException $exception) {
            $this->flashError($exception->getMessage());
            $this->flashHomePostForm($request);

            return redirect($redirectTo);
        }

        $this->flashNotice('帖子发布成功。');

        return redirect('/post/' . $post->id);
    }

    public function deletePost(Request $request, string $id)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $post = $this->findOwnedPost($id);
        if (!$post) {
            $this->flashError('帖子不存在或你没有操作权限。');

            return redirect('/account');
        }

        (new PostService())->delete($post);

        $this->flashNotice('帖子已删除。');

        return redirect('/account');
    }

    protected function getUserPostCards(string $userId, int $limit = 10): array
    {
        return PostModel::with(['user', 'poll.options'])
            ->where('user_id', $userId)
            ->where('moderation_status', 1)
            ->where('status', PostModel::STATUS_ON_SHELF)
            ->orderByDesc('is_top')
            ->orderByDesc('top_at')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(fn ($post) => $this->formatPostCard($post, true))
            ->all();
    }

    protected function findOwnedPost(string $id): ?PostModel
    {
        return PostModel::where('id', $id)
            ->where('user_id', $this->currentUserId())
            ->first();
    }

    protected function renderAccountPage(string $template, string $pageTitle, string $section, array $extra = [])
    {
        $user = $this->getCurrentUserModel();

        return $this->fetch($template, array_merge([
            'page_title' => $pageTitle,
            'current_nav' => 'account',
            'account_section' => $section,
            'profile_user' => $this->formatUser($user),
        ], $extra));
    }

    protected function buildMessageQuery(string $userId, array $types = [])
    {
        return MessageModel::with(['user.authTagItems', 'post.user.authTagItems', 'activityMessage'])
            ->where('to_user_id', $userId)
            ->where(function ($query) {
                $query->whereDoesntHave('post')
                    ->orWhereHas('post', static fn ($post) => $post->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF));
            })
            ->when(!empty($types), function ($query) use ($types) {
                $query->whereIn('type', $types);
            })
            ->orderByDesc('created_at');
    }

    protected function getMessageSummary(string $userId): array
    {
        $counts = MessageModel::where('to_user_id', $userId)
            ->where('is_read', 0)
            ->where(function ($query) {
                $query->whereDoesntHave('post')
                    ->orWhereHas('post', static fn ($post) => $post->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF));
            })
            ->selectRaw('type, COUNT(*) as count')
            ->groupBy('type')
            ->get()
            ->pluck('count', 'type')
            ->toArray();

        return [
            'total' => array_sum($counts),
            'like_count' => (int) ($counts[MessageModel::TYPE_LIKE] ?? 0),
            'favorite_count' => (int) ($counts[MessageModel::TYPE_FAVORITE] ?? 0),
            'comment_count' => (int) ($counts[MessageModel::TYPE_COMMENT] ?? 0),
            'follow_count' => (int) ($counts[MessageModel::TYPE_FOLLOW] ?? 0),
            'system_count' => (int) ($counts[MessageModel::TYPE_SYSTEM] ?? 0),
            'activity_count' => (int) ($counts[MessageModel::TYPE_ACTIVITY] ?? 0),
            'new_system' => MessageModel::with(['user', 'post'])
                ->where('to_user_id', $userId)
                ->where('type', MessageModel::TYPE_SYSTEM)
                ->orderByDesc('created_at')
                ->first(),
        ];
    }

    protected function buildMessageCategories(array $summary, string $currentFilter): array
    {
        return [
            [
                'key' => self::MESSAGE_FILTER_LIKE_AND_FAVORITE,
                'label' => '赞和收藏',
                'icon' => 'LF',
                'count' => (int) $summary['like_count'] + (int) $summary['favorite_count'],
                'hint' => '查看新的赞与收藏动态',
                'url' => $this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_LIKE_AND_FAVORITE]),
                'active' => $currentFilter === self::MESSAGE_FILTER_LIKE_AND_FAVORITE,
            ],
            [
                'key' => self::MESSAGE_FILTER_FOLLOW,
                'label' => '新增关注',
                'icon' => 'FW',
                'count' => (int) $summary['follow_count'],
                'hint' => '最近谁关注了你',
                'url' => $this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_FOLLOW]),
                'active' => $currentFilter === self::MESSAGE_FILTER_FOLLOW,
            ],
            [
                'key' => self::MESSAGE_FILTER_COMMENT,
                'label' => '评论回复',
                'icon' => 'CM',
                'count' => (int) $summary['comment_count'],
                'hint' => '快速回到帖子继续互动',
                'url' => $this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_COMMENT]),
                'active' => $currentFilter === self::MESSAGE_FILTER_COMMENT,
            ],
            [
                'key' => self::MESSAGE_FILTER_SYSTEM,
                'label' => '系统消息',
                'icon' => 'SY',
                'count' => (int) $summary['system_count'],
                'hint' => '平台通知和公告提醒',
                'url' => $this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_SYSTEM]),
                'active' => $currentFilter === self::MESSAGE_FILTER_SYSTEM,
            ],
            [
                'key' => self::MESSAGE_FILTER_ACTIVITY,
                'label' => '活动消息',
                'icon' => 'AC',
                'count' => (int) $summary['activity_count'],
                'hint' => '官方活动、运营通知与专题消息',
                'url' => $this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_ACTIVITY]),
                'active' => $currentFilter === self::MESSAGE_FILTER_ACTIVITY,
            ],
        ];
    }

    protected function buildMessageFilters(array $summary, string $currentFilter): array
    {
        return [
            [
                'key' => self::MESSAGE_FILTER_ALL,
                'label' => '全部',
                'count' => (int) $summary['total'],
                'url' => '/account/messages',
                'active' => $currentFilter === self::MESSAGE_FILTER_ALL,
            ],
            [
                'key' => self::MESSAGE_FILTER_LIKE_AND_FAVORITE,
                'label' => '赞和收藏',
                'count' => (int) $summary['like_count'] + (int) $summary['favorite_count'],
                'url' => $this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_LIKE_AND_FAVORITE]),
                'active' => $currentFilter === self::MESSAGE_FILTER_LIKE_AND_FAVORITE,
            ],
            [
                'key' => self::MESSAGE_FILTER_FOLLOW,
                'label' => '关注',
                'count' => (int) $summary['follow_count'],
                'url' => $this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_FOLLOW]),
                'active' => $currentFilter === self::MESSAGE_FILTER_FOLLOW,
            ],
            [
                'key' => self::MESSAGE_FILTER_COMMENT,
                'label' => '评论',
                'count' => (int) $summary['comment_count'],
                'url' => $this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_COMMENT]),
                'active' => $currentFilter === self::MESSAGE_FILTER_COMMENT,
            ],
            [
                'key' => self::MESSAGE_FILTER_SYSTEM,
                'label' => '系统',
                'count' => (int) $summary['system_count'],
                'url' => $this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_SYSTEM]),
                'active' => $currentFilter === self::MESSAGE_FILTER_SYSTEM,
            ],
            [
                'key' => self::MESSAGE_FILTER_ACTIVITY,
                'label' => '活动',
                'count' => (int) $summary['activity_count'],
                'url' => $this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_ACTIVITY]),
                'active' => $currentFilter === self::MESSAGE_FILTER_ACTIVITY,
            ],
        ];
    }

    protected function resolveMessageFilter(string $filter): array
    {
        return match ($filter) {
            self::MESSAGE_FILTER_LIKE_AND_FAVORITE => [
                'key' => self::MESSAGE_FILTER_LIKE_AND_FAVORITE,
                'label' => '赞和收藏',
                'desc' => '集中查看谁点赞、收藏了你的内容。',
                'types' => [MessageModel::TYPE_LIKE, MessageModel::TYPE_FAVORITE],
            ],
            self::MESSAGE_FILTER_FOLLOW => [
                'key' => self::MESSAGE_FILTER_FOLLOW,
                'label' => '新增关注',
                'desc' => '最近的关注动态都会汇总在这里。',
                'types' => [MessageModel::TYPE_FOLLOW],
            ],
            self::MESSAGE_FILTER_COMMENT => [
                'key' => self::MESSAGE_FILTER_COMMENT,
                'label' => '评论回复',
                'desc' => '快速找到回复你、评论你的新动态。',
                'types' => [MessageModel::TYPE_COMMENT],
            ],
            self::MESSAGE_FILTER_SYSTEM => [
                'key' => self::MESSAGE_FILTER_SYSTEM,
                'label' => '系统消息',
                'desc' => '平台通知、公告和重要提醒。',
                'types' => [MessageModel::TYPE_SYSTEM],
            ],
            self::MESSAGE_FILTER_ACTIVITY => [
                'key' => self::MESSAGE_FILTER_ACTIVITY,
                'label' => '活动消息',
                'desc' => '官方活动、运营专题与跳转通知。',
                'types' => [MessageModel::TYPE_ACTIVITY],
            ],
            default => [
                'key' => self::MESSAGE_FILTER_ALL,
                'label' => '全部消息',
                'desc' => '集中查看赞、收藏、评论、关注、系统通知和活动消息。',
                'types' => [],
            ],
        };
    }

    protected function countUnreadMessages(string $userId, array $types = []): int
    {
        return MessageModel::where('to_user_id', $userId)
            ->where('is_read', 0)
            ->when(!empty($types), function ($query) use ($types) {
                $query->whereIn('type', $types);
            })
            ->count();
    }

    protected function formatMessageItem($message, string $filterKey = self::MESSAGE_FILTER_ALL, int $page = 1): array
    {
        $sender = in_array((int) $message->type, [MessageModel::TYPE_SYSTEM, MessageModel::TYPE_ACTIVITY], true)
            ? [
                'id' => '',
                'nickname' => '系统通知',
                'avatar' => '',
                'profile_url' => $this->buildUrl('/account/messages', [
                    'filter' => (int) $message->type === MessageModel::TYPE_ACTIVITY
                        ? self::MESSAGE_FILTER_ACTIVITY
                        : self::MESSAGE_FILTER_SYSTEM,
                ]),
            ]
            : array_merge(
                $this->formatUser($message->user, true) ?: $this->formatUser(null),
                ['profile_url' => $message->user_id ? '/author/' . $message->user_id : '/account/messages']
            );

        $post = null;
        if ($message->post) {
            $postMedia = $this->normalizeMedia($message->post->media ?? []);
            $post = [
                'title' => trim((string) ($message->post->title ?: '')),
                'summary' => mb_strimwidth(trim((string) ($message->post->content ?: '')), 0, 80, '...'),
                'cover' => $postMedia[0] ?? '',
                'url' => '/post/' . $message->post->id,
            ];
        }

        $activity = null;
        if ((int) $message->type === MessageModel::TYPE_ACTIVITY && $message->activityMessage) {
            $activity = (new ActivityMessageService())->buildActivityMeta($message->activityMessage);
        }

        $parsedSystemContent = (int) $message->type === MessageModel::TYPE_SYSTEM
            ? MessageService::parseSystemContent((string) ($message->content ?? ''))
            : ['text' => trim((string) ($message->content ?? '')), 'post' => null];

        if (!$post && !empty($parsedSystemContent['post'])) {
            $post = $parsedSystemContent['post'];
        }

        [$headline, $actionText] = $this->resolveMessageHeadline((int) $message->type, $sender['nickname']);
        if ($activity) {
            $headline = $activity['title'] !== '' ? $activity['title'] : '活动消息';
            $actionText = (int) $activity['content_type'] === ActivityMessageModel::CONTENT_TYPE_URL ? '查看活动' : '查看详情';
        }
        $content = trim((string) ($parsedSystemContent['text'] ?? ''));
        if ($activity) {
            $content = trim((string) ($activity['summary'] ?: $content));
        }
        if ($content === '') {
            $content = $headline;
        }

        return [
            'id' => (string) $message->id,
            'headline' => $headline,
            'content' => mb_strimwidth($content, 0, 120, '...'),
            'type_text' => $this->resolveMessageTypeLabel((int) $message->type),
            'type' => (int) $message->type,
            'is_read' => (int) ($message->is_read ?? 0) === 1,
            'created_at' => $this->formatRelativeMessageTime($message->created_at),
            'created_at_full' => $this->formatDate($message->created_at),
            'sender' => $sender,
            'post' => $post,
            'activity' => $activity,
            'action_text' => $actionText,
            'action_url' => $this->buildUrl('/account/messages/' . $message->id . '/visit', [
                'redirect' => $this->buildUrl('/account/messages', [
                    'filter' => $filterKey === self::MESSAGE_FILTER_ALL ? '' : $filterKey,
                    'page' => $page > 1 ? $page : '',
                ]),
            ]),
        ];
    }

    protected function resolveMessageHeadline(int $type, string $senderName): array
    {
        return match ($type) {
            MessageModel::TYPE_LIKE => [$senderName . ' 赞了你的帖子', '查看帖子'],
            MessageModel::TYPE_FAVORITE => [$senderName . ' 收藏了你的帖子', '查看帖子'],
            MessageModel::TYPE_COMMENT => [$senderName . ' 回复了你', '查看回复'],
            MessageModel::TYPE_FOLLOW => [$senderName . ' 关注了你', '查看主页'],
            MessageModel::TYPE_SYSTEM => ['系统通知', '标记已读'],
            MessageModel::TYPE_ACTIVITY => ['活动消息', '查看详情'],
            default => [$senderName . ' 发来一条消息', '查看消息'],
        };
    }

    protected function resolveMessageTypeLabel(int $type): string
    {
        return match ($type) {
            MessageModel::TYPE_LIKE => '点赞',
            MessageModel::TYPE_FAVORITE => '收藏',
            MessageModel::TYPE_COMMENT => '评论',
            MessageModel::TYPE_FOLLOW => '关注',
            MessageModel::TYPE_SYSTEM => '系统',
            MessageModel::TYPE_ACTIVITY => '活动',
            default => '消息',
        };
    }

    protected function resolveMessageTargetUrl(MessageModel $message, string $fallback = ''): string
    {
        $fallback = $fallback !== '' ? $fallback : '/account/messages';

        if (in_array((int) $message->type, [
            MessageModel::TYPE_LIKE,
            MessageModel::TYPE_FAVORITE,
            MessageModel::TYPE_COMMENT,
        ], true) && $message->post_id) {
            return '/post/' . $message->post_id;
        }

        if ((int) $message->type === MessageModel::TYPE_FOLLOW && $message->user_id) {
            return '/author/' . $message->user_id;
        }

        if ((int) $message->type === MessageModel::TYPE_SYSTEM) {
            return $fallback !== '/account/messages'
                ? $fallback
                : $this->buildUrl('/account/messages', ['filter' => self::MESSAGE_FILTER_SYSTEM]);
        }

        if ((int) $message->type === MessageModel::TYPE_ACTIVITY && $message->activityMessage) {
            $activity = $message->activityMessage;
            if ((int) $activity->content_type === ActivityMessageModel::CONTENT_TYPE_URL && $activity->url) {
                return (string) $activity->url;
            }

            return '/account/activity/' . $message->id;
        }

        return $fallback;
    }

    protected function formatRelativeMessageTime($value): string
    {
        if (!$value) {
            return '暂无';
        }

        $timestamp = is_numeric($value) ? (int) $value : strtotime((string) $value);
        if (!$timestamp) {
            return '暂无';
        }

        $diff = time() - $timestamp;
        if ($diff < 60) {
            return '刚刚';
        }

        if ($diff < 3600) {
            return (string) floor($diff / 60) . ' 分钟前';
        }

        if ($diff < 86400) {
            return (string) floor($diff / 3600) . ' 小时前';
        }

        if ($diff < 86400 * 7) {
            return (string) floor($diff / 86400) . ' 天前';
        }

        return $this->formatDate($timestamp);
    }

    protected function validatePostPayload(Request $request): ?array
    {
        $title = trim((string) $request->post('title', ''));
        $categoryId = trim((string) $request->post('category_id', ''));
        $discussId = trim((string) $request->post('discuss_id', ''));
        $content = trim((string) $request->post('content', ''));
        $mediaRaw = trim((string) $request->post('media', ''));
        $pollEnabled = (string) $request->post('poll_enabled', '') === '1';

        if ($content === '') {
            $this->flashError('帖子正文不能为空。');

            return null;
        }

        if ($title !== '' && mb_strlen($title) > 20) {
            $this->flashError('标题过长。');

            return null;
        }

        if ($categoryId !== '' && !CategoryModel::where('id', $categoryId)->exists()) {
            $this->flashError('选择的分类无效。');

            return null;
        }

        if ($discussId !== '' && !DiscussModel::where('id', $discussId)->exists()) {
            $this->flashError('选择的话题无效。');

            return null;
        }

        $media = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $mediaRaw))));
        $poll = null;
        if ($pollEnabled) {
            $options = json_decode((string) $request->post('poll_options', '[]'), true);
            if (!is_array($options)) {
                $this->flashError('投票选项格式不正确。');

                return null;
            }

            $poll = [
                'question' => trim((string) $request->post('poll_question', '')),
                'options' => $options,
                'min_choices' => (int) $request->post('poll_min_choices', 1),
                'max_choices' => (int) $request->post('poll_max_choices', 1),
                'result_visibility' => (int) $request->post('poll_result_visibility', 2),
                'end_at' => trim((string) $request->post('poll_end_at', '')),
            ];
        }

        return [
            'category_id' => $categoryId !== '' ? $categoryId : null,
            'discuss_id' => $discussId !== '' ? $discussId : null,
            'title' => $title !== '' ? mb_strimwidth($title, 0, 20, '') : null,
            'content' => $content,
            'media' => empty($media) ? null : json_encode($media, JSON_UNESCAPED_UNICODE),
            'poll' => $poll,
        ];
    }

    protected function stringifyMedia($media): string
    {
        if (is_array($media)) {
            return implode(PHP_EOL, array_filter($media));
        }

        return (string) ($media ?: '');
    }

    protected function loginByEmailCode(Request $request)
    {
        $email = trim((string) $request->post('email', ''));
        $emailCode = trim((string) $request->post('email_code', ''));

        if (!$this->isValidEmail($email) || $emailCode === '') {
            $this->flashError('请输入邮箱和验证码。');

            return redirect('/account/login');
        }

        $user = UsersModel::where('email', $email)->first();
        if (!$user) {
            $this->flashError('该邮箱尚未绑定账号。');

            return redirect('/account/login');
        }

        if (!$this->verificationService()->verify($email, EmailVerificationService::SCENE_LOGIN, $emailCode)) {
            $this->flashError('邮箱验证码无效或已过期。');

            return redirect('/account/login');
        }

        try {
            $user = $this->accountService()->ensureCanLogin($user, '用户不存在');
            $this->accountService()->refreshLoginInfo($user, $request->getRealIp(), 3);
        } catch (\Throwable $exception) {
            $this->flashError($exception->getMessage());
            return redirect('/account/login');
        }

        return $this->issueAuthCookie(redirect('/account'), (string) $user->id);
    }

    protected function verificationService(): EmailVerificationService
    {
        return new EmailVerificationService();
    }

    protected function jsonError(string $message, int $status = 422)
    {
        return json([
            'code' => $status,
            'message' => $message,
        ])->withStatus($status);
    }

    protected function flashHomePostForm(Request $request): void
    {
        $this->flashFormData('home_post', [
            'title' => trim((string) $request->post('title', '')),
            'category_id' => trim((string) $request->post('category_id', '')),
            'discuss_id' => trim((string) $request->post('discuss_id', '')),
            'content' => trim((string) $request->post('content', '')),
            'media' => trim((string) $request->post('media', '')),
            'poll_enabled' => (string) $request->post('poll_enabled', '') === '1' ? '1' : '0',
            'poll_question' => trim((string) $request->post('poll_question', '')),
            'poll_options' => trim((string) $request->post('poll_options', '[]')),
            'poll_min_choices' => (int) $request->post('poll_min_choices', 1),
            'poll_max_choices' => (int) $request->post('poll_max_choices', 1),
            'poll_result_visibility' => (int) $request->post('poll_result_visibility', 2),
            'poll_end_at' => trim((string) $request->post('poll_end_at', '')),
        ]);
    }

    protected function resolveCreatePostRedirect(Request $request): string
    {
        $redirectTo = trim((string) $request->post('redirect_to', ''));

        return $redirectTo !== '' ? $redirectTo : '/#post-composer';
    }

    protected function flashRegisterForm(string $username, string $email, string $emailCode): void
    {
        $this->flashFormData('register', [
            'username' => $username,
            'email' => $email,
            'email_code' => $emailCode,
        ]);
    }

    protected function flashProfileForm(string $avatar, string $nickname, string $email, string $phone, string $introduction): void
    {
        $this->flashFormData('profile', [
            'avatar' => $avatar,
            'nickname' => $nickname,
            'email' => $email,
            'phone' => $phone,
            'introduction' => $introduction,
        ]);
    }

    protected function isValidEmail(string $email): bool
    {
        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    protected function accountService(): UserAccountService
    {
        return new UserAccountService();
    }

    protected function commentService(): CommentService
    {
        return new CommentService();
    }
}
