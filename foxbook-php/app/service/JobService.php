<?php

namespace app\service;

use app\model\MediaCheckTaskModel;
use app\model\MessageModel;
use app\model\JobFavoriteModel;
use app\model\JobMessageModel;
use app\model\JobApplicationModel;
use app\model\JobModel;
use app\model\UsersModel;
use RuntimeException;
use support\Db;

class JobService
{
    /**
     * 发布招聘信息：进入待审核，由后台审核通过后才对外展示。
     */
    public function publish(string $userId, array $payload): JobModel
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

            $item = JobModel::create([
                'user_id' => $userId,
                'type' => $normalized['type'],
                'category' => $normalized['category'],
                'title' => $normalized['title'],
                'company' => $normalized['company'],
                'location' => $normalized['location'],
                'salary' => $normalized['salary'],
                'salary_unit' => $normalized['salary_unit'],
                'headcount' => $normalized['headcount'],
                'work_time' => $normalized['work_time'],
                'content' => $normalized['content'],
                'images' => $normalized['images'],
                'image_tags' => $normalized['image_tags'],
                'contact' => $normalized['contact'],
                'status' => JobModel::STATUS_PENDING,
                'view_count' => 0,
                'favorite_count' => 0,
                'message_count' => 0,
                'apply_count' => 0,
            ] + $moderation->attributes($plan));

            return (string) $item->id;
        });

        $item = JobModel::findOrFail($itemId);
        $moderation->start('job', $item, $plan);
        return JobModel::findOrFail($itemId);
    }

    /**
     * 后台审核：待审核 -> 招聘中 / 已驳回。
     */
    public function audit(string $itemId, int $status, ?string $reason = null, string $adminId = ''): JobModel
    {
        if (!in_array($status, [JobModel::STATUS_ACTIVE, JobModel::STATUS_REJECTED], true)) {
            throw new RuntimeException('审核结果无效');
        }

        $reason = trim((string) $reason);
        if ($status === JobModel::STATUS_REJECTED) {
            if ($reason === '') {
                throw new RuntimeException('请填写驳回原因');
            }
            if (mb_strlen($reason) > 200) {
                throw new RuntimeException('驳回原因不能超过200个字');
            }
        } else {
            $reason = '';
        }

        (new ContentModerationService())->review('job', $itemId, $status === JobModel::STATUS_ACTIVE, $reason, $adminId);

        return JobModel::with(['user'])->findOrFail($itemId);
    }

    public function offShelfByOwner(string $userId, string $itemId): JobModel
    {
        Db::transaction(function () use ($userId, $itemId) {
            $item = $this->lockOwnedItem($userId, $itemId);
            if (!in_array((int) $item->status, [JobModel::STATUS_PENDING, JobModel::STATUS_ACTIVE], true)) {
                throw new RuntimeException('当前状态不可下架');
            }
            $item->status = JobModel::STATUS_OFF_SHELF;
            $item->save();
        });

        return JobModel::findOrFail($itemId);
    }

    public function offShelfByAdmin(string $itemId): JobModel
    {
        Db::transaction(function () use ($itemId) {
            $item = JobModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('招聘信息不存在');
            }
            if (!in_array((int) $item->status, [JobModel::STATUS_PENDING, JobModel::STATUS_ACTIVE], true)) {
                throw new RuntimeException('当前状态不可下架');
            }
            $item->status = JobModel::STATUS_OFF_SHELF;
            $item->save();
            $this->notifySystem((string) $item->user_id, "你发布的招聘信息《{$item->title}》已被管理员下架。");
        });

        return JobModel::with(['user'])->findOrFail($itemId);
    }

    /**
     * 用户重新上架：必须重新审核，避免绕过审核直接展示。
     */
    public function resubmit(string $userId, string $itemId): JobModel
    {
        UsersModel::checkUser($userId);
        $snapshot = JobModel::where('id', $itemId)->where('user_id', $userId)->first();
        if (!$snapshot) {
            throw new RuntimeException('信息不存在或无权操作');
        }
        if (!in_array((int) $snapshot->status, [JobModel::STATUS_OFF_SHELF, JobModel::STATUS_REJECTED], true)) {
            throw new RuntimeException('仅已下架或已驳回的信息可以重新提交');
        }
        $version = (string) $snapshot->moderation_version;
        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $this->moderationText($snapshot->toArray() + ['contact' => (string) $snapshot->contact]), (array) $snapshot->images);

        Db::transaction(function () use ($userId, $itemId, $version, $moderation, $plan) {
            $item = $this->lockOwnedItem($userId, $itemId);
            if (!in_array((int) $item->status, [JobModel::STATUS_OFF_SHELF, JobModel::STATUS_REJECTED], true)) {
                throw new RuntimeException('仅已下架或已驳回的招聘可以重新上架');
            }
            if ((string) $item->moderation_version !== $version) {
                throw new RuntimeException('内容审核状态已变化，请刷新后重试');
            }
            $item->fill($moderation->attributes($plan));
            $item->status = JobModel::STATUS_PENDING;
            $item->reject_reason = null;
            $item->save();
        });

        $item = JobModel::findOrFail($itemId);
        $moderation->start('job', $item, $plan);
        return JobModel::findOrFail($itemId);
    }

    public function finishJob(string $userId, string $itemId): JobModel
    {
        Db::transaction(function () use ($userId, $itemId) {
            $item = $this->lockOwnedItem($userId, $itemId);
            if ((int) $item->status !== JobModel::STATUS_ACTIVE || (int) $item->moderation_status !== 1) {
                throw new RuntimeException('仅招聘中的信息可以标记结束');
            }
            $item->status = JobModel::STATUS_FINISHED;
            $item->save();
        });

        return JobModel::findOrFail($itemId);
    }

    public function deleteByOwner(string $userId, string $itemId): void
    {
        Db::transaction(function () use ($userId, $itemId) {
            $item = $this->lockOwnedItem($userId, $itemId);
            if ((int) $item->status === JobModel::STATUS_ACTIVE) {
                throw new RuntimeException('招聘中的信息请先下架再删除');
            }
            $this->deleteItemWithinTransaction($item, false);
        });
    }

    public function deleteByAdmin(string $itemId): void
    {
        Db::transaction(function () use ($itemId) {
            $item = JobModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('招聘信息不存在');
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
            throw new RuntimeException('请选择要删除的招聘信息');
        }
        if (count($ids) > 100) {
            throw new RuntimeException('单次最多删除100条招聘信息');
        }

        Db::transaction(function () use ($ids) {
            $items = JobModel::whereIn('id', $ids)->lockForUpdate()->get();
            foreach ($items as $item) {
                $this->deleteItemWithinTransaction($item, true);
            }
        });
    }

    /**
     * 收藏切换：对招聘行加锁，保证收藏计数与关系表一致。
     */
    public function toggleFavorite(string $userId, string $itemId): array
    {
        UsersModel::checkUser($userId);

        return Db::transaction(function () use ($userId, $itemId) {
            $item = JobModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('招聘信息不存在或已删除');
            }
            if ((string) $item->user_id === $userId) {
                throw new RuntimeException('不能收藏自己的招聘信息');
            }
            $favorite = JobFavoriteModel::where('item_id', $itemId)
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
                if ((int) $item->status !== JobModel::STATUS_ACTIVE || (int) $item->moderation_status !== 1) {
                    throw new RuntimeException('该招聘当前不可收藏');
                }
                JobFavoriteModel::create([
                    'item_id' => $itemId,
                    'user_id' => $userId,
                ]);
                $item->increment('favorite_count');
                $isFavorited = true;
            }

            $favoriteCount = (int) JobModel::where('id', $itemId)->value('favorite_count');

            return [
                'is_favorited' => $isFavorited,
                'favorite_count' => $favoriteCount,
            ];
        });
    }

    /**
     * 公开列表：只展示招聘中的信息。
     */
    public function listActive(array $filters, int $pageSize)
    {
        $query = JobModel::query()
            ->with(['user:id,nickname,avatar'])
            ->where('status', JobModel::STATUS_ACTIVE)
            ->where('moderation_status', 1);

        $type = (int) ($filters['type'] ?? 0);
        if (isset(JobModel::$typeMap[$type])) {
            $query->where('type', $type);
        }

        $category = (int) ($filters['category'] ?? 0);
        if (isset(JobModel::$categoryMap[$category])) {
            $query->where('category', $category);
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
                    ->orWhere('company', 'like', "%{$escaped}%")
                    ->orWhere('location', 'like', "%{$escaped}%");
            });
        }

        $sort = trim((string) ($filters['sort'] ?? 'latest'));
        if ($sort === 'salary_desc') {
            $query->orderByRaw('CASE WHEN salary = 0 THEN 1 ELSE 0 END')->orderBy('salary', 'desc')->orderBy('created_at', 'desc');
        } elseif ($sort === 'salary_asc') {
            $query->orderByRaw('CASE WHEN salary = 0 THEN 1 ELSE 0 END')->orderBy('salary', 'asc')->orderBy('created_at', 'desc');
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query->paginate($pageSize);
    }

    /**
     * 我的招聘：按状态筛选，非公开范围。
     */
    public function listMine(string $userId, array $filters, int $pageSize)
    {
        $query = JobModel::query()->where('user_id', $userId);

        $status = (int) ($filters['status'] ?? 0);
        if (isset(JobModel::$statusMap[$status])) {
            $query->where('status', $status);
        }

        return $query->orderBy('created_at', 'desc')->paginate($pageSize);
    }

    /**
     * 详情可见性：非本人招聘中/已结束可看；其余状态仅本人可见。
     * 联系方式只对本人或登录访客（招聘中）返回。
     */
    public function getVisibleItem(string $itemId, ?string $viewerId): array
    {
        $item = JobModel::with(['user:id,nickname,avatar,sn'])->find($itemId);

        if (!$item) {
            throw new RuntimeException('招聘信息不存在或已删除');
        }

        $isOwner = $viewerId !== null && (string) $item->user_id === $viewerId;
        $status = (int) $item->status;
        $isPublicStatus = in_array($status, [
            JobModel::STATUS_ACTIVE,
            JobModel::STATUS_FINISHED,
        ], true);

        $isPublicStatus = $isPublicStatus && (int) $item->moderation_status === 1;

        if (!$isOwner && !$isPublicStatus) {
            throw new RuntimeException('该招聘信息不存在或已下架');
        }

        $isFavorited = false;
        if ($viewerId !== null) {
            $isFavorited = JobFavoriteModel::where('item_id', $itemId)
                ->where('user_id', $viewerId)
                ->exists();
        }

        // 浏览量只在非本人查看公开状态时累加，避免发布者刷新刷量
        if (!$isOwner && $isPublicStatus) {
            JobModel::where('id', $itemId)->increment('view_count');
            $item->view_count = (int) $item->view_count + 1;
        }

        $showContact = $isOwner || ($viewerId !== null && $status === JobModel::STATUS_ACTIVE);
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
        return JobFavoriteModel::query()
            ->with([
                'item' => function ($query) {
                    $query->with(['user:id,nickname,avatar'])
                        ->where('moderation_status', 1)
                        ->whereIn('status', [
                            JobModel::STATUS_ACTIVE,
                            JobModel::STATUS_FINISHED,
                        ]);
                },
            ])
            ->where('user_id', $userId)
            ->whereHas('item', function ($query) {
                $query->where('moderation_status', 1)
                        ->whereIn('status', [
                    JobModel::STATUS_ACTIVE,
                    JobModel::STATUS_FINISHED,
                ]);
            })
            ->orderBy('created_at', 'desc')
            ->paginate($pageSize);
    }

    /**
     * 发送咨询留言：只能在招聘中状态下联系发布者，且不能给自己留言。
     */
    public function sendMessage(string $userId, string $itemId, string $content): JobMessageModel
    {
        UsersModel::checkUser($userId);
        $content = $this->normalizeMessageContent($content);

        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $content, [], 2);

        $messageId = Db::transaction(function () use ($userId, $itemId, $content, $moderation, $plan) {
            $item = JobModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('招聘信息不存在或已删除');
            }
            if ((string) $item->user_id === $userId) {
                throw new RuntimeException('不能给自己发布的招聘留言');
            }
            if ((int) $item->status !== JobModel::STATUS_ACTIVE || (int) $item->moderation_status !== 1) {
                throw new RuntimeException('该招聘当前不可留言');
            }

            $message = JobMessageModel::create([
                'item_id' => $itemId,
                'from_user_id' => $userId,
                'to_user_id' => (string) $item->user_id,
                'content' => $content,
                'is_read' => 0,
            ] + $moderation->attributes($plan));

            return (string) $message->id;
        });

        $message = JobMessageModel::findOrFail($messageId);
        $moderation->start('job_message', $message, $plan);
        return JobMessageModel::with($this->messageRelations($userId))
            ->findOrFail($messageId);
    }

    public function replyMessage(string $userId, string $messageId, string $content): JobMessageModel
    {
        UsersModel::checkUser($userId);
        $content = $this->normalizeMessageContent($content);

        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $content, [], 2);

        $originalSnapshot = JobMessageModel::where('id', $messageId)->first(['id', 'item_id']);
        if (!$originalSnapshot) {
            throw new RuntimeException('留言不存在或已删除');
        }
        $itemId = (string) $originalSnapshot->item_id;

        $replyId = Db::transaction(function () use ($userId, $messageId, $itemId, $content, $moderation, $plan) {
            $item = JobModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('关联的招聘信息不存在或已删除');
            }
            if ((int) $item->status !== JobModel::STATUS_ACTIVE || (int) $item->moderation_status !== 1) {
                throw new RuntimeException('关联的招聘当前不可回复');
            }

            // 与发送留言、后台删除留言保持同一锁顺序：先锁信息，再锁留言。
            $original = JobMessageModel::where('id', $messageId)->lockForUpdate()->first();
            if (!$original || (string) $original->item_id !== $itemId) {
                throw new RuntimeException('留言不存在或已删除');
            }
            if ((int) $original->moderation_status !== 1) {
                throw new RuntimeException('仅审核通过的留言可以回复');
            }
            if ((string) $original->to_user_id !== $userId) {
                throw new RuntimeException('只能回复发给自己的留言');
            }

            $reply = JobMessageModel::create([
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

        $reply = JobMessageModel::findOrFail($replyId);
        $moderation->start('job_message', $reply, $plan);
        return JobMessageModel::with($this->messageRelations($userId))
            ->findOrFail($replyId);
    }

    /**
     * 留言列表：传 item_id 时为发布者查看该信息下全部留言；否则查看与我相关（发出/收到）的留言。
     * 当前页中收到的未读留言会置为已读。
     */
    public function listMessages(string $userId, ?string $itemId, int $pageSize)
    {
        if ($itemId !== null && $itemId !== '') {
            $item = JobModel::find($itemId);
            if (!$item || (string) $item->user_id !== $userId) {
                throw new RuntimeException('无权查看该招聘信息的留言');
            }
            $query = JobMessageModel::query()->where('item_id', $itemId);
        } else {
            $query = JobMessageModel::query()->where(function ($sub) use ($userId) {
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
            JobMessageModel::whereIn('id', $unreadIds)->update(['is_read' => 1]);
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
        $item = JobModel::find($itemId);
        if (!$item || (string) $item->user_id !== $userId) {
            throw new RuntimeException('只能检测自己发布的信息图片');
        }
        // 保留旧客户端入口；发布/重审已由统一审核服务建单，不能重复提交图片。
    }

    /**
     * 用户报名：同一用户对同一岗位只能报名一次，招聘方在「报名管理」处理。
     */
    public function apply(string $userId, string $itemId, array $payload): JobApplicationModel
    {
        $user = UsersModel::checkUser($userId);
        $name = preg_replace('/\s+/u', ' ', trim((string) ($payload['name'] ?? '')));
        $phone = preg_replace('/\s+/u', '', trim((string) ($payload['phone'] ?? '')));
        $intro = trim((string) ($payload['intro'] ?? ''));

        if ($name === null || mb_strlen($name) < 2 || mb_strlen($name) > 30) {
            throw new RuntimeException('请填写2-30个字的姓名');
        }
        if ($phone === null || !preg_match('/^[0-9+\-]{6,20}$/', $phone)) {
            throw new RuntimeException('请填写正确的联系电话');
        }
        if (mb_strlen($intro) > 300) {
            throw new RuntimeException('自我介绍不能超过300个字');
        }

        (new SensitiveWordService())->assertAllowed(implode("\n", [$name, $phone, $intro]));
        if (!empty($user->openid)) {
            $securityText = trim(implode("\n", array_filter([
                (string) $user->nickname,
                $name,
                $intro,
            ])));
            (new WeChatMnpService())->msgSecCheck($user->openid, $securityText);
        }

        $applicationId = Db::transaction(function () use ($userId, $itemId, $name, $phone, $intro, $user) {
            $item = JobModel::where('id', $itemId)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('招聘信息不存在或已删除');
            }
            if ((string) $item->user_id === $userId) {
                throw new RuntimeException('不能报名自己发布的招聘信息');
            }
            if ((int) $item->status !== JobModel::STATUS_ACTIVE || (int) $item->moderation_status !== 1) {
                throw new RuntimeException('该招聘当前不在招聘中，无法报名');
            }
            $exists = JobApplicationModel::where('job_id', $itemId)->where('user_id', $userId)->exists();
            if ($exists) {
                throw new RuntimeException('你已报名该岗位，请勿重复提交');
            }
            $application = JobApplicationModel::create([
                'job_id' => $itemId,
                'user_id' => $userId,
                'employer_id' => (string) $item->user_id,
                'name' => $name,
                'phone' => $phone,
                'intro' => $intro,
                'status' => JobApplicationModel::STATUS_PENDING,
            ]);
            JobModel::where('id', $itemId)->increment('apply_count');
            $this->notifySystem(
                (string) $item->user_id,
                "{$user->nickname} 报名了你发布的招聘《{$item->title}》，请到招聘管理查看。"
            );
            return (string) $application->id;
        });

        return JobApplicationModel::with(['job:id,title,company,images,status', 'user:id,nickname,avatar'])
            ->findOrFail($applicationId);
    }

    /**
     * 招聘方处理报名：合适 / 不合适；仅能处理一次，同时通知报名人。
     */
    public function handleApplication(string $userId, string $applicationId, int $status): JobApplicationModel
    {
        if (!in_array($status, [JobApplicationModel::STATUS_ACCEPTED, JobApplicationModel::STATUS_REJECTED], true)) {
            throw new RuntimeException('处理结果选择不正确');
        }

        Db::transaction(function () use ($userId, $applicationId, $status) {
            $application = JobApplicationModel::where('id', $applicationId)->lockForUpdate()->first();
            if (!$application) {
                throw new RuntimeException('报名记录不存在或已删除');
            }
            if ((string) $application->employer_id !== $userId) {
                throw new RuntimeException('只能处理自己发布的招聘报名');
            }
            if ((int) $application->status !== JobApplicationModel::STATUS_PENDING) {
                throw new RuntimeException('该报名已处理过了');
            }
            $item = JobModel::where('id', $application->job_id)->lockForUpdate()->first();
            if (!$item) {
                throw new RuntimeException('招聘信息不存在或已删除');
            }
            if ($status === JobApplicationModel::STATUS_ACCEPTED && ((int) $item->status !== JobModel::STATUS_ACTIVE || (int) $item->moderation_status !== 1)) {
                throw new RuntimeException('该招聘当前不在招聘中，不能标记为合适');
            }
            $application->status = $status;
            $application->save();

            $text = $status === JobApplicationModel::STATUS_ACCEPTED
                ? "你报名的《{$item->title}》已被招聘方标记为合适，请保持电话畅通。"
                : "你报名的《{$item->title}》招聘方已标记为不合适，感谢你的关注。";
            $this->notifySystem((string) $application->user_id, $text);
        });

        return JobApplicationModel::with(['job:id,title,company,images,status', 'user:id,nickname,avatar', 'employer:id,nickname,avatar'])
            ->findOrFail($applicationId);
    }

    /**
     * 报名列表：传 item_id 时查看该岗位的所有报名（仅招聘方本人），否则查看我发出的报名。
     */
    public function listApplications(string $userId, ?string $itemId, int $pageSize)
    {
        if ($itemId !== null && $itemId !== '') {
            $item = JobModel::find($itemId);
            if (!$item || (string) $item->user_id !== $userId) {
                throw new RuntimeException('无权查看该招聘信息的报名');
            }
            $query = JobApplicationModel::query()->where('job_id', $itemId);
        } else {
            $query = JobApplicationModel::query()->where('user_id', $userId);
        }

        $paginate = $query
            ->with(['job:id,title,company,location,salary,salary_unit,images,status', 'user:id,nickname,avatar', 'employer:id,nickname,avatar'])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($pageSize);

        foreach ($paginate->items() as $record) {
            $record->setAttribute('is_mine', (string) $record->user_id === $userId);
            $record->setAttribute('can_handle', (string) $record->employer_id === $userId);
        }

        return $paginate;
    }

    private function lockOwnedItem(string $userId, string $itemId): JobModel
    {
        $item = JobModel::where('id', $itemId)->lockForUpdate()->first();
        if (!$item) {
            throw new RuntimeException('招聘信息不存在');
        }
        if ((string) $item->user_id !== $userId) {
            throw new RuntimeException('无权操作该招聘信息');
        }

        return $item;
    }

    private function deleteItemWithinTransaction(JobModel $item, bool $notifyAuthor): void
    {
        $itemId = (string) $item->id;
        $userId = trim((string) $item->user_id);
        $title = trim((string) $item->title);

        JobFavoriteModel::where('item_id', $itemId)->delete();
        JobMessageModel::where('item_id', $itemId)->delete();
        JobApplicationModel::where('job_id', $itemId)->delete();
        MediaCheckTaskModel::where('target_type', MediaCheckTaskModel::TARGET_JOB_IMAGE)
            ->where('target_id', $itemId)
            ->delete();
        $item->delete();

        if ($notifyAuthor && $userId !== '') {
            $this->notifySystem($userId, "你发布的招聘信息《{$title}》已被管理员删除。");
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
            (string) ($data['company'] ?? ''),
            (string) ($data['location'] ?? ''),
            (string) ($data['work_time'] ?? ''),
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
        $category = (int) ($payload['category'] ?? 0);
        $company = trim((string) ($payload['company'] ?? ''));
        $location = trim((string) ($payload['location'] ?? ''));
        $headcountRaw = $payload['headcount'] ?? 1;
        $salaryRaw = $payload['salary'] ?? 0;
        $salaryUnit = (int) ($payload['salary_unit'] ?? JobModel::SALARY_NEGOTIABLE);
        $workTime = preg_replace('/\s+/u', ' ', trim((string) ($payload['work_time'] ?? '')));
        $contact = preg_replace('/\s+/u', ' ', trim((string) ($payload['contact'] ?? '')));

        if (!isset(JobModel::$typeMap[$type])) {
            throw new RuntimeException('招聘类型选择不正确');
        }
        if (!isset(JobModel::$categoryMap[$category])) {
            throw new RuntimeException('岗位类别选择不正确');
        }
        if (mb_strlen($title) < 2 || mb_strlen($title) > 30) {
            throw new RuntimeException('岗位标题需为2-30个字');
        }
        if (mb_strlen($company) < 2 || mb_strlen($company) > 40) {
            throw new RuntimeException('招聘单位需为2-40个字');
        }
        if (mb_strlen($location) < 2 || mb_strlen($location) > 40) {
            throw new RuntimeException('工作地点需为2-40个字');
        }
        if (mb_strlen($content) < 10 || mb_strlen($content) > 2000) {
            throw new RuntimeException('岗位说明需为10-2000个字');
        }
        if (!is_numeric($headcountRaw) || (float) $headcountRaw != (int) $headcountRaw) {
            throw new RuntimeException('招聘人数格式不正确');
        }
        $headcount = (int) $headcountRaw;
        if ($headcount < 1 || $headcount > 99) {
            throw new RuntimeException('招聘人数需为1-99人');
        }
        if (!isset(JobModel::$salaryUnitMap[$salaryUnit])) {
            throw new RuntimeException('薪资方式选择不正确');
        }
        if ($salaryUnit === JobModel::SALARY_NEGOTIABLE) {
            $salary = 0;
        } else {
            if (!is_numeric($salaryRaw) || (float) $salaryRaw != (int) $salaryRaw) {
                throw new RuntimeException('薪资格式不正确');
            }
            $salary = (int) $salaryRaw;
            if ($salary < 1 || $salary > 99999999) {
                throw new RuntimeException('薪资需在0.01元至999999.99元之间');
            }
        }
        if ($workTime !== null && mb_strlen($workTime) > 60) {
            throw new RuntimeException('工作时间说明不能超过60个字');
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
            'category' => $category,
            'title' => $title,
            'company' => $company,
            'location' => $location,
            'salary' => $salary,
            'salary_unit' => $salaryUnit,
            'headcount' => $headcount,
            'work_time' => $workTime ?? '',
            'content' => $content,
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
