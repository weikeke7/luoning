<?php

/**
 * 作者：云喵软件开发工作室
 * 官网：https://www.meoyun.com
 */

namespace app\api\controller;

use app\model\PostModel;
use app\model\FavoritesModel;
use app\model\LikesModel;
use app\model\MessageModel;
use app\service\MessageService;
use app\service\PollService;
use app\service\PostContentService;
use app\service\PostInteractionService;
use app\service\PostService;
use app\service\UserExperienceService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use support\Request;
use support\Response;
use RuntimeException;

class Post extends BaseApi
{
    protected $dataModel = PostModel::class;
    protected array $with  = ['user.authTagItems', 'discuss:id,title', 'poll.options'];
    protected array $allowSearch = ['category_id','user_id','discuss_id'];
    private ?PostContentService $postContentService = null;

    protected function buildBaseQuery(): mixed
    {
        return parent::buildBaseQuery()->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF);
    }

    public function getListByPage(Request $request): mixed
    {
        $pageSize = max(1, min(self::MAX_PAGE_SIZE, (int)$request->input('pageSize', self::DEFAULT_PAGE_SIZE)));
        $queryForm = $request->input('queryForm', []);
        $viewerId = $this->getUserId(false) ?: null;

        $query = $this->buildBaseQuery();
        $this->handleSearchConditions($query, $queryForm);

        $paginate = $this->applyPostOrder($query)->paginate($pageSize);
        $this->appendContentHtmlToPaginatedPosts($paginate, null, $viewerId);

        return $this->dataByPage($paginate);
    }

    //发布帖子
    public function publish(Request $request): Response
    {
        $userId = $this->getUserId();

        try {
            $params = v::input($request->all(), [
                'title' => v::nullable(v::stringType())->length(0,20)->setName("标题"),
                'category_id' => v::nullable(v::stringType())->setName('类目'),
                'discuss_id' => v::nullable(v::stringType())->setName('话题'),
                'content' => v::notEmpty()->setName('内容'),
                'media' => v::arrayType()->setName("媒体"),
                'media_tags' => v::optional(v::arrayType())->setName('图片标签'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }
        $params['poll'] = $request->input('poll');

        try {
            $post = (new PostService())->create($userId, $params);

            return $this->success($this->buildPostDetailPayload($post, $userId));
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    //获取当前用户收藏的帖子列表
    public function favorites(Request $request): Response
    {
        $userId = $this->getUserId();

        $list = FavoritesModel::where('user_id', $userId)
            ->whereHas('post', fn ($query) => $query->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF))
            ->orderBy('created_at', 'desc')
            ->with(["post.user.authTagItems", "post.poll.options", "user.authTagItems"])
            ->paginate(self::DEFAULT_PAGE_SIZE);
        $this->appendContentHtmlToPaginatedPosts($list, 'post', $userId);

        return $this->dataByPage($list);
    }

    //获取当前用户点赞的帖子列表
    public function likes(Request $request): Response
    {
        $userId = $this->getUserId();

        $list = LikesModel::where('user_id', $userId)
            ->whereHas('post', fn ($query) => $query->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF))
            ->orderBy('created_at', 'desc')
            ->with(["post.user.authTagItems", "post.poll.options", "user.authTagItems"])
            ->paginate(self::DEFAULT_PAGE_SIZE);
        $this->appendContentHtmlToPaginatedPosts($list, 'post', $userId);

        return $this->dataByPage($list);
    }

    //获取当前用户发布的帖子列表
    public function currentUser(Request $request): Response
    {
        $userId = $this->getUserId();

        $list = $this->applyPostOrder(
            PostModel::where('user_id', $userId)->where('status', PostModel::STATUS_ON_SHELF)
                ->with(["user.authTagItems", "discuss:id,title", "poll.options"])
        )->paginate(self::DEFAULT_PAGE_SIZE);
        $this->appendContentHtmlToPaginatedPosts($list, null, $userId);

        return $this->dataByPage($list);
    }

    //通过用户ID获取用户收藏的帖子列表
    public function favoritesByUserId(Request $request): Response
    {
        $viewerId = $this->getUserId();
        try {
            $params = v::input($request->get(), [
                'user_id' => v::notEmpty()->setName('用户ID')
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $params['user_id'];
        if ((string) $userId !== (string) $viewerId) {
            return $this->fail('只能查看自己的收藏', 403);
        }

        $list = FavoritesModel::where('user_id', $userId)
            ->whereHas('post', fn ($query) => $query->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF))
            ->orderBy('created_at', 'desc')
            ->with(["post.user.authTagItems", "post.poll.options", "user.authTagItems"])
            ->paginate(self::DEFAULT_PAGE_SIZE);
        $this->appendContentHtmlToPaginatedPosts($list, 'post', $userId);

        return $this->dataByPage($list);
    }

    //通过用户ID获取用户点赞的帖子列表
    public function likesByUserId(Request $request): Response
    {
        $viewerId = $this->getUserId();
        try {
            $params = v::input($request->get(), [
                'user_id' => v::notEmpty()->setName('用户ID')
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $params['user_id'];
        if ((string) $userId !== (string) $viewerId) {
            return $this->fail('只能查看自己的点赞', 403);
        }

        $list = LikesModel::where('user_id', $userId)
            ->whereHas('post', fn ($query) => $query->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF))
            ->orderBy('created_at', 'desc')
            ->with(["post.user.authTagItems", "post.poll.options"])
            ->paginate(self::DEFAULT_PAGE_SIZE);
        $this->appendContentHtmlToPaginatedPosts($list, 'post', $userId);

        return $this->dataByPage($list);
    }

    //点赞帖子
    public function like(Request $request): Response
    {
        try {
            $params = v::input($request->all(), [
                'post_id' => v::stringType()->notEmpty()->setName("帖子ID")
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $this->getUserId();
        $postId = $params['post_id'];

        // 检查帖子是否存在
        $post = PostModel::where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF)->find($postId);
        if (!$post) {
            return $this->fail('帖子不存在');
        }

        // 检查是否已经点赞
        $result = $this->interactionService()->toggle(
            LikesModel::class,
            'like_count',
            $userId,
            $postId,
            UserExperienceService::SCENE_RECEIVE_POST_LIKE
        );
        if (!$result['post']) {
            return $this->fail('帖子不存在');
        }

        $post = $result['post'];

        // 只有首次点赞才发送通知，避免重复取消/重试造成噪音消息。
        if ($result['active']) {
            MessageService::sendMessage(
                $userId,
                $post->user_id,
                '赞了你的帖子',
                MessageModel::TYPE_LIKE,
                $postId
            );
        }

        return $this->success([
            'is_liked' => (bool) $result['active'],
            'like_count' => (int) $post->like_count
        ], $result['active'] ? '点赞成功' : '取消点赞成功');
    }

    //收藏帖子
    public function favorite(Request $request): Response
    {
        try {
            $params = v::input($request->all(), [
                'post_id' => v::stringType()->notEmpty()->setName("帖子ID")
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $this->getUserId();
        $postId = $params['post_id'];

        // 检查帖子是否存在
        $post = PostModel::where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF)->find($postId);
        if (!$post) {
            return $this->fail('帖子不存在');
        }

        // 检查是否已经收藏
        $result = $this->interactionService()->toggle(
            FavoritesModel::class,
            'favorite_count',
            $userId,
            $postId,
            UserExperienceService::SCENE_RECEIVE_POST_FAVORITE
        );
        if (!$result['post']) {
            return $this->fail('帖子不存在');
        }

        $post = $result['post'];

        if ($result['active']) {
            MessageService::sendMessage(
                $userId,
                $post->user_id,
                '收藏了你的帖子',
                MessageModel::TYPE_FAVORITE,
                $postId
            );
        }

        return $this->success([
            'is_favorited' => (bool) $result['active'],
            'favorite_count' => (int) $post->favorite_count
        ], $result['active'] ? '收藏成功' : '取消收藏成功');
    }

    //获取帖子详情
    public function getInfo(Request $request): Response
    {
        try {
            $params = v::input($request->all(), [
                'id' => v::stringType()->notEmpty()->setName("ID")
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $userId = $this->getUserId(false);
            $postId = $params["id"];

            // 获取帖子基本信息
            $query = parent::buildBaseQuery()->where('status', PostModel::STATUS_ON_SHELF)->where(function ($query) use ($userId) {
                $query->where('moderation_status', 1);
                if ($userId) {
                    $query->orWhere('user_id', $userId);
                }
            });
            $post = $query->where('id', $postId)->firstOrFail();

            // 如果用户已登录，检查当前用户是否点赞和收藏了这个帖子
            if ($userId) {
                $isLiked = LikesModel::where('user_id', $userId)->where('post_id', $postId)->exists();
                $isFavorited = FavoritesModel::where('user_id', $userId)->where('post_id', $postId)->exists();

                $post->is_liked = $isLiked;
                $post->is_favorited = $isFavorited;
            } else {
                // 未登录用户默认为未点赞和未收藏
                $post->is_liked = false;
                $post->is_favorited = false;
            }

            if ((int) $post->moderation_status === 1 && (int) $post->status === PostModel::STATUS_ON_SHELF) {
                $post->increment('view_count');
            }

            return $this->success($this->buildPostDetailPayload($post, $userId ?: null));
        } catch (\Exception $e) {
            return $this->fail("获取数据失败: {$e->getMessage()}", 400);
        }
    }

    public function wechatCheckImg(Request $request)
    {
        try {
            $params = v::input($request->all(), [
                'post_id' => v::notEmpty()->setName("ID")
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $this->getUserId();
        $post = PostModel::find($params['post_id']);
        if (!$post || (string) $post->user_id !== $userId) {
            return $this->fail('帖子不存在或无权操作');
        }

        // 兼容旧客户端；发布服务已统一提交审核，禁止这里重复创建旧版任务。
        return $this->success();
    }

    protected function applyPostOrder($query)
    {
        return $query
            ->orderByDesc('is_top')
            ->orderByDesc('top_at')
            ->orderBy('created_at', 'desc');
    }

    protected function interactionService(): PostInteractionService
    {
        return new PostInteractionService();
    }

    private function appendContentHtmlToPaginatedPosts($paginate, ?string $relation = null, ?string $viewerId = null): void
    {
        $items = $paginate->getCollection()->map(function ($item) use ($relation) {
            if ($relation !== null) {
                $related = $item->{$relation} ?? null;
                if ($related instanceof PostModel) {
                    $this->appendContentHtml($related);
                }

                return $item;
            }

            if ($item instanceof PostModel) {
                $this->appendContentHtml($item);
            }

            return $item;
        });
        $this->interactionService()->annotateViewerState($items, $viewerId, $relation);
        $paginate->setCollection($items);
    }

    private function appendContentHtml(?PostModel $post): ?PostModel
    {
        if ($post) {
            $post->setAttribute('content_html', $this->postContent()->render((string) ($post->content ?? '')));
            if ($post->relationLoaded('poll')) {
                $post->setAttribute('poll_preview', $this->pollService()->preview($post->poll));
                $post->unsetRelation('poll');
            }
        }

        return $post;
    }

    private function buildPostDetailPayload(PostModel $post, ?string $viewerUserId): array
    {
        $poll = $post->relationLoaded('poll') ? $post->poll : null;
        $post->setAttribute('content_html', $this->postContent()->render((string) ($post->content ?? '')));
        $payload = $post->toArray();
        $payload['poll'] = $this->pollService()->format($poll, $viewerUserId);

        return $payload;
    }

    private function pollService(): PollService
    {
        return new PollService();
    }

    private function postContent(): PostContentService
    {
        if ($this->postContentService === null) {
            $this->postContentService = new PostContentService();
        }

        return $this->postContentService;
    }

}
