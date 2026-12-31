<?php

namespace app\web\controller;

use app\model\CategoryModel;
use app\model\DiscussModel;
use app\model\FavoritesModel;
use app\model\AgreementModel;
use app\model\LikesModel;
use app\model\MessageModel;
use app\model\PostModel;
use app\model\UsersModel;
use app\model\UserFollowModel;
use app\service\CommentService;
use app\service\ContentModerationService;
use app\service\MessageService;
use app\service\PostInteractionService;
use app\service\PollService;
use app\service\UserExperienceService;
use support\Db;
use support\Request;

class HomeController extends BaseFrontendController
{
    public function index(Request $request)
    {
        $page = max(1, (int) $request->get('page', 1));
        $keyword = trim((string) $request->get('keyword', ''));
        $sort = (string) $request->get('sort', 'recommended');
        $categoryId = trim((string) $request->get('category_id', ''));
        $pageSize = 10;
        $homePostForm = $this->pullFormData('home_post', [
            'title' => '',
            'category_id' => '',
            'discuss_id' => '',
            'content' => '',
            'media' => '',
            'poll_enabled' => '0',
            'poll_question' => '',
            'poll_options' => '[]',
            'poll_min_choices' => 1,
            'poll_max_choices' => 1,
            'poll_result_visibility' => 2,
            'poll_end_at' => '',
        ]);

        if (!in_array($sort, ['recommended', 'latest'], true)) {
            $sort = 'recommended';
        }

        if ($categoryId !== '' && !$this->findCategoryById($categoryId)) {
            $categoryId = '';
        }

        $query = $this->buildPostQuery($keyword, $categoryId);
        $total = (clone $query)->count();

        $posts = $this->applyHomeSort($query, $sort)
            ->offset(($page - 1) * $pageSize)
            ->limit($pageSize)
            ->get()
            ->map(fn ($post) => $this->formatPostCard($post))
            ->all();

        $pagination = $this->buildPagination($page, $pageSize, $total, '/', [
            'keyword' => $keyword,
            'sort' => $sort,
            'category_id' => $categoryId,
        ]);

        $baseQuery = array_filter([
            'keyword' => $keyword,
            'category_id' => $categoryId,
        ], fn ($value) => $value !== '');

        $categoryNavItems = array_map(function (array $category) use ($keyword, $sort) {
            $query = array_filter([
                'category_id' => $category['id'],
                'keyword' => $keyword,
                'sort' => $sort !== 'recommended' ? $sort : '',
            ], fn ($value) => $value !== '');

            $category['url'] = $this->buildUrl('/', $query);

            return $category;
        }, $this->getCategories());

        if ((int) $request->get('ajax', 0) === 1) {
            return json([
                'code' => 200,
                'result' => [
                    'posts' => $posts,
                    'pagination' => $pagination,
                ],
            ]);
        }

        return $this->fetch('home/index', [
            'page_title' => '永宁一地通 - 永宁自己的生活圈',
            'current_nav' => 'home',
            'hero_title' => '永宁一地通',
            'hero_desc' => '永宁自己的生活圈',
            'keyword' => $keyword,
            'current_sort' => $sort,
            'current_category_id' => $categoryId,
            'recommended_url' => $this->buildUrl('/', array_merge($baseQuery, ['sort' => 'recommended'])),
            'latest_url' => $this->buildUrl('/', array_merge($baseQuery, ['sort' => 'latest'])),
            'all_categories_url' => $this->buildUrl('/', array_filter([
                'keyword' => $keyword,
                'sort' => $sort !== 'recommended' ? $sort : '',
            ], fn ($value) => $value !== '')),
            'category_nav_items' => $categoryNavItems,
            'posts' => $posts,
            'stats' => $this->getSiteStats(),
            'pagination' => $pagination,
            'featured_links' => $this->getFeaturedLinks(),
            'active_users' => $this->getActiveUsers(),
            'hot_posts' => $this->getHotPosts(),
            'hot_topics' => $this->getHotTopics(),
            'topic_options' => $this->getTopicSelectionOptions(),
            'home_post_form' => $homePostForm,
            'home_post_media_items' => $this->normalizeMedia((string) ($homePostForm['media'] ?? '')),
        ]);
    }

    public function discuss(Request $request)
    {
        $page = max(1, (int) $request->get('page', 1));
        $keyword = trim((string) $request->get('keyword', ''));
        $pageSize = 10;
        $formDefaults = [
            'title' => '',
            'content' => '',
            'media' => '',
        ];
        $discussPublishForm = $this->pullFormData('discuss_publish', $formDefaults);

        $query = DiscussModel::with('user')
            ->where('moderation_status', 1)
            ->when($keyword !== '', function ($builder) use ($keyword) {
                $builder->where(function ($subQuery) use ($keyword) {
                    $subQuery->where('title', 'like', '%' . $keyword . '%')
                        ->orWhere('content', 'like', '%' . $keyword . '%');
                });
            });

        $total = (clone $query)->count();
        $topics = $query
            ->orderByDesc('created_at')
            ->offset(($page - 1) * $pageSize)
            ->limit($pageSize)
            ->get();

        $postCountMap = $this->getDiscussPostCountMap($topics->pluck('id')->all());
        $discussList = $topics
            ->map(fn ($topic) => $this->formatDiscussListItem($topic, $postCountMap))
            ->all();

        $pagination = $this->buildPagination($page, $pageSize, $total, '/discuss', [
            'keyword' => $keyword,
        ]);
        $shouldOpenDiscussModal = trim((string) ($discussPublishForm['title'] ?? '')) !== ''
            || trim((string) ($discussPublishForm['content'] ?? '')) !== ''
            || trim((string) ($discussPublishForm['media'] ?? '')) !== '';

        if ((int) $request->get('ajax', 0) === 1) {
            return json([
                'code' => 200,
                'result' => [
                    'list' => $discussList,
                    'pagination' => $pagination,
                ],
            ]);
        }

        return $this->fetch('home/discuss', [
            'page_title' => '话题广场 - 永宁一地通',
            'current_nav' => 'discuss',
            'keyword' => $keyword,
            'header_search_action' => '/discuss',
            'header_search_placeholder' => '搜索话题标题、内容',
            'discuss_list' => $discussList,
            'discuss_publish_form' => $discussPublishForm,
            'discuss_publish_media_items' => $this->normalizeMedia((string) ($discussPublishForm['media'] ?? '')),
            'pagination' => $pagination,
            'discuss_stats' => $this->getDiscussStats(),
            'should_open_discuss_modal' => $shouldOpenDiscussModal,
        ]);
    }

    public function createDiscuss(Request $request)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $payload = $this->validateDiscussPayload($request);
        if ($payload === null) {
            $this->flashDiscussForm($request);

            return redirect('/discuss');
        }

        try {
            $userId = (string) $this->currentUserId();
            $media = $payload['media'] ? (json_decode($payload['media'], true) ?: []) : [];
            $plan = (new ContentModerationService())->prepare(
                $userId,
                $payload['title'] . "\n" . $payload['content'],
                $media,
                3
            );
            $moderation = new ContentModerationService();
            $topic = new DiscussModel();
            $topic->fill($moderation->attributes($plan));
            $topic->user_id = $userId;
            $topic->title = $payload['title'];
            $topic->content = $payload['content'];
            $topic->media = $media;
            $topic->view_count = 0;
            $topic->post_count = 0;
            $topic->moderation_status = 0;
            $topic->save();
            $moderation->start('discuss', $topic, $plan);
        } catch (\Throwable $exception) {
            $this->flashError($exception->getMessage());
            $this->flashDiscussForm($request);

            return redirect('/discuss');
        }

        $this->flashNotice('话题发布成功。');

        return redirect('/discuss#topic-' . $topic->id);
    }

    public function category(Request $request, string $id)
    {
        $category = CategoryModel::find($id);

        if (!$category) {
            return response('分类不存在', 404);
        }

        return redirect($this->buildCategoryFilterUrl((string) $category->id, [
            'sort' => (string) $request->get('sort', 'recommended'),
            'keyword' => trim((string) $request->get('keyword', '')),
        ]));
    }

    public function post(Request $request, string $id)
    {
        $post = PostModel::with(['user.authTagItems', 'poll.options'])
            ->where('moderation_status', 1)
            ->where('status', PostModel::STATUS_ON_SHELF)
            ->find($id);
        if (!$post) {
            return response('帖子不存在', 404);
        }

        PostModel::where('id', $id)->increment('view_count');
        $post->view_count = (int) $post->view_count + 1;

        $currentUserId = $this->currentUserId();
        $category = $post->category_id ? CategoryModel::find($post->category_id) : null;

        $commentThreads = $this->commentService()->getPostCommentThreads($id, $currentUserId, 20);
        $comments = array_map(function (array $thread) {
            $item = $this->formatCommentItem($thread['comment'], $thread['replies']);
            $previewCount = count($item['replies']);
            $item['preview_reply_count'] = $previewCount;
            $item['remaining_reply_count'] = max((int) $item['reply_count'] - $previewCount, 0);
            $item['preview_reply_id'] = $item['replies'][0]['id'] ?? '';

            return $item;
        }, $commentThreads);

        $relatedPosts = PostModel::with(['user.authTagItems', 'poll.options'])
            ->where('moderation_status', 1)
            ->where('status', PostModel::STATUS_ON_SHELF)
            ->where('id', '<>', $id)
            ->when($post->category_id, function ($query) use ($post) {
                $query->where('category_id', $post->category_id);
            })
            ->orderByDesc('is_top')
            ->orderByDesc('top_at')
            ->orderByDesc('created_at')
            ->limit(4)
            ->get()
            ->map(fn ($item) => $this->formatPostCard($item, true))
            ->all();

        return $this->fetch('home/post', [
            'page_title' => ($post->title ?: '帖子详情') . ' - 永宁一地通',
            'current_nav' => 'post',
            'post' => $this->formatPostDetail($post, $category),
            'comments' => $comments,
            'related_posts' => $relatedPosts,
            'is_liked' => $currentUserId ? LikesModel::where('user_id', $currentUserId)->where('post_id', $id)->exists() : false,
            'is_favorited' => $currentUserId ? FavoritesModel::where('user_id', $currentUserId)->where('post_id', $id)->exists() : false,
            'can_reply' => (bool) $currentUserId,
            'can_manage_post' => $currentUserId && $currentUserId === (string) $post->user_id,
        ]);
    }

    public function author(Request $request, string $id)
    {
        $page = max(1, (int) $request->get('page', 1));
        $pageSize = 8;
        $user = UsersModel::find($id);

        if (!$user) {
            return response('作者不存在', 404);
        }

        $query = PostModel::with(['user.authTagItems', 'poll.options'])
            ->where('user_id', $id)
            ->where('moderation_status', 1)
            ->where('status', PostModel::STATUS_ON_SHELF);
        $total = (clone $query)->count();

        $posts = $query
            ->orderByDesc('is_top')
            ->orderByDesc('top_at')
            ->orderByDesc('created_at')
            ->offset(($page - 1) * $pageSize)
            ->limit($pageSize)
            ->get()
            ->map(fn ($post) => $this->formatPostCard($post))
            ->all();

        return $this->fetch('home/author', [
            'page_title' => ($user->nickname ?: $user->username ?: '作者') . ' - 永宁一地通',
            'current_nav' => 'author',
            'author' => $this->formatUser($user),
            'author_stats' => [
                'post_count' => PostModel::where('user_id', $id)->where('moderation_status', 1)
                    ->where('status', PostModel::STATUS_ON_SHELF)->count(),
                'follow_count' => UserFollowModel::where('user_id', $id)->count(),
                'fans_count' => UserFollowModel::where('follow_user_id', $id)->count(),
                'likes_count' => (int) ($user->post_thumb_count ?? 0),
            ],
            'posts' => $posts,
            'pagination' => $this->buildPagination($page, $pageSize, $total, '/author/' . $id),
        ]);
    }

    public function agreement(Request $request, string $id)
    {
        $agreement = AgreementModel::find($id);
        if (!$agreement) {
            return response('协议不存在', 404);
        }

        return $this->fetch('home/agreement', [
            'page_title' => (string) ($agreement->title ?: '用户协议') . ' - 永宁一地通',
            'current_nav' => 'agreement',
            'agreement' => [
                'id' => (string) $agreement->id,
                'title' => (string) ($agreement->title ?: '用户协议'),
                'content' => (string) ($agreement->content ?? ''),
                'updated_at' => $this->formatDate($agreement->updated_at ?: $agreement->created_at),
            ],
        ]);
    }

    public function toggleLike(Request $request, string $id)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $post = PostModel::where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF)->find($id);
        if (!$post) {
            $this->flashError('帖子不存在。');

            return redirect('/');
        }

        $this->togglePostCounter(
            LikesModel::class,
            'like_count',
            (string) $this->currentUserId(),
            $id,
            $post,
            '已取消点赞。',
            '点赞成功。'
        );

        return redirect('/post/' . $id);
    }

    public function toggleFavorite(Request $request, string $id)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $post = PostModel::where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF)->find($id);
        if (!$post) {
            $this->flashError('帖子不存在。');

            return redirect('/');
        }

        $this->togglePostCounter(
            FavoritesModel::class,
            'favorite_count',
            (string) $this->currentUserId(),
            $id,
            $post,
            '已取消收藏。',
            '收藏成功。'
        );

        return redirect('/post/' . $id);
    }

    public function vote(Request $request, string $id)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $post = PostModel::with('poll')->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF)->find($id);
        if (!$post || !$post->poll) {
            $this->flashError('投票不存在。');

            return redirect('/post/' . $id . '#poll');
        }

        $optionIds = $request->post('option_ids', []);
        if (!is_array($optionIds)) {
            $optionIds = [$optionIds];
        }

        try {
            (new PollService())->submitVote(
                (string) $post->poll->id,
                (string) $this->currentUserId(),
                $optionIds
            );
            $this->flashNotice('投票成功。');
        } catch (\RuntimeException $exception) {
            $this->flashError($exception->getMessage());
        }

        return redirect('/post/' . $id . '#poll');
    }

    public function publishComment(Request $request, string $id)
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }

        $post = PostModel::where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF)->find($id);
        if (!$post) {
            $this->flashError('帖子不存在。');

            return redirect('/');
        }

        $content = trim((string) $request->post('content', ''));
        if ($content === '') {
            $this->flashError('评论内容不能为空。');

            return redirect('/post/' . $id . '#comments');
        }

        try {
            $comment = $this->commentService()->createComment(
                (string) $this->currentUserId(),
                (string) $post->id,
                $content,
                (string) $request->post('parent_id', '0'),
                (string) $request->post('to_user_id', '')
            );
        } catch (\RuntimeException $exception) {
            $this->flashError($exception->getMessage());

            return redirect('/post/' . $id . '#comments');
        }

        $this->flashNotice('评论发布成功。');

        return redirect('/post/' . $id . '#comments');
    }

    public function toggleCommentLike(Request $request, string $postId, string $commentId)
    {
        $isAjax = $this->isAjaxRequest($request);

        if ($redirect = $this->requireLogin()) {
            if ($isAjax) {
                return json([
                    'code' => 401,
                    'message' => '请先登录。',
                    'result' => [
                        'login_url' => '/account/login',
                    ],
                ]);
            }

            return $redirect;
        }

        $post = PostModel::where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF)->find($postId);
        if (!$post) {
            $this->flashError('帖子不存在。');

            if ($isAjax) {
                return json([
                    'code' => 404,
                    'message' => '帖子不存在。',
                ]);
            }

            return redirect('/');
        }

        $result = $this->commentService()->toggleLike((string) $this->currentUserId(), $commentId);
        if (!$result['comment']) {
            $this->flashError('评论不存在。');

            if ($isAjax) {
                return json([
                    'code' => 404,
                    'message' => '评论不存在。',
                ]);
            }

            return redirect('/post/' . $postId . '#comments');
        }

        $comment = $result['comment'];
        if ($result['active']) {
            if ((string) $this->currentUserId() !== (string) $comment->user_id) {
                MessageService::sendMessage(
                    (string) $this->currentUserId(),
                    (string) $comment->user_id,
                    '赞了你的评论',
                    MessageModel::TYPE_LIKE,
                    (string) $comment->post_id
                );
            }

            $this->flashNotice('评论点赞成功。');
        } else {
            $this->flashNotice('已取消评论点赞。');
        }

        if ($isAjax) {
            return json([
                'code' => 200,
                'message' => $result['active'] ? '评论点赞成功。' : '已取消评论点赞。',
                'result' => [
                    'comment_id' => $commentId,
                    'is_liked' => (bool) $result['active'],
                    'like_count' => (int) ($comment->like_count ?? 0),
                ],
            ]);
        }

        return redirect('/post/' . $postId . '#comment-' . $commentId);
    }

    protected function isAjaxRequest(Request $request): bool
    {
        $requestedWith = strtolower((string) $request->header('x-requested-with', ''));
        $accept = strtolower((string) $request->header('accept', ''));

        return $requestedWith === 'xmlhttprequest' || strpos($accept, 'application/json') !== false;
    }

    protected function buildPostQuery(string $keyword = '', string $categoryId = '')
    {
        return PostModel::with(['user.authTagItems', 'discuss', 'poll.options'])
            ->where('moderation_status', 1)
            ->where('status', PostModel::STATUS_ON_SHELF)
            ->selectRaw('*, (case when (view_count + like_count * 3 + favorite_count * 2) >= 20 then 1 else 0 end) as is_featured')
            ->when($categoryId !== '', function ($query) use ($categoryId) {
                $query->where('category_id', $categoryId);
            })
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($subQuery) use ($keyword) {
                    $subQuery->where('title', 'like', '%' . $keyword . '%')
                        ->orWhere('content', 'like', '%' . $keyword . '%');
                });
            });
    }

    protected function applyHomeSort($query, string $sort)
    {
        return match ($sort) {
            'latest' => $query
                ->orderByDesc('is_top')
                ->orderByDesc('top_at')
                ->orderByDesc('created_at'),
            default => $query
                ->orderByDesc('is_top')
                ->orderByDesc('top_at')
                ->orderByRaw('DATE(created_at) DESC')
                ->orderByRaw('(view_count + like_count * 3 + favorite_count * 2 + comment_count * 4) DESC')
                ->orderByDesc('created_at'),
        };
    }

    protected function getFeaturedLinks(): array
    {
        return array_map(function ($link) {
            $url = (string) ($link->url ?: '#');

            return [
                'id' => (string) $link->id,
                'title' => $link->title ?: '推荐内容',
                'url' => $url,
                'cover_img' => $this->normalizeLinkCover($link->cover_img ?? ''),
                'type' => (int) ($link->type ?? 1),
                'is_external' => str_starts_with($url, 'http://') || str_starts_with($url, 'https://'),
            ];
        }, $this->getLinkModels());
    }

    protected function getHotPosts(): array
    {
        return PostModel::with(['user.authTagItems', 'poll.options'])
            ->where('moderation_status', 1)
            ->where('status', PostModel::STATUS_ON_SHELF)
            ->orderByDesc('is_top')
            ->orderByDesc('top_at')
            ->orderByDesc('view_count')
            ->orderByDesc('comment_count')
            ->orderByDesc('like_count')
            ->limit(6)
            ->get()
            ->map(fn ($post) => $this->formatPostCard($post, true))
            ->all();
    }

    protected function getHotTopics(): array
    {
        return $this->getTopicPreviewItems(6, true, 72);
    }

    protected function getDiscussStats(): array
    {
        $stats = Db::table('discuss')
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(view_count), 0) as views')
            ->where('moderation_status', 1)
            ->where('status', PostModel::STATUS_ON_SHELF)
            ->first();
        $posts = Db::table('post')
            ->whereNotNull('discuss_id')
            ->where('moderation_status', 1)
            ->where('status', PostModel::STATUS_ON_SHELF)
            ->count();

        return [
            'total' => (int) ($stats->total ?? 0),
            'views' => (int) ($stats->views ?? 0),
            'posts' => (int) $posts,
        ];
    }

    protected function getDiscussPostCountMap(array $topicIds): array
    {
        $topicIds = array_values(array_filter(array_map('strval', $topicIds)));
        if (empty($topicIds)) {
            return [];
        }

        return Db::table('post')
            ->selectRaw('discuss_id, COUNT(*) as total')
            ->whereIn('discuss_id', $topicIds)
            ->where('moderation_status', 1)
            ->where('status', PostModel::STATUS_ON_SHELF)
            ->groupBy('discuss_id')
            ->pluck('total', 'discuss_id')
            ->all();
    }

    protected function formatDiscussListItem($topic, array $postCountMap = []): array
    {
        $media = $this->normalizeMedia($topic->media ?? []);
        $content = trim((string) ($topic->content ?? ''));
        $user = $this->formatUser($topic->user, true) ?: [
            'avatar' => '',
            'nickname' => '匿名用户',
        ];

        return [
            'id' => (string) $topic->id,
            'title' => (string) ($topic->title ?: '未命名话题'),
            'content' => $content,
            'summary' => $content !== '' ? mb_strimwidth($content, 0, 120, '...') : '欢迎参与讨论，分享你的见解。',
            'media' => $media,
            'cover' => $media[0] ?? '',
            'view_count' => (int) ($topic->view_count ?? 0),
            'post_count' => (int) ($postCountMap[(string) $topic->id] ?? $topic->post_count ?? 0),
            'created_at' => $this->formatDate($topic->created_at),
            'created_at_relative' => $this->formatRelativeCommentTime($topic->created_at),
            'user' => $user,
        ];
    }

    protected function getTopicSelectionOptions(): array
    {
        return array_map(function (array $topic) {
            return [
                'id' => $topic['id'],
                'title' => $topic['title'],
                'summary' => $topic['summary'],
                'view_count' => $topic['view_count'],
                'user' => [
                    'avatar' => $topic['user']['avatar'],
                    'nickname' => $topic['user']['nickname'],
                ],
            ];
        }, $this->getTopicPreviewItems(60, false, 60));
    }

    protected function getTopicPreviewItems(int $limit, bool $includeDate, int $summaryLimit): array
    {
        return DiscussModel::with('user')
            ->where('moderation_status', 1)
            ->orderByDesc('view_count')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(function ($topic) use ($includeDate, $summaryLimit) {
                return $this->formatTopicPreview($topic, $includeDate, $summaryLimit);
            })
            ->all();
    }

    protected function formatTopicPreview($topic, bool $includeDate, int $summaryLimit): array
    {
        $content = trim((string) ($topic->content ?? ''));
        $user = $this->formatUser($topic->user, true) ?: [
            'avatar' => '',
            'nickname' => '匿名用户',
        ];

        $item = [
            'id' => (string) $topic->id,
            'title' => (string) ($topic->title ?: '未命名话题'),
            'summary' => $content !== '' ? mb_strimwidth($content, 0, $summaryLimit, '...') : '欢迎参与讨论，分享你的见解。',
            'view_count' => (int) ($topic->view_count ?? 0),
            'user' => $user,
        ];

        if ($includeDate) {
            $item['created_at'] = $this->formatDate($topic->created_at);
        }

        return $item;
    }

    protected function validateDiscussPayload(Request $request): ?array
    {
        $title = trim((string) $request->post('title', ''));
        $content = trim((string) $request->post('content', ''));
        $mediaRaw = trim((string) $request->post('media', ''));

        if ($title === '') {
            $this->flashError('请输入话题标题。');

            return null;
        }

        if (mb_strlen($title) < 6 || mb_strlen($title) > 30) {
            $this->flashError('话题标题需控制在 6 到 30 个字之间。');

            return null;
        }

        if ($content === '') {
            $this->flashError('请输入话题内容。');

            return null;
        }

        $media = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $mediaRaw))));
        if (count($media) > 9) {
            $this->flashError('最多只能上传 9 张图片。');

            return null;
        }

        return [
            'title' => $title,
            'content' => $content,
            'media' => empty($media) ? null : json_encode($media, JSON_UNESCAPED_UNICODE),
        ];
    }

    protected function flashDiscussForm(Request $request): void
    {
        $this->flashFormData('discuss_publish', [
            'title' => trim((string) $request->post('title', '')),
            'content' => trim((string) $request->post('content', '')),
            'media' => trim((string) $request->post('media', '')),
        ]);
    }

    protected function getActiveUsers(): array
    {
        $postScores = Db::table('post')
            ->selectRaw('user_id, COUNT(*) as post_total')
            ->groupBy('user_id')
            ->pluck('post_total', 'user_id')
            ->all();

        $commentScores = Db::table('comments')
            ->selectRaw('user_id, COUNT(*) as comment_total')
            ->groupBy('user_id')
            ->pluck('comment_total', 'user_id')
            ->all();

        $activity = [];
        foreach ($postScores as $userId => $count) {
            $activity[(string) $userId] = ((int) $count) * 3;
        }

        foreach ($commentScores as $userId => $count) {
            $activity[(string) $userId] = (int) ($activity[(string) $userId] ?? 0) + (int) $count;
        }

        arsort($activity);
        $userIds = array_slice(array_keys($activity), 0, 6);
        if (empty($userIds)) {
            return [];
        }

        $users = UsersModel::whereIn('id', $userIds)->get()->keyBy('id');
        $items = [];

        foreach ($userIds as $userId) {
            $user = $users[$userId] ?? null;
            if (!$user) {
                continue;
            }

            $items[] = array_merge($this->formatUser($user), [
                'activity_score' => (int) ($activity[$userId] ?? 0),
                'profile_url' => '/author/' . $userId,
            ]);
        }

        return $items;
    }

    protected function normalizeLinkCover(?string $cover): string
    {
        $cover = trim((string) $cover);

        return $cover === '' ? '' : $this->buildMediaUrl($cover, false);
    }

    protected function togglePostCounter(
        string $modelClass,
        string $counterField,
        string $userId,
        string $postId,
        PostModel $post,
        string $removeMessage,
        string $createMessage
    ): void {
        $experienceScene = match ($modelClass) {
            LikesModel::class => UserExperienceService::SCENE_RECEIVE_POST_LIKE,
            FavoritesModel::class => UserExperienceService::SCENE_RECEIVE_POST_FAVORITE,
            default => null,
        };
        $result = (new PostInteractionService())->toggle(
            $modelClass,
            $counterField,
            $userId,
            $postId,
            $experienceScene
        );
        if (!$result['post']) {
            $this->flashError('帖子不存在。');

            return;
        }

        if (!$result['active']) {
            $this->flashNotice($removeMessage);

            return;
        }

        $post = $result['post'];

        if ($modelClass === LikesModel::class) {
            MessageService::sendMessage(
                $userId,
                (string) $post->user_id,
                '赞了你的帖子',
                MessageModel::TYPE_LIKE,
                $postId
            );
        }

        if ($modelClass === FavoritesModel::class) {
            MessageService::sendMessage(
                $userId,
                (string) $post->user_id,
                '收藏了你的帖子',
                MessageModel::TYPE_FAVORITE,
                $postId
            );
        }

        $this->flashNotice($createMessage);
    }

    private function commentService(): CommentService
    {
        return new CommentService();
    }
}
