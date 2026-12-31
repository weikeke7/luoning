<?php

namespace app\service;

use app\model\FavoritesModel;
use app\model\LikesModel;
use app\model\PostModel;
use support\Db;

class PostInteractionService
{
    /**
     * 统一处理点赞/收藏切换。
     * 这里对帖子行加锁，先串行化同一帖子的互动，再改行为表和计数，降低并发下计数漂移风险。
     */
    public function toggle(
        string $modelClass,
        string $counterField,
        string $userId,
        string $postId,
        ?string $experienceScene = null
    ): array
    {
        return Db::transaction(function () use ($modelClass, $counterField, $userId, $postId, $experienceScene) {
            $post = PostModel::where('id', $postId)->lockForUpdate()->first();
            if (!$post) {
                return ['post' => null, 'active' => false];
            }
            if ((int) $post->moderation_status !== 1 || (int) $post->status !== PostModel::STATUS_ON_SHELF) {
                return ['post' => null, 'active' => false];
            }

            $existing = $modelClass::where('user_id', $userId)
                ->where('post_id', $postId)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->delete();
                if ((int) $post->{$counterField} > 0) {
                    $post->decrement($counterField);
                }

                if ($experienceScene && $userId !== (string) $post->user_id) {
                    (new UserExperienceService())->revoke(
                        (string) $post->user_id,
                        $experienceScene,
                        'post',
                        $postId,
                        $userId
                    );
                }

                return ['post' => $post->fresh(), 'active' => false];
            }

            $modelClass::create([
                'user_id' => $userId,
                'post_id' => $postId,
            ]);
            $post->increment($counterField);

            if ($experienceScene && $userId !== (string) $post->user_id) {
                (new UserExperienceService())->award(
                    (string) $post->user_id,
                    $experienceScene,
                    'post',
                    $postId,
                    $userId
                );
            }

            return ['post' => $post->fresh(), 'active' => true];
        });
    }

    /**
     * 为列表中的帖子补充当前用户的点赞、收藏状态。
     * 列表页与详情页使用同一组交互字段，避免红心等状态依赖前端猜测。
     */
    public function annotateViewerState(iterable $items, ?string $viewerId, ?string $relation = null): void
    {
        $posts = [];
        foreach ($items as $item) {
            $post = $relation === null ? $item : ($item->{$relation} ?? null);
            if ($post instanceof PostModel) {
                $posts[(string) $post->getKey()] = $post;
            }
        }
        if ($posts === []) {
            return;
        }

        $postIds = array_keys($posts);
        // 未登录也返回明确的 false，保持列表与详情字段结构一致。
        $likedIds = [];
        $favoriteIds = [];
        if ($viewerId !== null && $viewerId !== '') {
            $likedIds = array_flip(LikesModel::where('user_id', $viewerId)
                ->whereIn('post_id', $postIds)
                ->pluck('post_id')
                ->map(fn ($id) => (string) $id)
                ->all());
            $favoriteIds = array_flip(FavoritesModel::where('user_id', $viewerId)
                ->whereIn('post_id', $postIds)
                ->pluck('post_id')
                ->map(fn ($id) => (string) $id)
                ->all());
        }

        foreach ($posts as $postId => $post) {
            $post->setAttribute('is_liked', isset($likedIds[$postId]));
            $post->setAttribute('is_favorited', isset($favoriteIds[$postId]));
        }
    }
}
