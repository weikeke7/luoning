<?php

namespace app\adminapi\controller;

use app\model\WebTopNavModel;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class WebTopNav extends BaseAdminApi
{
    protected $dataModel = WebTopNavModel::class;
    protected array $allowSearch = ['title', 'url', 'nav_key', 'status', 'created_at'];
    protected array $searchConfig = [
        'title' => ['type' => 'like'],
        'url' => ['type' => 'like'],
        'nav_key' => ['type' => 'like'],
        'created_at' => ['type' => 'date_range'],
    ];

    public function createNav(Request $request)
    {
        try {
            $params = $this->validatePayload($request->post(), false);

            $nav = WebTopNavModel::create($this->buildPayload($params));

            return $this->success($nav, '创建成功');
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            return $this->fail('创建失败：' . $e->getMessage());
        }
    }

    public function updateNav(Request $request)
    {
        try {
            $params = $this->validatePayload($request->post(), true);
            $nav = WebTopNavModel::find($params['id']);
            if (!$nav) {
                return $this->fail('菜单不存在');
            }

            $nav->update($this->buildPayload($params));

            return $this->success($nav->refresh(), '更新成功');
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            return $this->fail('更新失败：' . $e->getMessage());
        }
    }

    public function deleteNav(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('菜单ID'),
            ]);

            $nav = WebTopNavModel::find($params['id']);
            if (!$nav) {
                return $this->fail('菜单不存在');
            }

            $nav->delete();

            return $this->success(null, '删除成功');
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            return $this->fail('删除失败：' . $e->getMessage());
        }
    }

    public function batchDeleteNavs(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'ids' => v::arrayType()->notEmpty()->each(v::stringType()->notEmpty())->setName('菜单ID列表'),
            ]);

            $deletedCount = WebTopNavModel::whereIn('id', $params['ids'])->delete();

            return $this->success(['deleted_count' => $deletedCount], '批量删除成功');
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            return $this->fail('批量删除失败：' . $e->getMessage());
        }
    }

    private function validatePayload(array $payload, bool $requireId): array
    {
        $rules = [
            'title' => v::stringType()->notEmpty()->length(1, 12)->setName('菜单名称'),
            'url' => v::stringType()->notEmpty()->length(1, 255)->setName('跳转地址'),
            'nav_key' => v::optional(v::stringType()->length(0, 50))->setName('导航标识'),
            'target' => v::intVal()->in([1, 2])->setName('打开方式'),
            'sort' => v::optional(v::intVal()->min(0)->max(9999))->setName('排序'),
            'status' => v::intVal()->in([0, 1])->setName('状态'),
        ];

        if ($requireId) {
            $rules['id'] = v::stringType()->notEmpty()->setName('菜单ID');
        }

        return v::input($payload, $rules);
    }

    private function buildPayload(array $params): array
    {
        return [
            'title' => trim((string) $params['title']),
            'url' => trim((string) $params['url']),
            'nav_key' => trim((string) ($params['nav_key'] ?? '')),
            'target' => (int) $params['target'],
            'sort' => (int) ($params['sort'] ?? 0),
            'status' => (int) $params['status'],
        ];
    }
}
