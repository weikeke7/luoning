<?php

namespace app\api\controller;

use app\service\JobService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use RuntimeException;
use support\exception\BusinessException;
use support\Request;

class Job extends BaseApi
{
    /**
     * 招聘中信息列表（公开）。
     */
    public function getItemList(Request $request)
    {
        $pageSize = $this->resolvePageSize($request, 10, 50);
        $paginate = (new JobService())->listActive([
            'type' => (int) $request->input('type', 0),
            'category' => (int) $request->input('category', 0),
            'keyword' => (string) $request->input('keyword', ''),
            'sort' => (string) $request->input('sort', 'latest'),
        ], $pageSize);

        return $this->dataByPage($paginate);
    }

    /**
     * 招聘详情：审核中/已下架/已驳回仅发布者本人可见，联系方式仅登录后可见。
     */
    public function getDetail(Request $request)
    {
        try {
            $params = v::input($request->all(), [
                'id' => v::notEmpty()->stringType()->setName('招聘信息ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $this->getUserId(false);
        $viewerId = $userId === false ? null : $userId;

        try {
            $detail = (new JobService())->getVisibleItem((string) $params['id'], $viewerId);
            return $this->success($detail);
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * 发布招聘信息：提交后进入待审核状态。
     */
    public function publish(Request $request)
    {
        $userId = $this->getUserId();

        try {
            $params = v::input($request->all(), [
                'type' => v::intVal()->min(1)->max(3)->setName('招聘类型'),
                'category' => v::intVal()->min(1)->max(7)->setName('岗位类别'),
                'title' => v::notEmpty()->stringType()->setName('岗位标题'),
                'company' => v::notEmpty()->stringType()->setName('招聘单位'),
                'location' => v::notEmpty()->stringType()->setName('工作地点'),
                'salary' => v::optional(v::intVal()->min(0)->max(99999999))->setName('薪资'),
                'salary_unit' => v::intVal()->min(1)->max(4)->setName('薪资方式'),
                'headcount' => v::intVal()->min(1)->max(99)->setName('招聘人数'),
                'work_time' => v::optional(v::stringType())->setName('工作时间'),
                'content' => v::notEmpty()->stringType()->setName('岗位说明'),
                'images' => v::optional(v::arrayType())->setName('图片'),
                'image_tags' => v::optional(v::arrayType())->setName('图片标签'),
                'contact' => v::notEmpty()->stringType()->setName('联系方式'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $item = (new JobService())->publish($userId, $params);
            return $this->success($item, '发布成功，等待审核');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * 提交招聘图片的异步安全检测（兼容旧客户端；任务已由服务端统一提交）。
     */
    public function wechatCheckImg(Request $request)
    {
        $userId = $this->getUserId();

        try {
            $params = v::input($request->all(), [
                'item_id' => v::notEmpty()->stringType()->setName('招聘信息ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            (new JobService())->queueImageChecks($userId, (string) $params['item_id']);
            return $this->success(null, '图片审核由服务端统一处理');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * 我的招聘列表。
     */
    public function my(Request $request)
    {
        $userId = $this->getUserId();
        $pageSize = $this->resolvePageSize($request, 10, 50);
        $paginate = (new JobService())->listMine(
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
            $item = (new JobService())->offShelfByOwner($userId, (string) $id);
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
            $item = (new JobService())->resubmit($userId, (string) $id);
            return $this->success($item, '已重新提交审核');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function finishJob(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $id = $this->inputId($request);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $item = (new JobService())->finishJob($userId, (string) $id);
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
            (new JobService())->deleteByOwner($userId, (string) $id);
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
            $result = (new JobService())->toggleFavorite($userId, (string) $id);
            return $this->success($result, $result['is_favorited'] ? '收藏成功' : '已取消收藏');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function favorites(Request $request)
    {
        $userId = $this->getUserId();
        $pageSize = $this->resolvePageSize($request, 10, 50);
        $paginate = (new JobService())->listFavorites($userId, $pageSize);

        return $this->dataByPage($paginate);
    }

    public function sendMessage(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $params = v::input($request->all(), [
                'item_id' => v::notEmpty()->stringType()->setName('招聘信息ID'),
                'content' => v::notEmpty()->stringType()->setName('留言内容'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $message = (new JobService())->sendMessage($userId, (string) $params['item_id'], (string) $params['content']);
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
            $message = (new JobService())->replyMessage($userId, (string) $params['message_id'], (string) $params['content']);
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
            $paginate = (new JobService())->listMessages($userId, $itemId !== '' ? $itemId : null, $pageSize);
            return $this->dataByPage($paginate);
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * 报名岗位：提交姓名、电话与自我介绍，等待招聘方处理。
     */
    public function apply(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $params = v::input($request->all(), [
                'item_id' => v::notEmpty()->stringType()->setName('招聘信息ID'),
                'name' => v::notEmpty()->stringType()->setName('姓名'),
                'phone' => v::notEmpty()->stringType()->setName('联系电话'),
                'intro' => v::optional(v::stringType())->setName('自我介绍'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $application = (new JobService())->apply($userId, (string) $params['item_id'], $params);
            return $this->success($application, '报名成功，等待招聘方处理');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * 招聘方处理报名：1 合适 / 2 不合适。
     */
    public function handleApplication(Request $request)
    {
        $userId = $this->getUserId();
        try {
            $params = v::input($request->all(), [
                'application_id' => v::notEmpty()->stringType()->setName('报名ID'),
                'status' => v::intVal()->setName('处理结果'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $application = (new JobService())->handleApplication(
                $userId,
                (string) $params['application_id'],
                (int) $params['status']
            );
            return $this->success($application, '已处理报名');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /**
     * 报名列表：传 item_id 查看某岗位收到的报名（仅招聘方），不传查看我发出的报名。
     */
    public function getApplications(Request $request)
    {
        $userId = $this->getUserId();
        $pageSize = $this->resolvePageSize($request, 10, 50);
        $itemId = trim((string) $request->input('item_id', ''));

        try {
            $paginate = (new JobService())->listApplications($userId, $itemId !== '' ? $itemId : null, $pageSize);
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
            'id' => v::notEmpty()->stringType()->setName('招聘信息ID'),
        ]);

        return (string) $params['id'];
    }
}