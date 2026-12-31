<?php

namespace app\adminapi\controller;

use app\model\CommentsModel;
use app\service\CommentService;
use app\service\ContentModerationService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class Comment extends BaseAdminApi
{
    protected $dataModel = CommentsModel::class;
    protected array $with = ['user', 'post', 'to_user'];
    protected array $allowSearch = ['content', 'user_id', 'post_id', 'parent_id', 'root_id', 'to_user_id', 'moderation_status', 'status', 'created_at'];
    protected array $searchConfig = [
        'content' => ['type' => 'like'],
        'created_at' => ['type' => 'date_range'],
    ];

    public function getCommentDetail(Request $request)
    {
        try {
            $params = v::input($request->get(), [
                'id' => v::stringType()->notEmpty()->setName('评论ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $comment = CommentsModel::with(['user', 'post', 'to_user'])->find($params['id']);
        if (!$comment) {
            return $this->fail('评论不存在');
        }

        return $this->success($comment, '获取评论详情成功');
    }

    public function createComment(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'content' => v::stringType()->notEmpty()->length(1, 255)->setName('评论内容'),
                'user_id' => v::stringType()->notEmpty()->setName('用户ID'),
                'post_id' => v::stringType()->notEmpty()->setName('帖子ID'),
                'parent_id' => v::optional(v::stringType()->notEmpty())->setName('父评论ID'),
                'to_user_id' => v::optional(v::stringType()->notEmpty())->setName('回复用户ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $comment = $this->commentService()->createComment(
                $params['user_id'],
                $params['post_id'],
                $params['content'],
                (string) ($params['parent_id'] ?? '0'),
                $params['to_user_id'] ?? null
            );
        } catch (\RuntimeException $exception) {
            return $this->fail($exception->getMessage());
        }

        return $this->success($comment, '创建评论成功');
    }

    public function updateComment(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('评论ID'),
                'content' => v::stringType()->notEmpty()->length(1, 255)->setName('评论内容'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $comment = CommentsModel::find($params['id']);
        if (!$comment) {
            return $this->fail('评论不存在');
        }

        $comment->content = $params['content'];
        $comment->updated_at = date('Y-m-d H:i:s');
        $comment->save();

        return $this->success($comment, '更新评论成功');
    }

    public function deleteComment(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('评论ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $deletedCount = $this->commentService()->deleteComments([$params['id']]);
        if ($deletedCount === 0) {
            return $this->fail('评论不存在');
        }

        return $this->success(['deleted_count' => $deletedCount], '删除评论成功');
    }

    public function batchDeleteComments(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'ids' => v::arrayType()->notEmpty()->each(v::stringType()->notEmpty())->setName('评论ID列表'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $deletedCount = $this->commentService()->deleteComments($params['ids']);
        if ($deletedCount === 0) {
            return $this->fail('未找到要删除的评论');
        }

        return $this->success(['deleted_count' => $deletedCount], '批量删除成功');
    }

    public function updateCommentStatus(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('评论ID'),
                'status' => v::intVal()->in([0, 1])->setName('状态'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $comment = $this->commentService()->setStatus($params['id'], (int) $params['status']);
        if (!$comment) {
            return $this->fail('评论不存在');
        }

        return $this->success($comment, (int) $params['status'] === 1 ? '上架成功' : '下架成功');
    }

    public function auditContent(Request $request)
    {
        $id = trim((string) $request->post('id', ''));
        $approve = $request->post('approve'); $reason = trim((string) $request->post('reason', ''));
        if ($id === '' || !in_array($approve, [true, false, 0, 1, '0', '1'], true)) return $this->fail('参数无效');
        if (!$approve && $reason === '') return $this->fail('驳回必须填写原因');
        try { return $this->success((new ContentModerationService())->review('comment', $id, (bool) $approve, $reason, (string) $request->admin_id), $approve ? '审核通过' : '已驳回'); }
        catch (\Throwable $e) { return $this->fail($e->getMessage()); }
    }

    private function commentService(): CommentService
    {
        return new CommentService();
    }
}
