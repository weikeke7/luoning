<?php

namespace app\api\controller;

use app\service\RideService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use RuntimeException;
use support\exception\BusinessException;
use support\Request;

class Ride extends BaseApi
{
    /**
     * 拼车中信息列表（公开）。
     */
    public function getItemList(Request $request)
    {
        $pageSize = $this->resolvePageSize($request, 10, 50);
        $paginate = (new RideService())->listActive([
            'type' => (int) $request->input('type', 0),
            'keyword' => (string) $request->input('keyword', ''),
            'sort' => (string) $request->input('sort', 'latest'),
        ], $pageSize);

        return $this->dataByPage($paginate);
    }

    /**
     * 顺风车详情：审核中/已下架/已驳回仅发布者本人可见，联系方式仅登录后可见。
     */
    public function getDetail(Request $request)
    {
        try {
            $params = v::input($request->all(), [
                'id' => v::notEmpty()->stringType()->setName('顺风车ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $this->getUserId(false);
        $viewerId = $userId === false ? null : $userId;

        try {
            $detail = (new RideService())->getVisibleItem((string) $params['id'], $viewerId);
            return $this->success($detail);
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * 发布顺风车信息：提交后进入待审核状态。
     */
    public function publish(Request $request)
    {
        $userId = $this->getUserId();

        try {
            $params = v::input($request->all(), [
                'type' => v::intVal()->min(1)->max(2)->setName('出行类型'),
                'title' => v::notEmpty()->stringType()->setName('标题'),
                'content' => v::notEmpty()->stringType()->setName('补充说明'),
                'depart' => v::notEmpty()->stringType()->setName('出发地'),
                'destination' => v::notEmpty()->stringType()->setName('目的地'),
                'depart_time' => v::notEmpty()->setName('出发时间'),
                'seats' => v::intVal()->min(1)->max(6)->setName('座位数'),
                'fee' => v::optional(v::intVal()->min(0)->max(99999999))->setName('费用'),
                'images' => v::optional(v::arrayType())->setName('图片'),
                'image_tags' => v::optional(v::arrayType())->setName('图片标签'),
                'contact' => v::notEmpty()->stringType()->setName('联系方式'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $item = (new RideService())->publish($userId, $params);
            return $this->success($item, '发布成功，等待审核');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * 提交顺风车图片的异步安全检测（兼容旧客户端；任务已由服务端统一提交）。
     */
    public function wechatCheckImg(Request $request)
    {
        $userId = $this->getUserId();

        try {
            $params = v::input($request->all(), [
                'item_id' => v::notEmpty()->stringType()->setName('顺风车ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            (new RideService())->queueImageChecks($userId, (string) $params['item_id']);
            return $this->success(null, '图片审核由服务端统一处理');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * 我的顺风车列表。
     */
    public function my(Request $request)
    {
        $userId = $this->getUserId();
        $pageSize = $this->resolvePageSize($request, 10, 50);
        $paginate = (new RideService())->listMine(
            $userId,
            ['status' => (int) $request->input('status', 0)],
            $pageSize
        );

        return $this->dataByPage($paginate);
    }

    public function offShelf(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $id = $this->inputId($request);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $item = (new RideService())->offShelfByOwner($userId, (string) $id);
            return $this->success($item, '已下架');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function resubmit(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $id = $this->inputId($request);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $item = (new RideService())->resubmit($userId, (string) $id);
            return $this->success($item, '已重新提交审核');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function finishRide(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $id = $this->inputId($request);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $item = (new RideService())->finishRide($userId, (string) $id);
            return $this->success($item, '已标记为结束');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function deleteItem(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $id = $this->inputId($request);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            (new RideService())->deleteByOwner($userId, (string) $id);
            return $this->success(null, '删除成功');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function toggleFavorite(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $id = $this->inputId($request);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $result = (new RideService())->toggleFavorite($userId, (string) $id);
            return $this->success($result, $result['is_favorited'] ? '收藏成功' : '已取消收藏');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function favorites(Request $request)
    {
        $userId = $this->getUserId();
        $pageSize = $this->resolvePageSize($request, 10, 50);
        $paginate = (new RideService())->listFavorites($userId, $pageSize);

        return $this->dataByPage($paginate);
    }

    public function sendMessage(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $params = v::input($request->all(), [
                'item_id' => v::notEmpty()->stringType()->setName('顺风车ID'),
                'content' => v::notEmpty()->stringType()->setName('留言内容'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $message = (new RideService())->sendMessage($userId, (string) $params['item_id'], (string) $params['content']);
            return $this->success($message, '留言已提交审核');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function replyMessage(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $params = v::input($request->all(), [
                'message_id' => v::notEmpty()->stringType()->setName('留言ID'),
                'content' => v::notEmpty()->stringType()->setName('回复内容'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $message = (new RideService())->replyMessage($userId, (string) $params['message_id'], (string) $params['content']);
            return $this->success($message, '回复已提交审核');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function getMessages(Request $request)
    {
        $userId = $this->getUserId();
        $pageSize = $this->resolvePageSize($request, 10, 50);
        $itemId = trim((string) $request->input('item_id', ''));

        try {
            $paginate = (new RideService())->listMessages($userId, $itemId !== '' ? $itemId : null, $pageSize);
            return $this->dataByPage($paginate);
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    private function resolvePageSize(Request $request, int $default = 10, int $max = 50): int
    {
        return max(1, min($max, (int) $request->input('pageSize', $default)));
    }

    /**
     * 读取并校验单条记录的 id 参数；失败时抛出 ValidationException 交由控制器返回 fail。
     */
    private function inputId(Request $request): string
    {
        $params = v::input($request->all(), [
            'id' => v::notEmpty()->stringType()->setName('顺风车ID'),
        ]);

        return (string) $params['id'];
    }
}