<?php

namespace app\service;

use app\model\CommentLikesModel;
use app\model\CommentsModel;
use app\model\PostModel;
use app\model\UsersModel;
use RuntimeException;
use support\Db;

class CommentService
{
    public function createComment(
        string $userId,
        string $postId,
        string $content,
        string $parentId = '0',
        ?string $toUserId = null
    ): CommentsModel {
        if (trim($content) === '') {
            throw new RuntimeException('评论内容不能为空');
        }
        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $content, [], 2);
        $content = trim(mb_strimwidth($content, 0, 255, ''));

        $parentId = trim($parentId) !== '' ? trim($parentId) : '0';
        $targetUserId = trim((string) $toUserId);

        $comment = Db::transaction(function () use ($userId, $postId, $content, $parentId, $targetUserId, $moderation, $plan) {
            $post = PostModel::where('id', $postId)->lockForUpdate()->first();
            if (!$post || (int) $post->moderation_status !== 1
                || (int) $post->status !== PostModel::STATUS_ON_SHELF) {
                throw new RuntimeException('帖子不存在或尚未通过审核');
            }

            $rootId = '0';
            $parentComment = null;
            if ($parentId !== '0') {
                $snapshot = CommentsModel::where('id', $parentId)->first();
                if (!$snapshot || (string) $snapshot->post_id !== (string) $post->id) {
                    throw new RuntimeException('父评论不存在或不属于当前帖子');
                }

                $rootId = (string) ($snapshot->root_id !== '0' ? $snapshot->root_id : $snapshot->id);
                $rootComment = CommentsModel::where('id', $rootId)->lockForUpdate()->first();
                if (!$rootComment || (int) $rootComment->moderation_status !== 1
                    || (int) $rootComment->status !== CommentsModel::STATUS_ON_SHELF
                    || (string) $rootComment->post_id !== $postId) {
                    throw new RuntimeException('根评论不存在或尚未通过审核');
                }
                $parentComment = CommentsModel::where('id', $parentId)->lockForUpdate()->first();
                if (!$parentComment || (int) $parentComment->moderation_status !== 1
                    || (int) $parentComment->status !== CommentsModel::STATUS_ON_SHELF
                    || !$this->sameCommentPosition($snapshot, $parentComment)) {
                    throw new RuntimeException('父评论已变化，请刷新后重试');
                }
            }

            $resolvedToUserId = $targetUserId !== ''
                ? $targetUserId
                : ($parentComment ? (string) $parentComment->user_id : (string) $post->user_id);

            if (!UsersModel::where('id', $resolvedToUserId)->exists()) {
                throw new RuntimeException('回复目标用户不存在');
            }

            $comment = CommentsModel::create(array_merge($moderation->attributes($plan), [
                'parent_id' => $parentId,
                'root_id' => $rootId,
                'user_id' => $userId,
                'to_user_id' => $resolvedToUserId,
                'post_id' => (string) $post->id,
                'content' => $content,
                'like_count' => 0,
                'reply_count' => 0,
                'moderation_status' => 0,
                'status' => CommentsModel::STATUS_ON_SHELF,
            ]));

            return $comment;
        });
        $moderation->start('comment', $comment, $plan);

        return $comment->refresh()->load(['user', 'to_user', 'post']);
    }

    public function toggleLike(string $userId, string $commentId): array
    {
        $snapshot = CommentsModel::find($commentId);
        if (!$snapshot) {
            return ['comment' => null, 'active' => false];
        }
        return Db::transaction(function () use ($userId, $commentId, $snapshot) {
            $post = PostModel::where('id', $snapshot->post_id)->lockForUpdate()->first();
            if (!$post || (int) $post->moderation_status !== 1
                || (int) $post->status !== PostModel::STATUS_ON_SHELF) {
                return ['comment' => null, 'active' => false];
            }
            $rootId = (string) $snapshot->root_id;
            $root = null;
            if ($rootId !== '0') {
                $root = CommentsModel::where('id', $rootId)->lockForUpdate()->first();
                if (!$root || (int) $root->moderation_status !== 1
                    || (int) $root->status !== CommentsModel::STATUS_ON_SHELF) {
                    return ['comment' => null, 'active' => false];
                }
            }
            $parentId = (string) $snapshot->parent_id;
            if ($parentId !== '0' && $parentId !== $rootId) {
                CommentsModel::where('id', $parentId)->lockForUpdate()->first();
            }
            $comment = CommentsModel::where('id', $commentId)->lockForUpdate()->first();
            if (!$comment || (int) $comment->moderation_status !== 1
                || (int) $comment->status !== CommentsModel::STATUS_ON_SHELF
                || !$this->sameCommentPosition($snapshot, $comment)) {
                return ['comment' => null, 'active' => false];
            }

            $existing = CommentLikesModel::where('user_id', $userId)
                ->where('comment_id', $commentId)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->delete();
                if ((int) $comment->like_count > 0) {
                    $comment->decrement('like_count');
                }

                return [
                    'comment' => CommentsModel::with(['user', 'to_user', 'post'])->find($commentId),
                    'active' => false,
                ];
            }

            CommentLikesModel::create([
                'user_id' => $userId,
                'comment_id' => $commentId,
            ]);
            $comment->increment('like_count');

            return [
                'comment' => CommentsModel::with(['user', 'to_user', 'post'])->find($commentId),
                'active' => true,
            ];
        });
    }

    public function getParentComments(string $postId, ?string $viewerUserId = null, int $pageSize = 10)
    {
        $paginate = CommentsModel::with(['user', 'to_user'])
            ->where('moderation_status', 1)
            ->where('status', CommentsModel::STATUS_ON_SHELF)
            ->whereHas('post', fn ($query) => $query->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF))
            ->where('post_id', $postId)
            ->where('parent_id', '0')
            ->orderBy('created_at', 'desc')
            ->paginate($pageSize);

        $this->appendLikeState($paginate->items(), $viewerUserId);

        return $paginate;
    }

    public function getThreadReplies(string $rootId, ?string $viewerUserId = null, int $pageSize = 10, ?string $excludeCommentId = null)
    {
        $query = CommentsModel::with(['user', 'to_user'])
            ->where('moderation_status', 1)
            ->where('status', CommentsModel::STATUS_ON_SHELF)
            ->whereHas('post', fn ($query) => $query->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF))
            ->whereHas('root', fn ($query) => $query->where('moderation_status', 1)->where('status', CommentsModel::STATUS_ON_SHELF))
            ->where('root_id', $rootId)
            ->orderBy('created_at', 'desc');

        $excludeCommentId = trim((string) $excludeCommentId);
        if ($excludeCommentId !== '' && $excludeCommentId !== '0') {
            $query->where('id', '<>', $excludeCommentId);
        }

        $paginate = $query->paginate($pageSize);

        $this->appendLikeState($paginate->items(), $viewerUserId);

        return $paginate;
    }

    public function getPostCommentThreads(string $postId, ?string $viewerUserId = null, int $rootLimit = 20): array
    {
        $roots = CommentsModel::with(['user', 'to_user'])
            ->where('moderation_status', 1)
            ->where('status', CommentsModel::STATUS_ON_SHELF)
            ->whereHas('post', fn ($query) => $query->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF))
            ->where('post_id', $postId)
            ->where('parent_id', '0')
            ->orderBy('created_at', 'desc')
            ->limit($rootLimit)
            ->get();

        $this->appendLikeState($roots->all(), $viewerUserId);

        $rootIds = $roots->pluck('id')->map(fn ($id) => (string) $id)->all();
        $groupedReplies = [];

        if (!empty($rootIds)) {
            $replies = CommentsModel::with(['user', 'to_user'])
                ->where('moderation_status', 1)
                ->where('status', CommentsModel::STATUS_ON_SHELF)
                ->whereIn('root_id', $rootIds)
                ->orderByDesc('like_count')
                ->orderBy('created_at', 'asc')
                ->get();

            $this->appendLikeState($replies->all(), $viewerUserId);

            foreach ($replies as $reply) {
                $rootId = (string) $reply->root_id;
                if (!isset($groupedReplies[$rootId])) {
                    $groupedReplies[$rootId] = [$reply];
                }
            }
        }

        $threads = [];
        foreach ($roots as $root) {
            $rootId = (string) $root->id;
            $threads[] = [
                'comment' => $root,
                'replies' => $groupedReplies[$rootId] ?? [],
            ];
        }

        return $threads;
    }

    public function deleteComments(array $commentIds): int
    {
        $seedIds = array_values(array_unique(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            $commentIds
        ))));

        if (empty($seedIds)) {
            return 0;
        }

        $snapshots = CommentsModel::whereIn('id', $seedIds)->get();
        $postIds = $snapshots->pluck('post_id')->map(static fn ($id) => (string) $id)->unique()->sort()->values()->all();

        return Db::transaction(function () use ($seedIds, $snapshots, $postIds) {
            // 与发布、点赞、审核和整帖删除一致：先锁全部所属帖子，再锁评论。
            $posts = PostModel::whereIn('id', $postIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            CommentsModel::whereIn('post_id', $postIds)->where('parent_id', '0')
                ->orderBy('id')->lockForUpdate()->get();
            $allComments = CommentsModel::whereIn('post_id', $postIds)->orderBy('id')
                ->lockForUpdate()->get()->keyBy('id');
            foreach ($snapshots as $snapshot) {
                $current = $allComments[(string) $snapshot->id] ?? null;
                if ($current && !$this->sameCommentPosition($snapshot, $current)) {
                    throw new RuntimeException('评论归属已变化，请刷新后重试');
                }
            }
            $commentMap = [];
            $frontier = $seedIds;

            while (!empty($frontier)) {
                $nextParents = [];
                foreach ($frontier as $id) {
                    $comment = $allComments[$id] ?? null;
                    if (!$comment) {
                        continue;
                    }
                    $commentId = (string) $comment->id;
                    if (isset($commentMap[$commentId])) {
                        continue;
                    }

                    $commentMap[$commentId] = $comment;
                    $nextParents[] = $commentId;
                }

                if (empty($nextParents)) {
                    break;
                }

                $frontier = [];
                foreach ($allComments as $child) {
                    if (!in_array((string) $child->parent_id, $nextParents, true)) {
                        continue;
                    }
                    $childId = (string) $child->id;
                    if (!isset($commentMap[$childId])) {
                        $frontier[] = $childId;
                    }
                }
            }

            if (empty($commentMap)) {
                return 0;
            }

            $allIds = array_keys($commentMap);

            (new UserExperienceService())->revokeBusinessRewards('comment', $allIds);
            CommentLikesModel::whereIn('comment_id', $allIds)->delete();
            CommentsModel::whereIn('id', $allIds)->delete();

            foreach ($posts as $post) {
                $this->syncCommentCounters($post);
            }

            return count($allIds);
        });
    }

    /**
     * 评论或根评论下架都会改变公开数量；按当前有效评论重算，避免重复下架/恢复累积误差。
     */
    public function setStatus(string $commentId, int $status): ?CommentsModel
    {
        if (!in_array($status, [CommentsModel::STATUS_OFF_SHELF, CommentsModel::STATUS_ON_SHELF], true)) {
            throw new RuntimeException('评论状态无效');
        }

        return Db::transaction(function () use ($commentId, $status) {
            $snapshot = CommentsModel::find($commentId);
            if (!$snapshot) {
                return null;
            }
            $post = PostModel::where('id', $snapshot->post_id)->lockForUpdate()->first();
            if (!$post) {
                return null;
            }
            foreach (['root_id', 'parent_id'] as $field) {
                $ancestorId = (string) $snapshot->{$field};
                if ($ancestorId !== '' && $ancestorId !== '0' && $ancestorId !== $commentId) {
                    CommentsModel::where('id', $ancestorId)->lockForUpdate()->first();
                }
            }
            $comment = CommentsModel::where('id', $commentId)->lockForUpdate()->first();
            if (!$comment || !$this->sameCommentPosition($snapshot, $comment)) {
                return null;
            }
            if ((int) $comment->status !== $status) {
                $comment->status = $status;
                $comment->save();
                $this->syncCommentCounters($post);
            }

            return $comment->refresh()->load(['user', 'to_user', 'post']);
        });
    }

    /**
     * 公开评论需要自身和所属根评论均通过审核且上架；调用方必须持有 post 行锁。
     */
    private function syncCommentCounters(PostModel $post): void
    {
        $comments = CommentsModel::where('post_id', $post->id)->orderBy('id')->get()->keyBy('id');
        $isOwnVisible = static fn (CommentsModel $comment): bool =>
            (int) $comment->moderation_status === 1 && (int) $comment->status === CommentsModel::STATUS_ON_SHELF;
        $commentCount = 0;
        $replyCountByRoot = [];
        foreach ($comments as $comment) {
            if (!$isOwnVisible($comment)) {
                continue;
            }
            $rootId = (string) $comment->root_id;
            if ($rootId !== '0' && $rootId !== '') {
                $root = $comments[$rootId] ?? null;
                if (!$root || !$isOwnVisible($root)) {
                    continue;
                }
                $replyCountByRoot[$rootId] = (int) ($replyCountByRoot[$rootId] ?? 0) + 1;
            }
            $commentCount++;
        }

        if ((int) $post->comment_count !== $commentCount) {
            $post->comment_count = $commentCount;
            $post->save();
        }
        foreach ($comments as $comment) {
            $count = (string) $comment->root_id === '0' || (string) $comment->root_id === ''
                ? (int) ($replyCountByRoot[(string) $comment->id] ?? 0)
                : 0;
            if ((int) $comment->reply_count !== $count) {
                $comment->reply_count = $count;
                $comment->save();
            }
        }
    }

    public function deleteCommentsByPostId(string $postId): int
    {
        return Db::transaction(function () use ($postId) {
            PostModel::where('id', $postId)->lockForUpdate()->first();
            $commentIds = CommentsModel::where('post_id', $postId)->pluck('id')->all();

            return $this->deleteComments($commentIds);
        });
    }

    private function sameCommentPosition(CommentsModel $snapshot, CommentsModel $current): bool
    {
        return (string) $snapshot->post_id === (string) $current->post_id
            && (string) $snapshot->root_id === (string) $current->root_id
            && (string) $snapshot->parent_id === (string) $current->parent_id;
    }

    private function appendLikeState(iterable $comments, ?string $viewerUserId): void
    {
        $commentItems = [];
        foreach ($comments as $comment) {
            if ($comment) {
                $commentItems[] = $comment;
            }
        }

        if (empty($commentItems)) {
            return;
        }

        $commentIds = array_map(static fn ($comment) => (string) $comment->id, $commentItems);
        $likedIds = [];

        if ($viewerUserId) {
            $likedIds = CommentLikesModel::where('user_id', $viewerUserId)
                ->whereIn('comment_id', $commentIds)
                ->pluck('comment_id')
                ->map(static fn ($id) => (string) $id)
                ->all();
            $likedIds = array_fill_keys($likedIds, true);
        }

        foreach ($commentItems as $comment) {
            $comment->like_count = (int) ($comment->like_count ?? 0);
            $comment->reply_count = (int) ($comment->reply_count ?? 0);
            $comment->is_liked = isset($likedIds[(string) $comment->id]);
        }
    }
}
