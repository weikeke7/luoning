<?php

/**
 * 作者：云喵软件开发工作室
 * 官网：https://www.meoyun.com
 */

namespace app\api\controller;

use app\model\ActivityMessageModel;
use app\model\MessageModel;
use app\model\PostModel;
use app\service\ActivityMessageService;
use app\service\MessageService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use support\exception\BusinessException;
use support\Request;
use support\Response;

/**
 * 消息控制器
 */
class Message extends BaseApi
{
    /**
     * 验证消息类型参数
     *
     * @param array $data
     * @return array
     * @throws ValidationException
     */
    private function validateTypeParam(array $data): array
    {
        $validTypes = [
            MessageModel::TYPE_LIKE,
            MessageModel::TYPE_FAVORITE,
            MessageModel::TYPE_COMMENT,
            MessageModel::TYPE_FOLLOW,
            MessageModel::TYPE_SYSTEM,
            MessageModel::TYPE_ACTIVITY,
        ];

        return v::input($data, [
            'type' => v::optional(
                v::oneOf(
                    // 单个整数类型
                    v::intType()->in($validTypes),
                    // 整数数组类型
                    v::arrayType()->each(v::intType()->in($validTypes))
                )
            )->setName('消息类型')
        ]);
    }

    /**
     * 构建未读消息查询
     *
     * @param string $userId
     * @param int|array|null $type
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function buildUnreadQuery(string $userId, int|array|null $type = null)
    {
        $query = MessageModel::where('to_user_id', $userId)->where('is_read', 0);
        $this->applyVisibleActivityScope($query);
        $query->where(function ($query) {
            $query->whereDoesntHave('post')
                ->orWhereHas('post', static fn ($post) => $post->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF));
        });
        $this->applyTypeFilter($query, $type);

        return $query;
    }

    /**
     * 未带 token 时允许匿名读取未读统计；带了 token 仍然要保留登录态校验。
     */
    private function resolveOptionalUserId(Request $request): ?string
    {
        $token = trim((string) $request->header('Authorization'));
        if ($token === '') {
            return null;
        }

        $userId = $this->getUserId(false);
        if (!is_string($userId) || $userId === '') {
            throw new BusinessException('token无效或已过期', 2001);
        }

        return $userId;
    }
    /**
     * 获取未读消息数量统计
     * @param Request $request
     * @return Response
     */
    public function getUnreadCount(Request $request): Response
    {
        try {
            $params = $this->validateTypeParam($request->all());
            $userId = $this->resolveOptionalUserId($request);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        } catch (BusinessException $e) {
            return $this->fail($e->getMessage(), (int) $e->getCode());
        }

        // 小程序启动时会先探测未读数，匿名态直接返回零值，避免启动阶段被 500 打断。
        if ($userId === null) {
            if (isset($params['type'])) {
                return $this->success(['count' => 0]);
            }

            return $this->success([
                'total' => 0,
                'like_count' => 0,
                'favorite_count' => 0,
                'comment_count' => 0,
                'follow_count' => 0,
                'system_count' => 0,
                'activity_count' => 0,
                'new_system' => null,
                'new_activity' => null,
            ]);
        }

        // 如果指定了消息类型，则按类型筛选
        if (isset($params['type'])) {
            return $this->success(['count' => $this->buildUnreadQuery($userId, $params['type'])->count()]);
        }

        // 直接统计总未读数量
        $total = $this->buildUnreadQuery($userId)->count();

        // 按类型分组统计
        $counts = $this->buildUnreadQuery($userId)
            ->selectRaw('type, COUNT(*) as count')
            ->groupBy('type')
            ->get()
            ->pluck('count', 'type')
            ->toArray();

        //最新一条的系统消息
        $newSystem = MessageModel::where([
            ["to_user_id","=", $userId],
            ["type","=", MessageModel::TYPE_SYSTEM]
        ])->orderBy('created_at','desc')->first();

        if ($newSystem) {
            $newSystem = $this->normalizeMessagePayload($newSystem);
        }

        $newActivity = MessageModel::where([
            ["to_user_id","=", $userId],
            ["type","=", MessageModel::TYPE_ACTIVITY]
        ])->whereHas('activityMessage', static function ($activity) {
            $activity->where('status', ActivityMessageModel::STATUS_SENT);
        })->with('activityMessage')->orderBy('created_at','desc')->first();

        if ($newActivity) {
            $newActivity = $this->normalizeMessagePayload($newActivity);
        }

        return $this->success([
            'total' => $total,
            'like_count' => $counts[MessageModel::TYPE_LIKE] ?? 0,
            'favorite_count' => $counts[MessageModel::TYPE_FAVORITE] ?? 0,
            'comment_count' => $counts[MessageModel::TYPE_COMMENT] ?? 0,
            'follow_count' => $counts[MessageModel::TYPE_FOLLOW] ?? 0,
            'system_count' => $counts[MessageModel::TYPE_SYSTEM] ?? 0,
            'activity_count' => $counts[MessageModel::TYPE_ACTIVITY] ?? 0,
            'new_system' => $newSystem,
            'new_activity' => $newActivity,
        ]);
    }

    /**
     * 获取消息列表
     *
     * @param Request $request
     * @return Response
     */
    public function getUserMsgList(Request $request): Response
    {
        $userId = $this->getUserId();

        try {
            $params = $this->validateTypeParam($request->all());
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $query = MessageModel::where('to_user_id', $userId)
            ->with(['user', 'toUser', 'post', 'activityMessage'])
            ->where(function ($query) {
                $this->applyVisibleActivityScope($query);
            })
            ->where(function ($query) {
                $query->whereDoesntHave('post')
                    ->orWhereHas('post', static fn ($post) => $post->where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF));
            })
            ->orderBy('created_at', 'desc');

        $this->applyTypeFilter($query, $params['type'] ?? null);

        $paginate = $query->paginate();
        $paginate->setCollection($paginate->getCollection()->map(function ($message) {
            return $this->normalizeMessagePayload($message);
        }));

        return $this->dataByPage($paginate);
    }

    /**
     * 标记单条消息为已读
     *
     * @param Request $request
     * @return Response
     */
    public function markAsRead(Request $request): Response
    {
        $userId = $this->getUserId();

        try {
            $params = v::input($request->all(), [
                'message_id' => v::stringType()->notEmpty()->setName('消息ID')
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $message = MessageModel::where('id', $params['message_id'])
            ->where('to_user_id', $userId)
            ->first();

        if (!$message) {
            return $this->fail('消息不存在或无权限访问');
        }

        if ($message->is_read) {
            return $this->success(null, '消息已经是已读状态');
        }

        $message->update(['is_read' => 1]);

        return $this->success(null, '消息已标记为已读');
    }

    /**
     * 标记所有消息为已读
     *
     * @param Request $request
     * @return Response
     */
    public function markAllAsRead(Request $request): Response
    {
        $userId = $this->getUserId();

        try {
            $params = $this->validateTypeParam($request->all());
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $query = $this->buildUnreadQuery($userId, $params['type'] ?? null);
        $affectedRows = $query->update(['is_read' => 1]);

        return $this->success(['affected_rows' => $affectedRows], '消息已全部标记为已读');
    }

    /**
     * 统一处理消息类型过滤，避免列表接口和未读接口各写一套分支。
     */
    private function applyTypeFilter($query, int|array|null $type): void
    {
        if ($type === null) {
            return;
        }

        if (is_array($type)) {
            if (!empty($type)) {
                $query->whereIn('type', $type);
            }

            return;
        }

        $query->where('type', $type);
    }

    /**
     * 活动下架后保留投递记录供重新上架，但不能再出现在用户未读数或消息列表。
     */
    private function applyVisibleActivityScope($query): void
    {
        $query->where(function ($query) {
            $query->where('type', '!=', MessageModel::TYPE_ACTIVITY)
                ->orWhereHas('activityMessage', static function ($activity) {
                    $activity->where('status', ActivityMessageModel::STATUS_SENT);
                });
        });
    }

    private function normalizeMessagePayload(MessageModel $message): MessageModel
    {
        if ((int) $message->type !== MessageModel::TYPE_SYSTEM) {
            if ((int) $message->type === MessageModel::TYPE_ACTIVITY && $message->activityMessage) {
                $message->setAttribute('activity_meta', (new ActivityMessageService())->buildActivityMeta($message->activityMessage));
            }

            return $message;
        }

        $parsed = MessageService::parseSystemContent((string) $message->content);
        $message->setAttribute('content', $parsed['text']);

        if (!empty($parsed['post']) && !$message->post) {
            $message->setAttribute('post_snapshot', $parsed['post']);
        }

        return $message;
    }
}
