<?php

namespace app\service;

use app\model\MediaCheckTaskModel;
use app\model\MessageModel;
use app\model\SecondhandCategoryModel;
use app\model\SecondhandFavoriteModel;
use app\model\SecondhandItemModel;
use app\model\SecondhandMessageModel;
use app\model\UsersModel;
use RuntimeException;
use support\Db;
use support\exception\BusinessException;

class SecondhandService
{
    /**
     * 发布闲置信息：进入待审核，由后台审核通过后才对外展示。
     */
    public function publish(string $userId, array $payload): SecondhandItemModel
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

            $item = SecondhandItemModel::create([
                'user_id' => $userId,
                'category_id' => $normalized['category_id'],
                'title' => $normalized['title'],
                'content' => $normalized['content'],
                'price' => $normalized['price'],
                'condition_level' => $normalized['condition_level'],
                'images' => $normalized['images'],
                'image_tags' => $normalized['image_tags'],
                'region_code' => $normalized['region_code'],
                'region_text' => $normalized['region_text'],
                'trade_mode' => $normalized['trade_mode'],
                'contact' => $normalized['contact'],
                'status' => SecondhandItemModel::STATUS_PENDING,
                'view_count' => 0,
                'favorite_count' => 0,
                'message_count' => 0,
            ] + $moderation->attributes($plan));

            return (string) $item->id;
        });

        $item = SecondhandItemModel::findOrFail($itemId);
        $moderation->start('secondhand', $item, $plan);
        return SecondhandItemModel::with(['category:id,name'])->findOrFail($itemId);
    }

    /**
     * 后台审核：待审核 -> 在售 / 已驳回。
     */
    public function audit(string $itemId, int $status, ?string $reason = null, string $adminId = ''): SecondhandItemModel
    {
        if (!in_array($status, [SecondhandItemModel::STATUS_ON_SALE, SecondhandItemModel::STATUS_REJECTED], true)) {
            throw new RuntimeException('审核结果无效');
        }

        $reason = trim((string) $reason);
        if ($status === SecondhandItemModel::STATUS_REJECTED) {
            if ($reason === '') {
                throw new RuntimeException('请填写驳回原因');
            }
            if (mb_strlen($reason) > 200) {
                throw new RuntimeException('驳回原因不能超过200个字');
            }
        } else {
            $reason = '';
        }

        (new ContentModerationService())->review('secondhand', $itemId, $status === SecondhandItemModel::STATUS_ON_SALE, $reason, $adminId);

        return SecondhandItemModel::with(['user', 'category'])->findOrFail($itemId);
    }

    public function offShelfByOwner(string $userId, string $itemId): SecondhandItemModel
    {
        Db::transaction(function () use ($userId, $itemId) {
            $item = $this->lockOwnedItem($userId, $itemId);
            if (!in_array((int) $item->status, [SecondhandItemModel::STATUS_PENDING, SecondhandItemModel::STATUS_ON_SALE], true)) {
                throw new RuntimeException('当前状态不可下架');
            }
            $item->status = SecondhandItemModel::STATUS_OFF_SHELF;
            $item->save();
        });

        return SecondhandItemModel::with(['category:id,name'])->findOrFail($itemId);
    }

    public function offShelfByAdmin(string $itemId): SecondhandItemModel
    {
        Db::transaction(function () use ($itemId) {
            $item = SecondhandItemModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('闲置信息不存在');
            }
            if (!in_array((int) $item->status, [SecondhandItemModel::STATUS_PENDING, SecondhandItemModel::STATUS_ON_SALE], true)) {
                throw new RuntimeException('当前状态不可下架');
            }
            $item->status = SecondhandItemModel::STATUS_OFF_SHELF;
            $item->save();
            $this->notifySystem((string) $item->user_id, "你发布的闲置《{$item->title}》已被管理员下架。");
        });

        return SecondhandItemModel::with(['user', 'category'])->findOrFail($itemId);
    }

    /**
     * 用户重新上架：必须重新审核，避免绕过审核直接展示。
     */
    public function resubmit(string $userId, string $itemId): SecondhandItemModel
    {
        UsersModel::checkUser($userId);
        $snapshot = SecondhandItemModel::where('id', $itemId)->where('user_id', $userId)->first();
        if (!$snapshot) {
            throw new RuntimeException('信息不存在或无权操作');
        }
        if (!in_array((int) $snapshot->status, [SecondhandItemModel::STATUS_OFF_SHELF, SecondhandItemModel::STATUS_REJECTED], true)) {
            throw new RuntimeException('仅已下架或已驳回的信息可以重新提交');
        }
        $version = (string) $snapshot->moderation_version;
        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $this->moderationText($snapshot->toArray() + ['contact' => (string) $snapshot->contact]), (array) $snapshot->images);

        Db::transaction(function () use ($userId, $itemId, $version, $moderation, $plan) {
            $item = $this->lockOwnedItem($userId, $itemId);
            if (!in_array((int) $item->status, [SecondhandItemModel::STATUS_OFF_SHELF, SecondhandItemModel::STATUS_REJECTED], true)) {
                throw new RuntimeException('仅已下架或已驳回的闲置可以重新上架');
            }
            if ((string) $item->moderation_version !== $version) {
                throw new RuntimeException('内容审核状态已变化，请刷新后重试');
            }
            $item->fill($moderation->attributes($plan));
            $item->status = SecondhandItemModel::STATUS_PENDING;
            $item->reject_reason = null;
            $item->save();
        });

        $item = SecondhandItemModel::findOrFail($itemId);
        $moderation->start('secondhand', $item, $plan);
        return SecondhandItemModel::with(['category:id,name'])->findOrFail($itemId);
    }

    public function markSold(string $userId, string $itemId): SecondhandItemModel
    {
        Db::transaction(function () use ($userId, $itemId) {
            $item = $this->lockOwnedItem($userId, $itemId);
            if ((int) $item->status !== SecondhandItemModel::STATUS_ON_SALE || (int) $item->moderation_status !== 1) {
                throw new RuntimeException('仅在售的闲置可以标记已售出');
            }
            $item->status = SecondhandItemModel::STATUS_SOLD;
            $item->save();
        });

        return SecondhandItemModel::with(['category:id,name'])->findOrFail($itemId);
    }

    public function deleteByOwner(string $userId, string $itemId): void
    {
        Db::transaction(function () use ($userId, $itemId) {
            $item = $this->lockOwnedItem($userId, $itemId);
            if ((int) $item->status === SecondhandItemModel::STATUS_ON_SALE) {
                throw new RuntimeException('在售的闲置请先下架再删除');
            }
            $this->deleteItemWithinTransaction($item, false);
        });
    }

    public function deleteByAdmin(string $itemId): void
    {
        Db::transaction(function () use ($itemId) {
            $item = SecondhandItemModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('闲置信息不存在');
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
            throw new RuntimeException('请选择要删除的闲置');
        }
        if (count($ids) > 100) {
            throw new RuntimeException('单次最多删除100条闲置');
        }

        Db::transaction(function () use ($ids) {
            $items = SecondhandItemModel::whereIn('id', $ids)->lockForUpdate()->get();
            foreach ($items as $item) {
                $this->deleteItemWithinTransaction($item, true);
            }
        });
    }

    /**
     * 收藏切换：对闲置行加锁，保证收藏计数与关系表一致。
     */
    public function toggleFavorite(string $userId, string $itemId): array
    {
        UsersModel::checkUser($userId);

        return Db::transaction(function () use ($userId, $itemId) {
            $item = SecondhandItemModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('闲置信息不存在或已删除');
            }
            if ((string) $item->user_id === $userId) {
                throw new RuntimeException('不能收藏自己的闲置');
            }
            if ((int) $item->status !== SecondhandItemModel::STATUS_ON_SALE || (int) $item->moderation_status !== 1) {
                throw new RuntimeException('该闲置当前不可收藏');
            }

            $favorite = SecondhandFavoriteModel::where('item_id', $itemId)
                ->where('user_id', $userId)
                ->first();

            if ($favorite) {
                $favorite->delete();
                if ((int) $item->favorite_count > 0) {
                    $item->decrement('favorite_count');
                }
                $isFavorited = false;
            } else {
                SecondhandFavoriteModel::create([
                    'item_id' => $itemId,
                    'user_id' => $userId,
                ]);
                $item->increment('favorite_count');
                $isFavorited = true;
            }

            $favoriteCount = (int) SecondhandItemModel::where('id', $itemId)->value('favorite_count');

            return [
                'is_favorited' => $isFavorited,
                'favorite_count' => $favoriteCount,
            ];
        });
    }

    /**
     * 公开列表：只展示在售信息。
     */
    public function listOnSale(array $filters, int $pageSize)
    {
        $query = SecondhandItemModel::query()
            ->with(['user:id,nickname,avatar', 'category:id,name,icon'])
            ->where('status', SecondhandItemModel::STATUS_ON_SALE)
            ->where('moderation_status', 1);

        $categoryId = trim((string) ($filters['category_id'] ?? ''));
        if ($categoryId !== '') {
            $query->where('category_id', $categoryId);
        }

        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            if (mb_strlen($keyword) > 30) {
                $keyword = mb_substr($keyword, 0, 30);
            }
            $escaped = addcslashes($keyword, '%_\\');
            $query->where(function ($sub) use ($escaped) {
                $sub->where('title', 'like', "%{$escaped}%")
                    ->orWhere('content', 'like', "%{$escaped}%");
            });
        }

        $tradeMode = (int) ($filters['trade_mode'] ?? 0);
        if (isset(SecondhandItemModel::$tradeModeMap[$tradeMode])) {
            $query->where('trade_mode', $tradeMode);
        }

        $sort = trim((string) ($filters['sort'] ?? 'latest'));
        if ($sort === 'price_asc') {
            $query->orderBy('price', 'asc')->orderBy('created_at', 'desc');
        } elseif ($sort === 'price_desc') {
            $query->orderBy('price', 'desc')->orderBy('created_at', 'desc');
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query->paginate($pageSize);
    }

    /**
     * 我的闲置：按状态筛选，非公开范围。
     */
    public function listMine(string $userId, array $filters, int $pageSize)
    {
        $query = SecondhandItemModel::query()
            ->with(['category:id,name,icon'])
            ->where('user_id', $userId);

        $status = (int) ($filters['status'] ?? 0);
        if (isset(SecondhandItemModel::$statusMap[$status])) {
            $query->where('status', $status);
        }

        return $query->orderBy('created_at', 'desc')->paginate($pageSize);
    }

    /**
     * 详情可见性：非本人在售/已售出可看；其余状态仅本人可见。
     * 联系方式只对本人或登录访客（在售）返回。
     */
    public function getVisibleItem(string $itemId, ?string $viewerId): array
    {
        $item = SecondhandItemModel::with([
            'user:id,nickname,avatar,sn',
            'category:id,name,icon',
        ])->find($itemId);

        if (!$item) {
            throw new RuntimeException('闲置信息不存在或已删除');
        }

        $isOwner = $viewerId !== null && (string) $item->user_id === $viewerId;
        $status = (int) $item->status;
        $isPublicStatus = in_array($status, [
            SecondhandItemModel::STATUS_ON_SALE,
            SecondhandItemModel::STATUS_SOLD,
        ], true);

        $isPublicStatus = $isPublicStatus && (int) $item->moderation_status === 1;

        if (!$isOwner && !$isPublicStatus) {
            throw new RuntimeException('该闲置不存在或已下架');
        }

        $isFavorited = false;
        if ($viewerId !== null) {
            $isFavorited = SecondhandFavoriteModel::where('item_id', $itemId)
                ->where('user_id', $viewerId)
                ->exists();
        }

        // 浏览量只在非本人查看公开状态时累加，避免发布者刷新刷量
        if (!$isOwner && $isPublicStatus) {
            SecondhandItemModel::where('id', $itemId)->increment('view_count');
            $item->view_count = (int) $item->view_count + 1;
        }

        $showContact = $isOwner || ($viewerId !== null && $status === SecondhandItemModel::STATUS_ON_SALE);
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
        return SecondhandFavoriteModel::query()
            ->with([
                'item' => function ($query) {
                    $query->with(['category:id,name,icon', 'user:id,nickname,avatar'])
                        ->where('moderation_status', 1)
                        ->whereIn('status', [
                            SecondhandItemModel::STATUS_ON_SALE,
                            SecondhandItemModel::STATUS_SOLD,
                        ]);
                },
            ])
            ->where('user_id', $userId)
            ->whereHas('item', function ($query) {
                $query->where('moderation_status', 1)
                        ->whereIn('status', [
                    SecondhandItemModel::STATUS_ON_SALE,
                    SecondhandItemModel::STATUS_SOLD,
                ]);
            })
            ->orderBy('created_at', 'desc')
            ->paginate($pageSize);
    }

    /**
     * 发送咨询留言：只能在售状态下联系卖家，且不能给自己留言。
     */
    public function sendMessage(string $userId, string $itemId, string $content): SecondhandMessageModel
    {
        UsersModel::checkUser($userId);
        $content = $this->normalizeMessageContent($content);

        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $content, [], 2);

        $messageId = Db::transaction(function () use ($userId, $itemId, $content, $moderation, $plan) {
            $item = SecondhandItemModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('闲置信息不存在或已删除');
            }
            if ((string) $item->user_id === $userId) {
                throw new RuntimeException('不能给自己发布的闲置留言');
            }
            if ((int) $item->status !== SecondhandItemModel::STATUS_ON_SALE || (int) $item->moderation_status !== 1) {
                throw new RuntimeException('该闲置当前不可留言');
            }

            $message = SecondhandMessageModel::create([
                'item_id' => $itemId,
                'from_user_id' => $userId,
                'to_user_id' => (string) $item->user_id,
                'content' => $content,
                'is_read' => 0,
            ] + $moderation->attributes($plan));

            return (string) $message->id;
        });

        $message = SecondhandMessageModel::findOrFail($messageId);
        $moderation->start('secondhand_message', $message, $plan);
        return SecondhandMessageModel::with($this->messageRelations($userId))
            ->findOrFail($messageId);
    }

    public function replyMessage(string $userId, string $messageId, string $content): SecondhandMessageModel
    {
        UsersModel::checkUser($userId);
        $content = $this->normalizeMessageContent($content);

        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $content, [], 2);

        $originalSnapshot = SecondhandMessageModel::where('id', $messageId)->first(['id', 'item_id']);
        if (!$originalSnapshot) {
            throw new RuntimeException('留言不存在或已删除');
        }
        $itemId = (string) $originalSnapshot->item_id;

        $replyId = Db::transaction(function () use ($userId, $messageId, $itemId, $content, $moderation, $plan) {
            $item = SecondhandItemModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('关联的闲置信息不存在或已删除');
            }
            if ((int) $item->status !== SecondhandItemModel::STATUS_ON_SALE || (int) $item->moderation_status !== 1) {
                throw new RuntimeException('关联的闲置信息当前不可回复');
            }

            // 与发送留言、后台删除留言保持同一锁顺序：先锁闲置，再锁留言。
            $original = SecondhandMessageModel::where('id', $messageId)->lockForUpdate()->first();
            if (!$original || (string) $original->item_id !== $itemId) {
                throw new RuntimeException('留言不存在或已删除');
            }
            if ((int) $original->moderation_status !== 1) {
                throw new RuntimeException('仅审核通过的留言可以回复');
            }
            if ((string) $original->to_user_id !== $userId) {
                throw new RuntimeException('只能回复发给自己的留言');
            }

            $reply = SecondhandMessageModel::create([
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

        $reply = SecondhandMessageModel::findOrFail($replyId);
        $moderation->start('secondhand_message', $reply, $plan);
        return SecondhandMessageModel::with($this->messageRelations($userId))
            ->findOrFail($replyId);
    }

    /**
     * 留言列表：传 item_id 时为卖家查看该闲置下全部留言；否则查看与我相关（发出/收到）的留言。
     * 当前页中收到的未读留言会置为已读。
     */
    public function listMessages(string $userId, ?string $itemId, int $pageSize)
    {
        if ($itemId !== null && $itemId !== '') {
            $item = SecondhandItemModel::find($itemId);
            if (!$item || (string) $item->user_id !== $userId) {
                throw new RuntimeException('无权查看该闲置的留言');
            }
            $query = SecondhandMessageModel::query()->where('item_id', $itemId);
        } else {
            $query = SecondhandMessageModel::query()->where(function ($sub) use ($userId) {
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
            SecondhandMessageModel::whereIn('id', $unreadIds)->update(['is_read' => 1]);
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
        $item = SecondhandItemModel::find($itemId);
        if (!$item || (string) $item->user_id !== $userId) {
            throw new RuntimeException('只能检测自己发布的信息图片');
        }
        // 保留旧客户端入口；发布/重审已由统一审核服务建单，不能重复提交图片。
    }

    private function lockOwnedItem(string $userId, string $itemId): SecondhandItemModel
    {
        $item = SecondhandItemModel::where('id', $itemId)->lockForUpdate()->first();
        if (!$item) {
            throw new RuntimeException('闲置信息不存在');
        }
        if ((string) $item->user_id !== $userId) {
            throw new RuntimeException('无权操作该闲置');
        }

        return $item;
    }

    private function deleteItemWithinTransaction(SecondhandItemModel $item, bool $notifyAuthor): void
    {
        $itemId = (string) $item->id;
        $userId = trim((string) $item->user_id);
        $title = trim((string) $item->title);

        SecondhandFavoriteModel::where('item_id', $itemId)->delete();
        SecondhandMessageModel::where('item_id', $itemId)->delete();
        MediaCheckTaskModel::where('target_type', MediaCheckTaskModel::TARGET_SECONDHAND_IMAGE)
            ->where('target_id', $itemId)
            ->delete();
        $item->delete();

        if ($notifyAuthor && $userId !== '') {
            $this->notifySystem($userId, "你发布的闲置《{$title}》已被管理员删除。");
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
            (string) ($data['contact'] ?? ''),
            (string) ($data['region_text'] ?? ''),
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
        $categoryId = trim((string) ($payload['category_id'] ?? ''));
        $priceRaw = $payload['price'] ?? null;
        $condition = (int) ($payload['condition_level'] ?? 0);
        $tradeMode = (int) ($payload['trade_mode'] ?? 0);
        $regionCode = trim((string) ($payload['region_code'] ?? ''));
        $contact = preg_replace('/\s+/u', ' ', trim((string) ($payload['contact'] ?? '')));

        if (mb_strlen($title) < 2 || mb_strlen($title) > 30) {
            throw new RuntimeException('标题需为2-30个字');
        }
        if (mb_strlen($content) < 5 || mb_strlen($content) > 1000) {
            throw new RuntimeException('描述需为5-1000个字');
        }
        if (!is_numeric($priceRaw) || (float) $priceRaw != (int) $priceRaw) {
            throw new RuntimeException('价格格式不正确');
        }
        $price = (int) $priceRaw;
        if ($price < 1 || $price > 99999999) {
            throw new RuntimeException('价格需在0.01元至999999.99元之间');
        }
        if (!isset(SecondhandItemModel::$conditionMap[$condition])) {
            throw new RuntimeException('成色选择不正确');
        }
        if (!isset(SecondhandItemModel::$tradeModeMap[$tradeMode])) {
            throw new RuntimeException('交易方式选择不正确');
        }
        if ($categoryId === '' || !SecondhandCategoryModel::where('id', $categoryId)->where('status', 1)->exists()) {
            throw new RuntimeException('所选分类不存在或已停用');
        }

        $images = $this->normalizeImages($payload['images'] ?? []);
        if (count($images) < 1 || count($images) > 9) {
            throw new RuntimeException('请上传1-9张闲置图片');
        }
        $imageTags = (new ImageTagService())->normalizeMap($payload['image_tags'] ?? [], $images);

        if ($regionCode === '') {
            throw new RuntimeException('请选择所在地区');
        }
        try {
            $regionText = (new RegionService())->getRegionName($regionCode);
        } catch (BusinessException $e) {
            throw new RuntimeException($e->getMessage());
        }
        if (mb_strlen($regionText) > 100) {
            throw new RuntimeException('所在地区名称过长');
        }

        if ($contact === null || mb_strlen($contact) < 2 || mb_strlen($contact) > 60) {
            throw new RuntimeException('请填写2-60个字的联系方式');
        }

        return [
            'category_id' => $categoryId,
            'title' => $title,
            'content' => $content,
            'price' => $price,
            'condition_level' => $condition,
            'images' => $images,
            'image_tags' => $imageTags,
            'region_code' => $regionCode,
            'region_text' => $regionText,
            'trade_mode' => $tradeMode,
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
