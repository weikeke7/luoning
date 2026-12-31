<?php

namespace app\api\controller;

use app\model\MessageModel;
use app\model\UsersModel;
use app\service\CommentService;
use app\service\MessageService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use support\Request;

class Comments extends BaseApi
{
    public function publish(Request $request)
    {
        $userId = $this->getUserId();
        UsersModel::checkUser($userId);

        try {
            $params = v::input($request->post(), [
                'to_user_id' => v::optional(v::stringType())->setName('回复用户ID'),
                'parent_id' => v::nullable(v::stringType())->setName('父级ID'),
                'post_id' => v::notEmpty()->stringType()->setName('帖子ID'),
                'content' => v::notEmpty()->setName('内容'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $comment = $this->commentService()->createComment(
                $userId,
                $params['post_id'],
                (string) $params['content'],
                (string) ($params['parent_id'] ?? '0'),
                $params['to_user_id'] ?? null
            );
        } catch (\RuntimeException $exception) {
            return $this->fail($exception->getMessage());
        }

        return $this->success($comment);
    }

    public function getParentComments(Request $request)
    {
        try {
            $params = v::input($request->get(), [
                'post_id' => v::notEmpty()->stringType()->setName('帖子ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $viewerUserId = $this->getUserId(false);
        $paginate = $this->commentService()->getParentComments(
            $params['post_id'],
            $viewerUserId ? (string) $viewerUserId : null,
            self::DEFAULT_PAGE_SIZE
        );

        return $this->dataByPage($paginate);
    }

    public function getChildComments(Request $request)
    {
        try {
            $params = v::input($request->get(), [
                'parent_id' => v::notEmpty()->stringType()->setName('根评论ID'),
                'exclude_comment_id' => v::optional(v::stringType())->setName('排除评论ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $viewerUserId = $this->getUserId(false);
        $paginate = $this->commentService()->getThreadReplies(
            $params['parent_id'],
            $viewerUserId ? (string) $viewerUserId : null,
            self::DEFAULT_PAGE_SIZE,
            $params['exclude_comment_id'] ?? null
        );

        return $this->dataByPage($paginate);
    }

    public function like(Request $request)
    {
        return $this->toggleLike($request);
    }

    public function toggleLike(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'comment_id' => v::notEmpty()->stringType()->setName('评论ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $this->getUserId();
        $result = $this->commentService()->toggleLike($userId, $params['comment_id']);
        if (!$result['comment']) {
            return $this->fail('评论不存在');
        }

        $comment = $result['comment'];
        if ($result['active'] && $userId !== (string) $comment->user_id) {
            MessageService::sendMessage(
                $userId,
                (string) $comment->user_id,
                '赞了你的评论',
                MessageModel::TYPE_LIKE,
                (string) $comment->post_id
            );
        }

        return $this->success([
            'is_liked' => $result['active'],
            'like_count' => (int) ($comment->like_count ?? 0),
        ], $result['active'] ? '点赞成功' : '取消点赞成功');
    }

    private function commentService(): CommentService
    {
        return new CommentService();
    }
}
