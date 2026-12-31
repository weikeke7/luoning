<?php

namespace app\api\controller;

use app\model\SecondhandCategoryModel;
use app\service\SecondhandService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use RuntimeException;
use support\exception\BusinessException;
use support\Request;

class Secondhand extends BaseApi
{
    /**
     * 启用中的闲置分类。
     */
    public function getCategories()
    {
        $list = SecondhandCategoryModel::where('status', 1)
            ->orderBy('sort', 'asc')
            ->orderBy('id', 'asc')
            ->get(['id', 'name', 'icon', 'sort']);

        return $this->success($list);
    }

    /**
     * 在售闲置列表（公开）。
     */
    public function getItemList(Request $request)
    {
        $pageSize = $this->resolvePageSize($request, 10, 50);
        $service = new SecondhandService();
        $paginate = $service->listOnSale([
            'category_id' => (string) $request->input('category_id', ''),
            'keyword' => (string) $request->input('keyword', ''),
            'trade_mode' => (int) $request->input('trade_mode', 0),
            'sort' => (string) $request->input('sort', 'latest'),
        ], $pageSize);

        return $this->dataByPage($paginate);
    }

    /**
     * 闲置详情：审核中/已下架/已驳回仅发布者本人可见，联系方式仅登录后可见。
     */
    public function getDetail(Request $request)
    {
        try {
            $params = v::input($request->all(), [
                'id' => v::notEmpty()->stringType()->setName('闲置ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $this->getUserId(false);
        $viewerId = $userId === false ? null : $userId;

        try {
            $detail = (new SecondhandService())->getVisibleItem((string) $params['id'], $viewerId);
            return $this->success($detail);
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * 发布闲置：提交后进入待审核状态。
     */
    public function publish(Request $request)
    {
        $userId = $this->getUserId();

        try {
            $params = v::input($request->all(), [
                'category_id' => v::notEmpty()->stringType()->setName('分类'),
                'title' => v::notEmpty()->stringType()->setName('标题'),
                'content' => v::notEmpty()->stringType()->setName('描述'),
                'price' => v::notEmpty()->intVal()->min(1)->max(99999999)->setName('价格'),
                'condition_level' => v::intVal()->min(1)->max(4)->setName('成色'),
                'trade_mode' => v::intVal()->min(1)->max(3)->setName('交易方式'),
                'images' => v::arrayType()->notEmpty()->setName('图片'),
                'image_tags' => v::optional(v::arrayType())->setName('图片标签'),
                'region_code' => v::notEmpty()->stringType()->setName('所在地区'),
                'contact' => v::notEmpty()->stringType()->setName('联系方式'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $item = (new SecondhandService())->publish($userId, $params);
            return $this->success($item, '发布成功，等待审核');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * 提交闲置图片的异步安全检测（兼容旧客户端；任务已由服务端统一提交）。
     */
    public function wechatCheckImg(Request $request)
    {
        $userId = $this->getUserId();

        try {
            $params = v::input($request->all(), [
                'item_id' => v::notEmpty()->stringType()->setName('闲置ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            (new SecondhandService())->queueImageChecks($userId, (string) $params['item_id']);
            return $this->success(null, '图片审核由服务端统一处理');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * 我的闲置列表。
     */
    public function my(Request $request)
    {
        $userId = $this->getUserId();
        $pageSize = $this->resolvePageSize($request, 10, 50);
        $paginate = (new SecondhandService())->listMine(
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
            $item = (new SecondhandService())->offShelfByOwner($userId, (string) $id);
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
            $item = (new SecondhandService())->resubmit($userId, (string) $id);
            return $this->success($item, '已重新提交审核');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function markSold(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $id = $this->inputId($request);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $item = (new SecondhandService())->markSold($userId, (string) $id);
            return $this->success($item, '已标记为已售出');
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
            (new SecondhandService())->deleteByOwner($userId, (string) $id);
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
            $result = (new SecondhandService())->toggleFavorite($userId, (string) $id);
            return $this->success($result, $result['is_favorited'] ? '收藏成功' : '已取消收藏');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function favorites(Request $request)
    {
        $userId = $this->getUserId();
        $pageSize = $this->resolvePageSize($request, 10, 50);
        $paginate = (new SecondhandService())->listFavorites($userId, $pageSize);

        return $this->dataByPage($paginate);
    }

    public function sendMessage(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $params = v::input($request->all(), [
                'item_id' => v::notEmpty()->stringType()->setName('闲置ID'),
                'content' => v::notEmpty()->stringType()->setName('留言内容'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $message = (new SecondhandService())->sendMessage($userId, (string) $params['item_id'], (string) $params['content']);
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
            $message = (new SecondhandService())->replyMessage($userId, (string) $params['message_id'], (string) $params['content']);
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
            $paginate = (new SecondhandService())->listMessages($userId, $itemId !== '' ? $itemId : null, $pageSize);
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
            'id' => v::notEmpty()->stringType()->setName('闲置ID'),
        ]);

        return (string) $params['id'];
    }
}
