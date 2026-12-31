<?php

namespace app\service;

use app\model\DiscussModel;
use app\model\PostModel;
use app\model\UsersModel;
use RuntimeException;
use support\Db;

class DiscussService
{
    /** 管理端保存话题；保存后直接公开，作者必须是正常用户。 */
    public function saveByAdmin(array $payload, string $adminId): DiscussModel
    {
        $id = trim((string) ($payload['id'] ?? ''));
        $title = trim((string) ($payload['title'] ?? ''));
        $content = trim((string) ($payload['content'] ?? ''));
        $userId = trim((string) ($payload['user_id'] ?? ''));
        $media = $this->normalizeMedia($payload['media'] ?? []);

        if ($title === '' || mb_strlen($title) > 30) {
            throw new RuntimeException('话题标题不能为空，不能超过30个字');
        }
        if ($content === '') {
            throw new RuntimeException('话题内容不能为空');
        }
        if ($userId === '') {
            throw new RuntimeException('请选择话题作者');
        }

        return Db::transaction(function () use ($id, $title, $content, $userId, $media, $adminId) {
            // 与发帖一致先锁用户；删除话题锁话题后再清理帖子，避免新帖子挂到已删除话题。
            $author = UsersModel::whereKey($userId)->lockForUpdate()->first();
            if (!$author || UsersModel::isDisabledStatus((int) $author->status)) {
                throw new RuntimeException('话题作者不存在或已被禁用');
            }

            $creating = $id === '';
            $topic = $creating ? new DiscussModel() : DiscussModel::whereKey($id)->lockForUpdate()->first();
            if (!$topic) {
                throw new RuntimeException('话题不存在');
            }

            if ($creating) {
                $topic->user_id = $userId;
                $topic->view_count = 0;
                $topic->post_count = 0;
                $topic->media_tags = [];
            } else {
                // 保留仍在使用的图片标签，清掉随图片一起移除的旧映射。
                $oldTags = is_array($topic->media_tags) ? $topic->media_tags : [];
                $topic->media_tags = array_intersect_key($oldTags, array_flip($media));
                $topic->user_id = $userId;
            }
            $topic->title = $title;
            $topic->content = $content;
            $topic->media = $media;
            $topic->save();

            $reason = $creating ? '管理员新增话题并公开' : '管理员编辑话题并公开';
            (new ContentModerationService())->publishDiscussByAdmin((string) $topic->id, $adminId, $reason);

            return $topic->fresh(['user']);
        });
    }

    /** 删除话题时保留帖子，只解除话题归属，避免连带丢失用户内容。 */
    public function deleteByAdmin(string $id): array
    {
        $id = trim($id);
        if ($id === '') {
            throw new RuntimeException('话题不存在');
        }

        return Db::transaction(function () use ($id) {
            $topic = DiscussModel::whereKey($id)->lockForUpdate()->first();
            if (!$topic) {
                throw new RuntimeException('话题不存在');
            }
            $detached = PostModel::where('discuss_id', $id)->update(['discuss_id' => null]);
            $topic->delete();

            return ['detached_posts' => (int) $detached];
        });
    }

    private function normalizeMedia($media): array
    {
        if (!is_array($media)) {
            throw new RuntimeException('图片格式无效');
        }
        $keys = [];
        foreach ($media as $key) {
            if (!is_string($key) || trim($key) === '' || mb_strlen($key) > 1024) {
                throw new RuntimeException('图片 object key 无效');
            }
            $keys[] = trim($key);
        }
        $keys = array_values(array_unique($keys));
        if (count($keys) > 9) {
            throw new RuntimeException('最多上传9张图片');
        }

        return $keys;
    }
}
