<?php

namespace app\service;

use app\model\BaseModel;
use app\model\CommentsModel;
use app\model\ContentModerationLogModel;
use app\model\DiscussModel;
use app\model\JobMessageModel;
use app\model\JobModel;
use app\model\MessageModel;
use app\model\PostModel;
use app\model\RideMessageModel;
use app\model\RideModel;
use app\model\SecondhandItemModel;
use app\model\SecondhandMessageModel;
use app\model\UsersModel;
use RuntimeException;
use support\Db;

/** 审核公开副作用：与审核状态、published 日志在同一数据库事务内提交。 */
class ModerationPublicationService
{
    private const ITEMS = [
        'secondhand' => [SecondhandItemModel::class, '闲置', '闲置'],
        'ride' => [RideModel::class, '顺风车信息', '顺风车'],
        'job' => [JobModel::class, '招聘信息', '招聘'],
    ];

    private const MESSAGES = [
        'secondhand_message' => [SecondhandMessageModel::class, 'secondhand'],
        'ride_message' => [RideMessageModel::class, 'ride'],
        'job_message' => [JobMessageModel::class, 'job'],
    ];

    /**
     * 调用方必须先按「父 post/item → 根评论 → 目标行 → 用户」顺序锁行。
     * 不在这里另开事务，否则 published 日志与计数可能各自成功；禁止网络调用。
     */
    public function onApproved(string $type, BaseModel $model): void
    {
        if (Db::connection()->transactionLevel() < 1 || !$model->exists || (int) $model->moderation_status !== 1) {
            throw new RuntimeException('公开副作用必须在审核通过的行锁事务内执行');
        }

        if ($type === 'post' && $model instanceof PostModel) {
            $this->publishPost($model);
            return;
        }
        if ($type === 'comment' && $model instanceof CommentsModel) {
            $this->publishComment($model);
            return;
        }
        if ($type === 'discuss' && $model instanceof DiscussModel) {
            // posts_count 不是持久字段；公开接口的 withCount 仅统计审核通过帖子。
            return;
        }
        if (isset(self::ITEMS[$type]) && $model instanceof (self::ITEMS[$type][0])) {
            [, $name, $listName] = self::ITEMS[$type];
            if ((int) $model->status !== 20) {
                throw new RuntimeException('非上架状态的信息不能公开');
            }
            $this->notifySystem((string) $model->user_id, "你发布的{$name}《{$model->title}》已通过审核，现已在{$listName}列表展示。");
            return;
        }
        if (isset(self::MESSAGES[$type]) && $model instanceof (self::MESSAGES[$type][0])) {
            $this->publishMessage($type, $model);
            return;
        }

        throw new RuntimeException('公开副作用的内容类型与模型不匹配');
    }

    private function publishPost(PostModel $post): void
    {
        // 下架帖仍可审核通过，但不计入作者公开帖子数，也不发放发布奖励。
        if ((int) $post->status !== PostModel::STATUS_ON_SHELF) {
            return;
        }
        if ($this->wasPublished('post', $post)) {
            return;
        }
        $user = UsersModel::where('id', $post->user_id)->lockForUpdate()->first();
        if (!$user) {
            throw new RuntimeException('帖子作者不存在，不能公开');
        }
        $user->increment('post_count');
        (new UserExperienceService())->award((string) $user->id, UserExperienceService::SCENE_PUBLISH_POST, 'post', (string) $post->id);
    }

    private function publishComment(CommentsModel $comment): void
    {
        $post = PostModel::where('id', $comment->post_id)->lockForUpdate()->first();
        if (!$post || (int) $post->moderation_status !== 1
            || (int) $post->status !== PostModel::STATUS_ON_SHELF) {
            throw new RuntimeException('关联帖子未通过审核，评论不能公开');
        }
        $root = null;
        if ((string) $comment->root_id !== '0') {
            $root = CommentsModel::where('id', $comment->root_id)->lockForUpdate()->first();
            if (!$root || (int) $root->moderation_status !== 1
                || (int) $root->status !== CommentsModel::STATUS_ON_SHELF
                || (string) $root->post_id !== (string) $post->id) {
                throw new RuntimeException('根评论未通过审核，回复不能公开');
            }
        }
        if ((string) $comment->parent_id !== '0') {
            $parent = CommentsModel::where('id', $comment->parent_id)->lockForUpdate()->first();
            if (!$parent || (int) $parent->moderation_status !== 1
                || (int) $parent->status !== CommentsModel::STATUS_ON_SHELF
                || (string) $parent->post_id !== (string) $post->id) {
                throw new RuntimeException('父评论未通过审核，回复不能公开');
            }
        }
        // 跨 version 去重：重审不应再次增加累计计数、发积分或重复通知。
        if ($this->wasPublished('comment', $comment)) {
            return;
        }
        $post->increment('comment_count');
        if ($root) {
            $root->increment('reply_count');
        }
        (new UserExperienceService())->award((string) $comment->user_id, UserExperienceService::SCENE_PUBLISH_COMMENT, 'comment', (string) $comment->id);
        if ((string) $comment->user_id !== (string) $comment->to_user_id) {
            MessageService::sendMessage((string) $comment->user_id, (string) $comment->to_user_id,
                (string) $comment->content, MessageModel::TYPE_COMMENT, (string) $post->id);
        }
    }

    private function publishMessage(string $type, BaseModel $message): void
    {
        [, $itemType] = self::MESSAGES[$type];
        [$itemClass, , $name] = self::ITEMS[$itemType];
        $item = $itemClass::where('id', $message->item_id)->lockForUpdate()->first();
        if (!$item || (int) $item->moderation_status !== 1 || (int) $item->status !== 20) {
            throw new RuntimeException('关联信息未通过审核或已结束，留言不能公开');
        }
        if ($this->wasPublished($type, $message)) {
            return;
        }
        $item->increment('message_count');
        $sender = UsersModel::where('id', $message->from_user_id)->first();
        $nickname = (string) ($sender->nickname ?? '用户');
        $content = (string) $message->from_user_id === (string) $item->user_id
            ? "{$nickname} 回复了你在《{$item->title}》下的留言：{$message->content}"
            : "{$nickname} 对你的{$name}《{$item->title}》留言：{$message->content}";
        $this->notifySystem((string) $message->to_user_id, $content);
    }

    private function wasPublished(string $type, BaseModel $model): bool
    {
        // 目标业务行已由核心锁定，故不同 version 的并发审核也串行读取此基线。
        return ContentModerationLogModel::where('type', $type)->where('target_id', $model->getKey())
            ->where('decision', 'published')->exists();
    }

    private function notifySystem(string $userId, string $content): void
    {
        if ($userId !== '') {
            MessageService::sendMessage('system', $userId, mb_substr($content, 0, 255, 'UTF-8'), MessageModel::TYPE_SYSTEM);
        }
    }
}
