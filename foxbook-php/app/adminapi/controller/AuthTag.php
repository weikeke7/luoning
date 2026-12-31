<?php

namespace app\adminapi\controller;

use app\model\AuthTagModel;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class AuthTag extends BaseAdminApi
{
    protected $dataModel = AuthTagModel::class;
    protected array $allowSearch = ['name', 'status'];
    protected array $searchConfig = [
        'name' => ['type' => 'like'],
    ];

    public function save(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::optional(v::stringType()->notEmpty())->setName('标签ID'),
                'name' => v::stringType()->notEmpty()->length(1, 20)->setName('标签名称'),
                'color' => v::optional(v::stringType()->length(0, 20))->setName('颜色'),
                'sort' => v::optional(v::intVal()->min(0))->setName('排序'),
                'status' => v::intVal()->in([0, 1])->setName('状态'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $name = trim((string) $params['name']);

        try {
            $query = AuthTagModel::where('name', $name);
            if (!empty($params['id'])) {
                $query->where('id', '!=', $params['id']);
            }

            if ($query->exists()) {
                return $this->fail('标签名称已存在');
            }

            $payload = [
                'name' => $name,
                'color' => trim((string) ($params['color'] ?? '')) ?: '#1677ff',
                'sort' => (int) ($params['sort'] ?? 0),
                'status' => (int) $params['status'],
            ];

            if (!empty($params['id'])) {
                $tag = AuthTagModel::find($params['id']);
                if (!$tag) {
                    return $this->fail('标签不存在');
                }
                $tag->update($payload);
            } else {
                $tag = AuthTagModel::create($payload);
            }

            return $this->success($tag->fresh(), '保存成功');
        } catch (\Throwable $e) {
            return $this->fail('保存失败：' . $e->getMessage());
        }
    }

    public function deleteTag(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('标签ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $tag = AuthTagModel::find($params['id']);
        if (!$tag) {
            return $this->fail('标签不存在');
        }

        $tag->delete();

        return $this->success(null, '删除成功');
    }

    public function toggleStatus(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('标签ID'),
                'status' => v::intVal()->in([0, 1])->setName('状态'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $tag = AuthTagModel::find($params['id']);
        if (!$tag) {
            return $this->fail('标签不存在');
        }

        $tag->update(['status' => (int) $params['status']]);

        return $this->success($tag->fresh(), '状态更新成功');
    }
}
