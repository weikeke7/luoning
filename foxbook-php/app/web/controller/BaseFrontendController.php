<?php

namespace app\web\controller;

use app\model\CommentsModel;
use app\model\FavoritesModel;
use app\model\LikesModel;
use app\model\PostModel;
use app\model\UsersModel;
use app\service\FileService;
use app\service\FrontendPageDataService;
use app\service\PostContentService;
use app\service\PollService;
use app\service\RequestAuthService;
use think\Template;

class BaseFrontendController
{
    protected const TERMINAL_PC = 'pc';

    protected Template $view;
    protected string $terminal;

    protected bool $currentUserResolved = false;
    protected ?UsersModel $currentUser = null;
    protected ?RequestAuthService $requestAuthService = null;
    protected ?FrontendPageDataService $frontendPageDataService = null;

    public function __construct()
    {
        $this->terminal = $this->resolveTerminal();
        $this->view = new Template([
            'view_path' => app_path() . '/web/view/' . $this->terminal . '/',
            'cache_path' => runtime_path() . '/views/' . $this->terminal . '/',
            'view_suffix' => 'html',
        ]);
    }

    protected function fetch(string $template, array $vars = [])
    {
        $vars = array_merge($this->commonData($template), $vars);
        $vars['page_title'] = $this->normalizePageTitle((string) ($vars['page_title'] ?? ''));

        ob_start();
        $this->view->fetch($template, $vars);
        $content = ob_get_clean();

        return response($content);
    }

    protected function commonData(string $template = ''): array
    {
        $session = request()->session();
        $currentUser = $this->getCurrentUserModel();
        $assetCssFiles = $this->resolveAssetCssFiles($template);
        $siteConfig = $this->getSiteConfig();

        return [
            'terminal' => $this->terminal,
            'is_pc' => $this->terminal === self::TERMINAL_PC,
            'is_h5' => false,
            'asset_css' => $assetCssFiles[0] ?? $this->resolveAssetCss(),
            'asset_css_files' => $assetCssFiles,
            'site_config' => $siteConfig,
            'site_record_number' => $siteConfig['icp'],
            'categories' => $this->getCategories(),
            'friend_links' => $this->getLinks(),
            'site_stats' => $this->getSiteStats(),
            'web_top_nav_items' => $this->getWebTopNavItems(),
            'current_user' => $this->formatUser($currentUser, true),
            'unread_message_count' => $this->pageData()->getUnreadMessageCount($currentUser),
            'latest_agreement' => $this->getLatestAgreement(),
            'keyword' => '',
            'header_search_action' => '/',
            'header_search_placeholder' => '搜索帖子、技术关键词',
            'flash_notice' => $session->pull('web_notice'),
            'flash_error' => $session->pull('web_error'),
        ];
    }

    protected function getCurrentUserModel(): ?UsersModel
    {
        if (!$this->currentUserResolved) {
            $this->currentUser = $this->authContext()->resolveWebUser(request());
            $this->currentUserResolved = true;
        }

        return $this->currentUser;
    }

    protected function currentUserId(): ?string
    {
        $user = $this->getCurrentUserModel();

        return $user ? (string) $user->id : null;
    }

    protected function requireLogin()
    {
        if ($this->getCurrentUserModel()) {
            return null;
        }

        $this->flashError('请先登录。');

        return redirect('/account/login');
    }

    protected function flashNotice(string $message): void
    {
        request()->session()->set('web_notice', $message);
    }

    protected function flashError(string $message): void
    {
        request()->session()->set('web_error', $message);
    }

    protected function flashFormData(string $key, array $data): void
    {
        request()->session()->set('web_form_' . $key, $data);
    }

    protected function pullFormData(string $key, array $defaults = []): array
    {
        $data = request()->session()->pull('web_form_' . $key, []);

        return array_merge($defaults, is_array($data) ? $data : []);
    }

    protected function formatPostCard($post, bool $compact = false): array
    {
        $mediaList = $this->normalizeMedia($post->media ?? []);
        $cover = $mediaList[0] ?? '';
        $summary = $this->postContent()->buildSummary((string) $post->content, $compact ? 72 : 120);
        $category = $this->findCategoryById($post->category_id);
        $discuss = $post->discuss ?? null;

        return [
            'id' => (string) $post->id,
            'title' => trim((string) ($post->title ?: '')),
            'summary' => $summary,
            'cover' => $cover,
            'media' => $mediaList,
            'url' => '/post/' . $post->id,
            'created_at' => $this->formatDate($post->created_at),
            'is_top' => (int) ($post->is_top ?? 0),
            'like_count' => (int) $post->like_count,
            'favorite_count' => (int) $post->favorite_count,
            'view_count' => (int) $post->view_count,
            'comment_count' => (int) $post->comment_count,
            'category_id' => $post->category_id ? (string) $post->category_id : '',
            'category' => $category ? [
                'id' => (string) $category['id'],
                'name' => $category['name'],
                'url' => $category['url'],
            ] : null,
            'discuss_id' => $post->discuss_id ? (string) $post->discuss_id : '',
            'discuss' => $discuss ? [
                'id' => (string) $discuss->id,
                'title' => trim((string) ($discuss->title ?: '未命名话题')),
                'url' => '/discuss#topic-' . $discuss->id,
            ] : null,
            'poll_preview' => $this->normalizePollImages((new PollService())->preview($post->poll)),
            'author' => $this->formatUser($post->user),
        ];
    }

    protected function formatPostDetail($post, $category): array
    {
        $title = trim((string) ($post->title ?: ''));
        $contentHtml = $this->postContent()->render((string) ($post->content ?? ''));

        return [
            'id' => (string) $post->id,
            'title' => $title,
            'content' => (string) ($post->content ?? ''),
            'content_html' => $this->stripLeadingDuplicateTitleParagraph($contentHtml, $title),
            'media' => $this->normalizeMedia($post->media ?? []),
            'created_at' => $this->formatDate($post->created_at),
            'is_top' => (int) ($post->is_top ?? 0),
            'like_count' => (int) $post->like_count,
            'favorite_count' => (int) $post->favorite_count,
            'view_count' => (int) $post->view_count,
            'comment_count' => (int) $post->comment_count,
            'poll' => $this->normalizePollImages((new PollService())->format($post->poll, $this->currentUserId())),
            'author' => $this->formatUser($post->user),
            'category' => $category ? [
                'id' => (string) $category->id,
                'name' => (string) $category->name,
                'url' => $this->buildCategoryFilterUrl((string) $category->id),
            ] : null,
        ];
    }

    protected function stripLeadingDuplicateTitleParagraph(string $contentHtml, string $title): string
    {
        $trimmedTitle = trim($title);
        if ($trimmedTitle === '' || !preg_match('/^\s*<p>\s*(?:<strong>)?\s*(.*?)\s*(?:<\/strong>)?\s*<\/p>/isu', $contentHtml, $matches)) {
            return $contentHtml;
        }

        $leadText = html_entity_decode(strip_tags((string) ($matches[1] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!$this->isDuplicateTitleLead($leadText, $trimmedTitle)) {
            return $contentHtml;
        }

        return ltrim(substr($contentHtml, strlen($matches[0])));
    }

    protected function isDuplicateTitleLead(string $leadText, string $title): bool
    {
        $normalizedLead = $this->normalizeTitleLead($leadText);
        $normalizedTitle = $this->normalizeTitleLead($title);

        if ($normalizedLead === '' || $normalizedTitle === '') {
            return false;
        }

        if ($normalizedLead === $normalizedTitle) {
            return true;
        }

        if (!str_starts_with($normalizedLead, $normalizedTitle)) {
            return false;
        }

        $suffix = mb_substr($normalizedLead, mb_strlen($normalizedTitle));
        return $suffix !== '' && preg_match('/^(啦|呀|啊|哦|吧|呢|哇)+$/u', $suffix) === 1;
    }

    protected function normalizeTitleLead(string $value): string
    {
        $normalized = html_entity_decode(strip_tags(trim($value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return (string) preg_replace('/[\p{Z}\p{P}\p{S}]+/u', '', $normalized);
    }

    protected function formatUser($user, bool $allowNull = false): ?array
    {
        if (!$user) {
            return $allowNull ? null : [
                'id' => '',
                'nickname' => '匿名用户',
                'avatar' => '',
                'introduction' => '这个用户还没有填写个人简介。',
                'username' => '',
                'email' => '',
                'phone' => '',
            ];
        }

        $avatar = trim((string) ($user->avatar ?: ''));
        if ($avatar !== '' && !str_starts_with($avatar, 'http') && !str_starts_with($avatar, '/')) {
            $avatar = '/' . ltrim($avatar, '/');
        }

        return [
            'id' => (string) $user->id,
            'nickname' => $user->nickname ?: $user->username ?: '永宁一地通用户',
            'avatar' => $avatar,
            'introduction' => $user->introduction ?: '这个用户还没有填写个人简介。',
            'username' => (string) ($user->username ?: ''),
            'email' => (string) ($user->email ?: ''),
            'phone' => (string) ($user->phone ?: ''),
            'sn' => (string) ($user->sn ?: ''),
            'post_count' => (int) ($user->post_count ?? 0),
            'follow_count' => (int) ($user->follow_count ?? 0),
            'fans_count' => (int) ($user->fans_count ?? 0),
            'auth_tags' => $user->auth_tags ?? [],
        ];
    }

    protected function normalizeMedia($media): array
    {
        if (is_string($media) && $media !== '') {
            $decoded = json_decode($media, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $media = $decoded;
            } else {
                $media = preg_split('/[\r\n,]+/', $media);
            }
        }

        if (!is_array($media)) {
            return [];
        }

        return array_values(array_filter(array_map(function ($item) {
            if (!is_string($item) || trim($item) === '') {
                return null;
            }

            return $this->buildMediaUrl(trim($item));
        }, $media)));
    }

    protected function buildMediaUrl(string $path, bool $compress = true): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $fullUrl = FileService::getFileUrl($path);
        if (!$compress || str_contains($fullUrl, '?')) {
            return $fullUrl;
        }

        return $fullUrl . '?x-oss-process=image/resize,w_500,m_lfit';
    }

    protected function formatDate($value): string
    {
        if (!$value) {
            return '暂无';
        }

        if (is_numeric($value)) {
            return date('Y-m-d H:i', (int) $value);
        }

        return date('Y-m-d H:i', strtotime((string) $value));
    }

    protected function formatRelativeCommentTime($value): string
    {
        if (!$value) {
            return '刚刚';
        }

        $timestamp = is_numeric($value) ? (int) $value : strtotime((string) $value);
        if (!$timestamp) {
            return '刚刚';
        }

        $diff = time() - $timestamp;
        if ($diff <= 0) {
            return '刚刚';
        }

        if ($diff < 3600) {
            return (string) max(1, (int) floor($diff / 60)) . '分钟前';
        }

        if ($diff < 86400) {
            return (string) floor($diff / 3600) . '小时前';
        }

        if ($diff < 2592000) {
            return (string) floor($diff / 86400) . '天前';
        }

        if ($diff < 31104000) {
            return (string) floor($diff / 2592000) . '个月前';
        }

        return (string) floor($diff / 31104000) . '年前';
    }

    protected function formatCommentItem($comment, array $replies = []): array
    {
        if (empty($replies) && isset($comment->replies)) {
            $replies = is_iterable($comment->replies) ? iterator_to_array($comment->replies) : [];
        }

        $replyItems = [];
        foreach ($replies as $reply) {
            $replyItems[] = [
                'id' => (string) $reply->id,
                'content' => nl2br(htmlspecialchars((string) $reply->content, ENT_QUOTES, 'UTF-8')),
                'raw_content' => (string) $reply->content,
                'created_at' => $this->formatRelativeCommentTime($reply->created_at),
                'user' => $this->formatUser($reply->user),
                'to_user' => $this->formatUser($reply->to_user, true),
                'post_id' => (string) $reply->post_id,
                'parent_id' => (string) ($reply->parent_id ?? '0'),
                'root_id' => (string) ($reply->root_id ?? '0'),
                'like_count' => (int) ($reply->like_count ?? 0),
                'is_liked' => (bool) ($reply->is_liked ?? false),
            ];
        }

        return [
            'id' => (string) $comment->id,
            'content' => nl2br(htmlspecialchars((string) $comment->content, ENT_QUOTES, 'UTF-8')),
            'raw_content' => (string) $comment->content,
            'created_at' => $this->formatRelativeCommentTime($comment->created_at),
            'user' => $this->formatUser($comment->user),
            'to_user' => $this->formatUser($comment->to_user, true),
            'post_id' => (string) $comment->post_id,
            'parent_id' => (string) ($comment->parent_id ?? '0'),
            'root_id' => (string) ($comment->root_id ?? '0'),
            'like_count' => (int) ($comment->like_count ?? 0),
            'reply_count' => (int) ($comment->reply_count ?? 0),
            'is_liked' => (bool) ($comment->is_liked ?? false),
            'replies' => $replyItems,
        ];
    }

    protected function getCategories(): array
    {
        return array_map(function (array $category) {
            $category['url'] = $this->buildCategoryFilterUrl((string) $category['id']);

            return $category;
        }, $this->pageData()->getCategories());
    }

    protected function normalizePollImages(?array $poll): ?array
    {
        if (!$poll || empty($poll['options']) || !is_array($poll['options'])) {
            return $poll;
        }

        foreach ($poll['options'] as &$option) {
            if (!empty($option['image'])) {
                $option['image'] = $this->buildMediaUrl((string) $option['image'], false);
            }
        }
        unset($option);

        return $poll;
    }

    protected function findCategoryById($categoryId): ?array
    {
        if (!$categoryId) {
            return null;
        }

        $category = $this->pageData()->findCategoryById((string) $categoryId);
        if ($category === null) {
            return null;
        }

        $category['url'] = $this->buildCategoryFilterUrl((string) $category['id']);

        return $category;
    }

    protected function getLinks(): array
    {
        return $this->pageData()->getLinks();
    }

    protected function getLinkModels(): array
    {
        return $this->pageData()->getLinkModels();
    }

    protected function getLatestAgreement(): ?array
    {
        return $this->pageData()->getLatestAgreement();
    }

    protected function getSiteStats(): array
    {
        return $this->pageData()->getSiteStats();
    }

    protected function getSiteConfig(): array
    {
        return $this->pageData()->getSiteConfig();
    }

    protected function getWebTopNavItems(): array
    {
        return $this->pageData()->getWebTopNavItems();
    }

    protected function buildPageTitle(string $subject = ''): string
    {
        $siteTitle = $this->getSiteConfig()['title'];
        $subject = trim($subject);

        return $subject === '' ? $siteTitle : $subject . ' - ' . $siteTitle;
    }

    protected function buildHomePageTitle(): string
    {
        $site = $this->getSiteConfig();

        return trim((string) $site['subtitle']) !== ''
            ? $site['title'] . ' - ' . $site['subtitle']
            : $site['title'];
    }

    protected function normalizePageTitle(string $pageTitle): string
    {
        $pageTitle = trim($pageTitle);
        if ($pageTitle === '' || $pageTitle === '永宁一地通') {
            return $this->getSiteConfig()['title'];
        }

        if ($pageTitle === '永宁一地通 - 永宁自己的生活圈') {
            return $this->buildHomePageTitle();
        }

        return str_replace(
            [' - 永宁一地通', '永宁一地通 - '],
            [' - ' . $this->getSiteConfig()['title'], $this->getSiteConfig()['title'] . ' - '],
            $pageTitle
        );
    }

    protected function getUserFavoritePosts(string $userId, int $limit = 10): array
    {
        return FavoritesModel::with(['post', 'post.user', 'post.poll.options'])
            ->where('user_id', $userId)
            ->whereHas('post', static fn ($post) => $post->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF))
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(function ($favorite) {
                return $favorite->post ? $this->formatPostCard($favorite->post, true) : null;
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function getUserLikedPosts(string $userId, int $limit = 10): array
    {
        return LikesModel::with(['post', 'post.user', 'post.poll.options'])
            ->where('user_id', $userId)
            ->whereHas('post', static fn ($post) => $post->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF))
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(function ($like) {
                return $like->post ? $this->formatPostCard($like->post, true) : null;
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function getUserComments(string $userId, int $limit = 20): array
    {
        return CommentsModel::with(['post.user', 'post.poll.options', 'to_user', 'user'])
            ->where('user_id', $userId)
            ->where('moderation_status', 1)
            ->where('status', CommentsModel::STATUS_ON_SHELF)
            ->whereHas('post', static fn ($post) => $post->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF))
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(function ($comment) {
                $item = $this->formatCommentItem($comment);
                $item['post'] = $comment->post ? $this->formatPostCard($comment->post, true) : null;

                return $item;
            })
            ->all();
    }

    protected function buildPagination(int $page, int $pageSize, int $total, string $basePath, array $query = []): array
    {
        $lastPage = max(1, (int) ceil($total / $pageSize));
        $page = min($page, $lastPage);
        $pages = [];

        for ($i = max(1, $page - 2); $i <= min($lastPage, $page + 2); $i++) {
            $pages[] = [
                'number' => $i,
                'url' => $this->buildUrl($basePath, array_merge($query, ['page' => $i])),
                'active' => $i === $page,
            ];
        }

        return [
            'total' => $total,
            'page' => $page,
            'last_page' => $lastPage,
            'pages' => $pages,
            'has_prev' => $page > 1,
            'has_next' => $page < $lastPage,
            'prev_url' => $this->buildUrl($basePath, array_merge($query, ['page' => max(1, $page - 1)])),
            'next_url' => $this->buildUrl($basePath, array_merge($query, ['page' => min($lastPage, $page + 1)])),
        ];
    }

    protected function buildUrl(string $path, array $query = []): string
    {
        $query = array_filter($query, fn ($value) => $value !== '' && $value !== null);

        return empty($query) ? $path : $path . '?' . http_build_query($query);
    }

    protected function buildCategoryFilterUrl(string $categoryId, array $query = []): string
    {
        return $this->buildUrl('/', array_merge($query, ['category_id' => $categoryId]));
    }

    protected function issueAuthCookie($response, string $userId)
    {
        return $this->authContext()->issueWebAuthCookie($response, $userId);
    }

    protected function clearAuthCookie($response)
    {
        return $this->authContext()->clearWebAuthCookie($response);
    }

    protected function authContext(): RequestAuthService
    {
        if ($this->requestAuthService === null) {
            $this->requestAuthService = new RequestAuthService();
        }

        return $this->requestAuthService;
    }

    protected function pageData(): FrontendPageDataService
    {
        if ($this->frontendPageDataService === null) {
            $this->frontendPageDataService = new FrontendPageDataService();
        }

        return $this->frontendPageDataService;
    }

    protected function resolveTerminal(): string
    {
        return self::TERMINAL_PC;
    }

    protected function resolveAssetCss(): string
    {
        return '/web/assets/site.css';
    }

    protected function resolveAssetCssFiles(string $template = ''): array
    {
        // 统一由公共样式打底，再按模板追加页面样式，避免所有页面共享一个超大 CSS。
        $assets = [$this->resolveAssetCss()];
        $pageAssetMap = [
            'home/index' => ['/web/assets/pages/home.css'],
            'home/discuss' => ['/web/assets/pages/discuss.css'],
            'home/post' => ['/web/assets/pages/post.css'],
            'home/author' => ['/web/assets/pages/account.css', '/web/assets/pages/author.css'],
            'home/agreement' => ['/web/assets/pages/agreement.css'],
            'account/login' => ['/web/assets/pages/auth.css'],
            'account/register' => ['/web/assets/pages/auth.css'],
            'account/dashboard' => ['/web/assets/pages/account.css'],
            'account/profile' => ['/web/assets/pages/account.css'],
            'account/comments' => ['/web/assets/pages/account.css'],
            'account/favorites' => ['/web/assets/pages/account.css'],
            'account/messages' => ['/web/assets/pages/account.css', '/web/assets/pages/message.css'],
            'account/activity_detail' => ['/web/assets/pages/account.css', '/web/assets/pages/activity-message.css'],
        ];

        if (isset($pageAssetMap[$template])) {
            $assets = array_merge($assets, $pageAssetMap[$template]);
        }

        return array_values(array_unique($assets));
    }

    protected function postContent(): PostContentService
    {
        return new PostContentService();
    }
}
