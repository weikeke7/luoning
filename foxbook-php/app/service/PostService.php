<?php

namespace app\service;

use app\model\CategoryModel;
use app\model\DiscussModel;
use app\model\FavoritesModel;
use app\model\LikesModel;
use app\model\MessageModel;
use app\model\PostModel;
use app\model\UsersModel;
use RuntimeException;
use support\Db;

class PostService
{
    public function create(string $userId, array $payload): PostModel
    {
        UsersModel::checkUser($userId);
        // 审核必须读取原文，不能先经过敏感词替换或投票/标签归一化。
        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $this->rawSecurityText($payload), $this->rawImages($payload));
        $normalized = $this->normalizePayload($payload, $userId);

        $postId = Db::transaction(function () use ($userId, $normalized, $moderation, $plan) {
            $lockedUser = UsersModel::where('id', $userId)->lockForUpdate()->first();
            if (!$lockedUser || UsersModel::isDisabledStatus((int) $lockedUser->status)) {
                throw new RuntimeException('用户不存在或已被禁用');
            }
            // 与话题删除串行，防止话题已经删掉后仍插入一条悬挂的 discuss_id。
            if ($normalized['discuss_id'] !== '') {
                $topic = DiscussModel::whereKey($normalized['discuss_id'])
                    ->where('moderation_status', 1)->lockForUpdate()->first();
                if (!$topic) {
                    throw new RuntimeException('选择的话题无效');
                }
            }

            $post = PostModel::create(array_merge($moderation->attributes($plan), [
                'user_id' => $userId,
                'category_id' => $normalized['category_id'],
                'discuss_id' => $normalized['discuss_id'],
                'title' => $normalized['title'],
                'content' => $normalized['content'],
                'media' => $normalized['media'],
                'media_tags' => $normalized['media_tags'],
                'like_count' => 0,
                'favorite_count' => 0,
                'view_count' => 0,
                'comment_count' => 0,
                'moderation_status' => 0,
                'status' => PostModel::STATUS_ON_SHELF,
            ]));

            if ($normalized['poll']) {
                $this->pollService()->createForPost((string) $post->id, $normalized['poll']);
            }

            return (string) $post->id;
        });

        $post = PostModel::findOrFail($postId);
        $moderation->start('post', $post, $plan);

        return $post->refresh()->load(['user.authTagItems', 'poll.options']);
    }

    public function delete(PostModel $post, bool $notifyAuthor = false): void
    {
        Db::transaction(function () use ($post, $notifyAuthor) {
            $post = PostModel::where('id', $post->id)->lockForUpdate()->first();
            if (!$post) {
                return;
            }
            $postId = (string) $post->id;
            $userId = trim((string) $post->user_id);
            $postTitle = trim((string) ($post->title ?? ''));
            $postSummary = trim((string) ($post->content ?? ''));

            (new UserExperienceService())->revokeBusinessRewards('post', $postId);
            (new CommentService())->deleteCommentsByPostId($postId);
            FavoritesModel::where('post_id', $postId)->delete();
            LikesModel::where('post_id', $postId)->delete();
            $this->pollService()->deleteByPostId($postId);
            $post->delete();

            if ($userId === '') {
                return;
            }

            $user = UsersModel::where('id', $userId)->lockForUpdate()->first();
            if ($user && (int) $post->moderation_status === 1
                && (int) $post->status === PostModel::STATUS_ON_SHELF && (int) $user->post_count > 0) {
                $user->decrement('post_count');
            }

            if ($notifyAuthor) {
                MessageService::sendMessage(
                    'system',
                    $userId,
                    MessageService::buildDeletedPostSystemContent($postTitle, $postSummary),
                    MessageModel::TYPE_SYSTEM
                );
            }
        });
    }

    /**
     * 审核状态与上下架状态互不影响；下架不删除内容，可重新上架恢复展示。
     */
    public function setStatus(PostModel $post, int $status): PostModel
    {
        if (!in_array($status, [PostModel::STATUS_OFF_SHELF, PostModel::STATUS_ON_SHELF], true)) {
            throw new RuntimeException('帖子状态无效');
        }

        return Db::transaction(function () use ($post, $status) {
            // 与发布奖励共用作者行锁，确保 post_count 是实际公开帖子的数量。
            $current = PostModel::whereKey($post->id)->lockForUpdate()->first();
            if (!$current) {
                throw new RuntimeException('帖子不存在');
            }
            $userId = (string) $current->user_id;
            $user = $userId !== '' ? UsersModel::where('id', $userId)->lockForUpdate()->first() : null;
            $wasPublished = (int) $current->moderation_status === 1
                && (int) $current->status === PostModel::STATUS_ON_SHELF;
            $isPublished = (int) $current->moderation_status === 1
                && $status === PostModel::STATUS_ON_SHELF;

            $attributes = ['status' => $status];
            if ($status === PostModel::STATUS_OFF_SHELF) {
                // 下架内容不再保留置顶位，重新上架后也不会意外回到置顶列表。
                $attributes['is_top'] = 0;
                $attributes['top_at'] = null;
            }
            $current->update($attributes);

            if ($user && $wasPublished !== $isPublished) {
                if ($isPublished) {
                    $user->increment('post_count');
                } elseif ((int) $user->post_count > 0) {
                    $user->decrement('post_count');
                }
            }

            return $current->fresh()->load(['user.authTagItems', 'poll.options']);
        });
    }

    private function normalizePayload(array $payload, string $userId): array
    {
        $title = trim((string) ($payload['title'] ?? ''));
        $content = trim((string) ($payload['content'] ?? ''));
        $categoryId = trim((string) ($payload['category_id'] ?? ''));
        $discussId = trim((string) ($payload['discuss_id'] ?? ''));

        if ($content === '') {
            throw new RuntimeException('帖子正文不能为空');
        }
        if (mb_strlen($title) > 20) {
            throw new RuntimeException('帖子标题不能超过20个字');
        }
        if ($categoryId !== '' && !CategoryModel::where('id', $categoryId)->exists()) {
            throw new RuntimeException('选择的分类无效');
        }
        if ($discussId !== '' && !DiscussModel::where('id', $discussId)->where('moderation_status', 1)->exists()) {
            throw new RuntimeException('选择的话题无效');
        }

        $media = $this->normalizeMedia($payload['media'] ?? []);
        $mediaTags = (new ImageTagService())->normalizeMap($payload['media_tags'] ?? [], $media);
        $poll = $this->pollService()->normalizePayload(
            isset($payload['poll']) && is_array($payload['poll']) ? $payload['poll'] : null,
            'uploads/user/' . $userId . '/'
        );

        return [
            'title' => $title !== '' ? $title : null,
            'content' => $content,
            'category_id' => $categoryId !== '' ? $categoryId : null,
            'discuss_id' => $discussId !== '' ? $discussId : null,
            'media' => $media,
            'media_tags' => $mediaTags,
            'poll' => $poll,
        ];
    }

    private function rawSecurityText(array $payload): string
    {
        $tags = $payload['media_tags'] ?? [];
        if (is_string($tags)) {
            $tags = json_decode($tags, true) ?: [];
        }
        $lines = [(string) ($payload['title'] ?? ''), (string) ($payload['content'] ?? '')];
        $lines[] = (new ImageTagService())->securityText(is_array($tags) ? $tags : []);
        $poll = is_array($payload['poll'] ?? null) ? $payload['poll'] : [];
        $lines[] = (string) ($poll['question'] ?? '');
        foreach ((array) ($poll['options'] ?? []) as $option) {
            if (!is_array($option)) {
                continue;
            }
            $lines[] = (string) ($option['content'] ?? '');
            $lines[] = (new ImageTagService())->securityText([(array) ($option['image_tags'] ?? [])]);
        }

        return trim(implode("\n", $lines));
    }

    private function rawImages(array $payload): array
    {
        $images = $this->normalizeMedia($payload['media'] ?? []);
        foreach ((array) ($payload['poll']['options'] ?? []) as $option) {
            if (is_array($option)) {
                $images[] = trim((string) ($option['image_key'] ?? $option['image'] ?? ''));
            }
        }

        return array_values(array_unique(array_filter($images)));
    }

    private function normalizeMedia(mixed $media): array
    {
        if (is_string($media)) {
            $decoded = json_decode($media, true);
            $media = is_array($decoded) ? $decoded : preg_split('/[\r\n,]+/', $media);
        }
        if (!is_array($media)) {
            return [];
        }

        return array_slice(array_values(array_unique(array_filter(array_map(
            static fn ($item) => trim((string) $item),
            $media
        )))), 0, 9);
    }

    private function pollService(): PollService
    {
        return new PollService();
    }
}
