<?php

namespace app\adminapi\controller;

use app\model\PostModel;
use app\service\PollService;
use app\service\PostService;
use app\service\ContentModerationService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use support\Db;
use Webman\Http\Request;

class Post extends BaseAdminApi
{
    protected $dataModel = PostModel::class;
    protected array $with = ['user.authTagItems', 'poll.options'];
    protected array $allowSearch = ['title', 'content', 'user_id', 'is_top', 'moderation_status', 'status', 'created_at'];
    protected array $searchConfig = [
        'title' => ['type' => 'like'],
        'content' => ['type' => 'like'],
        'created_at' => ['type' => 'date_range'],
    ];

    public function getListByPage(Request $request): mixed
    {
        $pageSize = max(1, min(self::MAX_PAGE_SIZE, (int) $request->input('pageSize', self::DEFAULT_PAGE_SIZE)));
        $queryForm = $request->input('queryForm', []);

        $query = $this->buildBaseQuery();
        $this->handleSearchConditions($query, $queryForm);

        $paginate = $query
            ->orderByDesc('is_top')
            ->orderByDesc('top_at')
            ->orderBy('created_at', 'desc')
            ->paginate($pageSize);

        return $this->dataByPage($paginate);
    }

    /**
     * 获取帖子详情
     */
    public function getPostDetail(Request $request)
    {
        try {
            $params = v::input($request->get(), [
                'id' => v::stringType()->notEmpty()->setName('帖子ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $post = PostModel::with(['user:id,nickname,avatar', 'poll.options'])
            ->find($params['id']);

        if (!$post) {
            return $this->fail('帖子不存在');
        }

        $result = $post->toArray();
        $result['poll'] = (new PollService())->format($post->poll, null, true);

        return $this->success($result, '获取成功');
    }

    public function setTop(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('帖子ID'),
                'is_top' => v::intVal()->in([0, 1])->setName('置顶状态'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $post = PostModel::find($params['id']);
        if (!$post) {
            return $this->fail('帖子不存在');
        }
        if ((int) $params['is_top'] === 1 && (int) $post->status !== PostModel::STATUS_ON_SHELF) {
            return $this->fail('请先上架帖子再置顶');
        }

        $isTop = (int) $params['is_top'];
        $post->update([
            'is_top' => $isTop,
            'top_at' => $isTop === 1 ? date('Y-m-d H:i:s') : null,
        ]);

        return $this->success($post->fresh(), $isTop === 1 ? '置顶成功' : '已取消置顶');
    }

    public function setStatus(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('帖子ID'),
                'status' => v::intVal()->in([0, 1])->setName('帖子状态'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $post = PostModel::find($params['id']);
        if (!$post) {
            return $this->fail('帖子不存在');
        }

        try {
            $result = (new PostService())->setStatus($post, (int) $params['status']);
            return $this->success($result, (int) $params['status'] === 1 ? '上架成功' : '下架成功');
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function auditContent(Request $request)
    {
        $id = trim((string) $request->post('id', ''));
        $approve = $request->post('approve');
        $reason = trim((string) $request->post('reason', ''));
        if ($id === '' || !in_array($approve, [true, false, 0, 1, '0', '1'], true)) return $this->fail('参数无效');
        if (!$approve && $reason === '') return $this->fail('驳回必须填写原因');
        try {
            $result = (new ContentModerationService())->review('post', $id, (bool) $approve, $reason, (string) $request->admin_id);
            return $this->success($result, $approve ? '审核通过' : '已驳回');
        } catch (\Throwable $e) { return $this->fail($e->getMessage()); }
    }

    /**
     * 删除帖子
     */
    public function deletePost(Request $request)
    {
        $id = $request->post('id');
        if (empty($id)) {
            return $this->fail('帖子ID不能为空');
        }

        $post = PostModel::find($id);
        if (!$post) {
            return $this->fail('帖子不存在');
        }

        try {
            (new PostService())->delete($post, true);

            return $this->success('删除成功');
        } catch (\Exception $e) {
            return $this->fail('删除失败：' . $e->getMessage());
        }
    }

    /**
     * 批量删除帖子
     */
    public function batchDeletePosts(Request $request)
    {
        $ids = $request->post('ids');
        if (empty($ids) || !is_array($ids)) {
            return $this->fail('请选择要删除的帖子');
        }

        try {
            $postIds = array_values(array_unique(array_filter(array_map(
                static fn ($id) => trim((string) $id),
                $ids
            ))));

            if (empty($postIds)) {
                return $this->fail('请选择要删除的帖子');
            }

            $posts = PostModel::whereIn('id', $postIds)->get();
            if ($posts->isEmpty()) {
                return $this->fail('帖子不存在');
            }

            $postService = new PostService();
            Db::transaction(function () use ($posts, $postService) {
                foreach ($posts as $post) {
                    $postService->delete($post, true);
                }
            });

            return $this->success('批量删除成功');
        } catch (\Exception $e) {
            return $this->fail('批量删除失败：' . $e->getMessage());
        }
    }

}
