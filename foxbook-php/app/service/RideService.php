<?php

namespace app\service;

use app\model\MediaCheckTaskModel;
use app\model\MessageModel;
use app\model\RideFavoriteModel;
use app\model\RideMessageModel;
use app\model\RideModel;
use app\model\UsersModel;
use RuntimeException;
use support\Db;

class RideService
{
    /**
     * 发布顺风车信息：进入待审核，由后台审核通过后才对外展示。
     */
    public function publish(string $userId, array $payload): RideModel
    {
        UsersModel::checkUser($userId);
        $normalized = $this->normalizePayload($payload);

        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $this->moderationText($normalized), $normalized['images']);

        $itemId = Db::transaction(function () use ($userId, $normalized, $moderation, $plan) {
            $lockedUser = UsersModel::where('id', $userId)->lockForUpdate()->first();
            if (!$lockedUser || UsersModel::isDisabledStatus((int) $lockedUser->status)) {
                throw new RuntimeException('用户不存在或已被禁用');
            }

            $item = RideModel::create([
                'user_id' => $userId,
                'type' => $normalized['type'],
                'title' => $normalized['title'],
                'content' => $normalized['content'],
                'depart' => $normalized['depart'],
                'destination' => $normalized['destination'],
                'depart_time' => $normalized['depart_time'],
                'seats' => $normalized['seats'],
                'fee' => $normalized['fee'],
                'images' => $normalized['images'],
                'image_tags' => $normalized['image_tags'],
                'contact' => $normalized['contact'],
                'status' => RideModel::STATUS_PENDING,
                'view_count' => 0,
                'favorite_count' => 0,
                'message_count' => 0,
            ] + $moderation->attributes($plan));

            return (string) $item->id;
        });

        $item = RideModel::findOrFail($itemId);
        $moderation->start('ride', $item, $plan);
        return RideModel::findOrFail($itemId);
    }

    /**
     * 后台审核：待审核 -> 拼车中 / 已驳回。
     */
    public function audit(string $itemId, int $status, ?string $reason = null, string $adminId = ''): RideModel
    {
        if (!in_array($status, [RideModel::STATUS_ACTIVE, RideModel::STATUS_REJECTED], true)) {
            throw new RuntimeException('审核结果无效');
        }

        $reason = trim((string) $reason);
        if ($status === RideModel::STATUS_REJECTED) {
            if ($reason === '') {
                throw new RuntimeException('请填写驳回原因');
            }
            if (mb_strlen($reason) > 200) {
                throw new RuntimeException('驳回原因不能超过200个字');
            }
        } else {
            $reason = '';
        }

        (new ContentModerationService())->review('ride', $itemId, $status === RideModel::STATUS_ACTIVE, $reason, $adminId);

        return RideModel::with(['user'])->findOrFail($itemId);
    }

    public function offShelfByOwner(string $userId, string $itemId): RideModel
    {
        Db::transaction(function () use ($userId, $itemId) {
            $item = $this->lockOwnedItem($userId, $itemId);
            if (!in_array((int) $item->status, [RideModel::STATUS_PENDING, RideModel::STATUS_ACTIVE], true)) {
                throw new RuntimeException('当前状态不可下架');
            }
            $item->status = RideModel::STATUS_OFF_SHELF;
            $item->save();
        });

        return RideModel::findOrFail($itemId);
    }

    public function offShelfByAdmin(string $itemId): RideModel
    {
        Db::transaction(function () use ($itemId) {
            $item = RideModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('顺风车信息不存在');
            }
            if (!in_array((int) $item->status, [RideModel::STATUS_PENDING, RideModel::STATUS_ACTIVE], true)) {
                throw new RuntimeException('当前状态不可下架');
            }
            $item->status = RideModel::STATUS_OFF_SHELF;
            $item->save();
            $this->notifySystem((string) $item->user_id, "你发布的顺风车信息《{$item->title}》已被管理员下架。");
        });

        return RideModel::with(['user'])->findOrFail($itemId);
    }

    /**
     * 用户重新上架：必须重新审核，避免绕过审核直接展示。
     */
    public function resubmit(string $userId, string $itemId): RideModel
    {
        UsersModel::checkUser($userId);
        $snapshot = RideModel::where('id', $itemId)->where('user_id', $userId)->first();
        if (!$snapshot) {
            throw new RuntimeException('信息不存在或无权操作');
        }
        if (!in_array((int) $snapshot->status, [RideModel::STATUS_OFF_SHELF, RideModel::STATUS_REJECTED], true)) {
            throw new RuntimeException('仅已下架或已驳回的信息可以重新提交');
        }
        $version = (string) $snapshot->moderation_version;
        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $this->moderationText($snapshot->toArray() + ['contact' => (string) $snapshot->contact]), (array) $snapshot->images);

        Db::transaction(function () use ($userId, $itemId, $version, $moderation, $plan) {
            $item = $this->lockOwnedItem($userId, $itemId);
            if (!in_array((int) $item->status, [RideModel::STATUS_OFF_SHELF, RideModel::STATUS_REJECTED], true)) {
                throw new RuntimeException('仅已下架或已驳回的顺风车可以重新上架');
            }
            if ((string) $item->moderation_version !== $version) {
                throw new RuntimeException('内容审核状态已变化，请刷新后重试');
            }
            $item->fill($moderation->attributes($plan));
            $item->status = RideModel::STATUS_PENDING;
            $item->reject_reason = null;
            $item->save();
        });

        $item = RideModel::findOrFail($itemId);
        $moderation->start('ride', $item, $plan);
        return RideModel::findOrFail($itemId);
    }

    public function finishRide(string $userId, string $itemId): RideModel
    {
        Db::transaction(function () use ($userId, $itemId) {
            $item = $this->lockOwnedItem($userId, $itemId);
            if ((int) $item->status !== RideModel::STATUS_ACTIVE || (int) $item->moderation_status !== 1) {
                throw new RuntimeException('仅拼车中的信息可以标记结束');
            }
            $item->status = RideModel::STATUS_FINISHED;
            $item->save();
        });

        return RideModel::findOrFail($itemId);
    }

    public function deleteByOwner(string $userId, string $itemId): void
    {
        Db::transaction(function () use ($userId, $itemId) {
            $item = $this->lockOwnedItem($userId, $itemId);
            if ((int) $item->status === RideModel::STATUS_ACTIVE) {
                throw new RuntimeException('拼车中的信息请先下架再删除');
            }
            $this->deleteItemWithinTransaction($item, false);
        });
    }

    public function deleteByAdmin(string $itemId): void
    {
        Db::transaction(function () use ($itemId) {
            $item = RideModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('顺风车信息不存在');
            }
            $this->deleteItemWithinTransaction($item, true);
        });
    }

    public function batchDeleteByAdmin(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            $ids
        ))));
        if (empty($ids)) {
            throw new RuntimeException('请选择要删除的顺风车信息');
        }
        if (count($ids) > 100) {
            throw new RuntimeException('单次最多删除100条顺风车信息');
        }

        Db::transaction(function () use ($ids) {
            $items = RideModel::whereIn('id', $ids)->lockForUpdate()->get();
            foreach ($items as $item) {
                $this->deleteItemWithinTransaction($item, true);
            }
        });
    }

    /**
     * 收藏切换：对顺风车行加锁，保证收藏计数与关系表一致。
     */
    public function toggleFavorite(string $userId, string $itemId): array
    {
        UsersModel::checkUser($userId);

        return Db::transaction(function () use ($userId, $itemId) {
            $item = RideModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('顺风车信息不存在或已删除');
            }
            if ((string) $item->user_id === $userId) {
                throw new RuntimeException('不能收藏自己的顺风车信息');
            }
            $favorite = RideFavoriteModel::where('item_id', $itemId)
                ->where('user_id', $userId)
                ->first();

            if ($favorite) {
                // 已结束/已下架的信息仍允许取消收藏，否则收藏页无法清理失效条目
                $favorite->delete();
                if ((int) $item->favorite_count > 0) {
                    $item->decrement('favorite_count');
                }
                $isFavorited = false;
            } else {
                if ((int) $item->status !== RideModel::STATUS_ACTIVE || (int) $item->moderation_status !== 1) {
                    throw new RuntimeException('该顺风车当前不可收藏');
                }
                RideFavoriteModel::create([
                    'item_id' => $itemId,
                    'user_id' => $userId,
                ]);
                $item->increment('favorite_count');
                $isFavorited = true;
            }

            $favoriteCount = (int) RideModel::where('id', $itemId)->value('favorite_count');

            return [
                'is_favorited' => $isFavorited,
                'favorite_count' => $favoriteCount,
            ];
        });
    }

    /**
     * 公开列表：只展示拼车中的信息。
     */
    public function listActive(array $filters, int $pageSize)
    {
        $query = RideModel::query()
            ->with(['user:id,nickname,avatar'])
            ->where('status', RideModel::STATUS_ACTIVE)
            ->where('moderation_status', 1);

        $type = (int) ($filters['type'] ?? 0);
        if (isset(RideModel::$typeMap[$type])) {
            $query->where('type', $type);
        }

        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            if (mb_strlen($keyword) > 30) {
                $keyword = mb_substr($keyword, 0, 30);
            }
            $escaped = addcslashes($keyword, '%_\\');
            $query->where(function ($sub) use ($escaped) {
                $sub->where('title', 'like', "%{$escaped}%")
                    ->orWhere('content', 'like', "%{$escaped}%")
                    ->orWhere('depart', 'like', "%{$escaped}%")
                    ->orWhere('destination', 'like', "%{$escaped}%");
            });
        }

        $sort = trim((string) ($filters['sort'] ?? 'latest'));
        if ($sort === 'depart_asc') {
            $query->orderBy('depart_time', 'asc')->orderBy('created_at', 'desc');
        } elseif ($sort === 'fee_asc') {
            $query->orderBy('fee', 'asc')->orderBy('created_at', 'desc');
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query->paginate($pageSize);
    }

    /**
     * 我的顺风车：按状态筛选，非公开范围。
     */
    public function listMine(string $userId, array $filters, int $pageSize)
    {
        $query = RideModel::query()->where('user_id', $userId);

        $status = (int) ($filters['status'] ?? 0);
        if (isset(RideModel::$statusMap[$status])) {
            $query->where('status', $status);
        }

        return $query->orderBy('created_at', 'desc')->paginate($pageSize);
    }

    /**
     * 详情可见性：非本人拼车中/已结束可看；其余状态仅本人可见。
     * 联系方式只对本人或登录访客（拼车中）返回。
     */
    public function getVisibleItem(string $itemId, ?string $viewerId): array
    {
        $item = RideModel::with(['user:id,nickname,avatar,sn'])->find($itemId);

        if (!$item) {
            throw new RuntimeException('顺风车信息不存在或已删除');
        }

        $isOwner = $viewerId !== null && (string) $item->user_id === $viewerId;
        $status = (int) $item->status;
        $isPublicStatus = in_array($status, [
            RideModel::STATUS_ACTIVE,
            RideModel::STATUS_FINISHED,
        ], true);

        $isPublicStatus = $isPublicStatus && (int) $item->moderation_status === 1;

        if (!$isOwner && !$isPublicStatus) {
            throw new RuntimeException('该顺风车信息不存在或已下架');
        }

        $isFavorited = false;
        if ($viewerId !== null) {
            $isFavorited = RideFavoriteModel::where('item_id', $itemId)
                ->where('user_id', $viewerId)
                ->exists();
        }

        // 浏览量只在非本人查看公开状态时累加，避免发布者刷新刷量
        if (!$isOwner && $isPublicStatus) {
            RideModel::where('id', $itemId)->increment('view_count');
            $item->view_count = (int) $item->view_count + 1;
        }

        $showContact = $isOwner || ($viewerId !== null && $status === RideModel::STATUS_ACTIVE);
        if ($showContact) {
            $item->makeVisible(['contact']);
        }

        return [
            'item' => $item,
            'is_owner' => $isOwner,
            'is_favorited' => $isFavorited,
        ];
    }

    public function listFavorites(string $userId, int $pageSize)
    {
        return RideFavoriteModel::query()
            ->with([
                'item' => function ($query) {
                    $query->with(['user:id,nickname,avatar'])
                        ->where('moderation_status', 1)
                        ->whereIn('status', [
                            RideModel::STATUS_ACTIVE,
                            RideModel::STATUS_FINISHED,
                        ]);
                },
            ])
            ->where('user_id', $userId)
            ->whereHas('item', function ($query) {
                $query->where('moderation_status', 1)
                        ->whereIn('status', [
                    RideModel::STATUS_ACTIVE,
                    RideModel::STATUS_FINISHED,
                ]);
            })
            ->orderBy('created_at', 'desc')
            ->paginate($pageSize);
    }

    /**
     * 发送咨询留言：只能在拼车中状态下联系发布者，且不能给自己留言。
     */
    public function sendMessage(string $userId, string $itemId, string $content): RideMessageModel
    {
        UsersModel::checkUser($userId);
        $content = $this->normalizeMessageContent($content);

        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $content, [], 2);

        $messageId = Db::transaction(function () use ($userId, $itemId, $content, $moderation, $plan) {
            $item = RideModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('顺风车信息不存在或已删除');
            }
            if ((string) $item->user_id === $userId) {
                throw new RuntimeException('不能给自己发布的顺风车留言');
            }
            if ((int) $item->status !== RideModel::STATUS_ACTIVE || (int) $item->moderation_status !== 1) {
                throw new RuntimeException('该顺风车当前不可留言');
            }

            $message = RideMessageModel::create([
                'item_id' => $itemId,
                'from_user_id' => $userId,
                'to_user_id' => (string) $item->user_id,
                'content' => $content,
                'is_read' => 0,
            ] + $moderation->attributes($plan));

            return (string) $message->id;
        });

        $message = RideMessageModel::findOrFail($messageId);
        $moderation->start('ride_message', $message, $plan);
        return RideMessageModel::with($this->messageRelations($userId))
            ->findOrFail($messageId);
    }

    public function replyMessage(string $userId, string $messageId, string $content): RideMessageModel
    {
        UsersModel::checkUser($userId);
        $content = $this->normalizeMessageContent($content);

        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $content, [], 2);

        $originalSnapshot = RideMessageModel::where('id', $messageId)->first(['id', 'item_id']);
        if (!$originalSnapshot) {
            throw new RuntimeException('留言不存在或已删除');
        }
        $itemId = (string) $originalSnapshot->item_id;

        $replyId = Db::transaction(function () use ($userId, $messageId, $itemId, $content, $moderation, $plan) {
            $item = RideModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('关联的顺风车信息不存在或已删除');
            }
            if ((int) $item->status !== RideModel::STATUS_ACTIVE || (int) $item->moderation_status !== 1) {
                throw new RuntimeException('关联的顺风车当前不可回复');
            }

            // 与发送留言、后台删除留言保持同一锁顺序：先锁信息，再锁留言。
            $original = RideMessageModel::where('id', $messageId)->lockForUpdate()->first();
            if (!$original || (string) $original->item_id !== $itemId) {
                throw new RuntimeException('留言不存在或已删除');
            }
            if ((int) $original->moderation_status !== 1) {
                throw new RuntimeException('仅审核通过的留言可以回复');
            }
            if ((string) $original->to_user_id !== $userId) {
                throw new RuntimeException('只能回复发给自己的留言');
            }

            $reply = RideMessageModel::create([
                'item_id' => (string) $original->item_id,
                'from_user_id' => $userId,
                'to_user_id' => (string) $original->from_user_id,
                'content' => $content,
                'is_read' => 0,
            ] + $moderation->attributes($plan));

            if ((int) $original->is_read === 0) {
                $original->is_read = 1;
                $original->save();
            }

            return (string) $reply->id;
        });

        $reply = RideMessageModel::findOrFail($replyId);
        $moderation->start('ride_message', $reply, $plan);
        return RideMessageModel::with($this->messageRelations($userId))
            ->findOrFail($replyId);
    }

    /**
     * 留言列表：传 item_id 时为发布者查看该信息下全部留言；否则查看与我相关（发出/收到）的留言。
     * 当前页中收到的未读留言会置为已读。
     */
    public function listMessages(string $userId, ?string $itemId, int $pageSize)
    {
        if ($itemId !== null && $itemId !== '') {
            $item = RideModel::find($itemId);
            if (!$item || (string) $item->user_id !== $userId) {
                throw new RuntimeException('无权查看该顺风车信息的留言');
            }
            $query = RideMessageModel::query()->where('item_id', $itemId);
        } else {
            $query = RideMessageModel::query()->where(function ($sub) use ($userId) {
                $sub->where('from_user_id', $userId)->orWhere('to_user_id', $userId);
            });
        }

        $query->where(function ($sub) use ($userId) {
            $sub->where('moderation_status', 1)->orWhere('from_user_id', $userId);
        });

        $paginate = $query
            ->with($this->messageRelations($userId))
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($pageSize);

        $unreadIds = [];
        foreach ($paginate->items() as $message) {
            $message->setAttribute('is_mine', (string) $message->from_user_id === $userId);
            $message->setAttribute('can_reply', (string) $message->to_user_id === $userId && (int) $message->moderation_status === 1);
            if ((string) $message->to_user_id === $userId && (int) $message->is_read === 0) {
                $unreadIds[] = (string) $message->id;
            }
        }

        if (!empty($unreadIds)) {
            RideMessageModel::whereIn('id', $unreadIds)->update(['is_read' => 1]);
            foreach ($paginate->items() as $message) {
                if (in_array((string) $message->id, $unreadIds, true)) {
                    $message->is_read = 1;
                }
            }
        }

        return $paginate;
    }

    /**
     * 兼容旧客户端图片检测入口，仅校验所有权；审核任务由服务端统一提交。
     */
    public function queueImageChecks(string $userId, string $itemId): void
    {
        UsersModel::checkUser($userId);
        $item = RideModel::find($itemId);
        if (!$item || (string) $item->user_id !== $userId) {
            throw new RuntimeException('只能检测自己发布的信息图片');
        }
        // 保留旧客户端入口；发布/重审已由统一审核服务建单，不能重复提交图片。
    }

    private function lockOwnedItem(string $userId, string $itemId): RideModel
    {
        $item = RideModel::where('id', $itemId)->lockForUpdate()->first();
        if (!$item) {
            throw new RuntimeException('顺风车信息不存在');
        }
        if ((string) $item->user_id !== $userId) {
            throw new RuntimeException('无权操作该顺风车信息');
        }

        return $item;
    }

    private function deleteItemWithinTransaction(RideModel $item, bool $notifyAuthor): void
    {
        $itemId = (string) $item->id;
        $userId = trim((string) $item->user_id);
        $title = trim((string) $item->title);

        RideFavoriteModel::where('item_id', $itemId)->delete();
        RideMessageModel::where('item_id', $itemId)->delete();
        MediaCheckTaskModel::where('target_type', MediaCheckTaskModel::TARGET_RIDE_IMAGE)
            ->where('target_id', $itemId)
            ->delete();
        $item->delete();

        if ($notifyAuthor && $userId !== '') {
            $this->notifySystem($userId, "你发布的顺风车信息《{$title}》已被管理员删除。");
        }
    }

    private function notifySystem(string $userId, string $content): void
    {
        $content = trim($content);
        if ($userId === '' || $content === '') {
            return;
        }
        MessageService::sendMessage(
            'system',
            $userId,
            mb_substr($content, 0, 255, 'UTF-8'),
            MessageModel::TYPE_SYSTEM
        );
    }

    private function moderationText(array $data): string
    {
        return trim(implode("\n", [
            (string) ($data['title'] ?? ''),
            (string) ($data['content'] ?? ''),
            (string) ($data['depart'] ?? ''),
            (string) ($data['destination'] ?? ''),
            (string) ($data['contact'] ?? ''),
            (new ImageTagService())->securityText((array) ($data['image_tags'] ?? [])),
        ]));
    }

    private function messageRelations(string $userId): array
    {
        return [
            'item' => function ($query) use ($userId) {
                $query->select(['id', 'user_id', 'title', 'images', 'status', 'moderation_status'])
                    ->where(function ($visible) use ($userId) {
                        $visible->where('user_id', $userId)->orWhere('moderation_status', 1);
                    });
            },
            'fromUser:id,nickname,avatar',
            'toUser:id,nickname,avatar',
        ];
    }

    private function normalizeMessageContent(string $content): string
    {
        $content = trim($content);
        if ($content === '') {
            throw new RuntimeException('留言内容不能为空');
        }
        if (mb_strlen($content) > 200) {
            throw new RuntimeException('留言内容不能超过200个字');
        }

        return $content;
    }

    private function normalizePayload(array $payload): array
    {
        $title = trim((string) ($payload['title'] ?? ''));
        $content = trim((string) ($payload['content'] ?? ''));
        $type = (int) ($payload['type'] ?? 0);
        $depart = trim((string) ($payload['depart'] ?? ''));
        $destination = trim((string) ($payload['destination'] ?? ''));
        $departTimeRaw = $payload['depart_time'] ?? null;
        $seatsRaw = $payload['seats'] ?? null;
        $feeRaw = $payload['fee'] ?? 0;
        $contact = preg_replace('/\s+/u', ' ', trim((string) ($payload['contact'] ?? '')));

        if (!isset(RideModel::$typeMap[$type])) {
            throw new RuntimeException('出行类型选择不正确');
        }
        if (mb_strlen($title) < 2 || mb_strlen($title) > 30) {
            throw new RuntimeException('标题需为2-30个字');
        }
        if (mb_strlen($content) < 5 || mb_strlen($content) > 1000) {
            throw new RuntimeException('补充说明需为5-1000个字');
        }
        if (mb_strlen($depart) < 2 || mb_strlen($depart) > 30) {
            throw new RuntimeException('出发地需为2-30个字');
        }
        if (mb_strlen($destination) < 2 || mb_strlen($destination) > 30) {
            throw new RuntimeException('目的地需为2-30个字');
        }
        if (is_numeric($departTimeRaw)) {
            $departTs = (int) $departTimeRaw;
        } elseif (is_string($departTimeRaw) && trim($departTimeRaw) !== '') {
            $departTs = strtotime(trim($departTimeRaw));
            if ($departTs === false) {
                throw new RuntimeException('出发时间格式不正确');
            }
        } else {
            throw new RuntimeException('请选择出发时间');
        }
        if ($departTs <= time()) {
            throw new RuntimeException('出发时间需晚于当前时间');
        }

        if (!is_numeric($seatsRaw) || (float) $seatsRaw != (int) $seatsRaw) {
            throw new RuntimeException('座位数格式不正确');
        }
        $seats = (int) $seatsRaw;
        if ($seats < 1 || $seats > 6) {
            throw new RuntimeException('座位数需为1-6人');
        }
        if (!is_numeric($feeRaw) || (float) $feeRaw != (int) $feeRaw) {
            throw new RuntimeException('费用格式不正确');
        }
        $fee = (int) $feeRaw;
        if ($fee < 0 || $fee > 99999999) {
            throw new RuntimeException('费用需在0元至999999.99元之间');
        }

        $images = $this->normalizeImages($payload['images'] ?? []);
        if (count($images) > 9) {
            throw new RuntimeException('最多上传9张图片');
        }
        $imageTags = (new ImageTagService())->normalizeMap($payload['image_tags'] ?? [], $images);

        if ($contact === null || mb_strlen($contact) < 2 || mb_strlen($contact) > 60) {
            throw new RuntimeException('请填写2-60个字的联系方式');
        }

        return [
            'type' => $type,
            'title' => $title,
            'content' => $content,
            'depart' => $depart,
            'destination' => $destination,
            'depart_time' => date('Y-m-d H:i:s', $departTs),
            'seats' => $seats,
            'fee' => $fee,
            'images' => $images,
            'image_tags' => $imageTags,
            'contact' => $contact,
        ];
    }

    private function normalizeImages(mixed $images): array
    {
        if (is_string($images)) {
            $decoded = json_decode($images, true);
            $images = is_array($decoded) ? $decoded : preg_split('/[\r\n,]+/', $images);
        }
        if (!is_array($images)) {
            return [];
        }

        return array_slice(array_values(array_unique(array_filter(array_map(
            static fn ($item) => trim((string) $item),
            $images
        )))), 0, 9);
    }
}
