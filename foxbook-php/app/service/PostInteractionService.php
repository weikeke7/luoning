<?php

namespace app\service;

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
            if ((int) $post->moderation_status !== 1) {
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
}
