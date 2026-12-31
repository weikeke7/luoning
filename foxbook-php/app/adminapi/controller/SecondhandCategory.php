<?php

namespace app\adminapi\controller;

use app\model\SecondhandCategoryModel;
use app\model\SecondhandItemModel;
use RuntimeException;
use Webman\Http\Request;

class SecondhandCategory extends BaseAdminApi
{
    protected $dataModel = SecondhandCategoryModel::class;
    protected array $allowSearch = ['name', 'status', 'sort', 'created_at'];
    protected array $searchConfig = [
        'name' => ['type' => 'like'],
        'created_at' => ['type' => 'date_range'],
    ];

    public function getCategoryDetail(Request $request)
    {
        $id = trim((string) $request->get('id', ''));
        if ($id === '') {
            return $this->fail('分类ID不能为空');
        }

        $category = SecondhandCategoryModel::find($id);
        if (!$category) {
            return $this->fail('分类不存在');
        }

        return $this->success($category, '获取分类详情成功');
    }

    public function createCategory(Request $request)
    {
        try {
            $data = $this->normalizeCategoryData($request->post());
            $category = SecondhandCategoryModel::create($data);
            return $this->success($category, '创建分类成功');
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        } catch (\Exception $e) {
            return $this->fail('创建分类失败: ' . $e->getMessage());
        }
    }

    public function updateCategory(Request $request)
    {
        $input = $request->post();
        $id = trim((string) ($input['id'] ?? ''));
        if ($id === '') {
            return $this->fail('分类ID不能为空');
        }

        try {
            $category = SecondhandCategoryModel::find($id);
            if (!$category) {
                return $this->fail('分类不存在');
            }

            $category->fill($this->normalizeCategoryData($input, $id));
            $category->save();

            return $this->success($category, '更新分类成功');
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        } catch (\Exception $e) {
            return $this->fail('更新分类失败: ' . $e->getMessage());
        }
    }

    public function deleteCategory(Request $request)
    {
        $id = trim((string) $request->post('id', ''));
        if ($id === '') {
            return $this->fail('分类ID不能为空');
        }

        try {
            $category = SecondhandCategoryModel::find($id);
            if (!$category) {
                return $this->fail('分类不存在');
            }
            if (SecondhandItemModel::where('category_id', $id)->exists()) {
                return $this->fail('该分类下存在闲置信息，无法删除，可改为停用');
            }

            $category->delete();
            return $this->success(null, '删除分类成功');
        } catch (\Exception $e) {
            return $this->fail('删除分类失败: ' . $e->getMessage());
        }
    }

    public function getCategoryOptions(Request $request)
    {
        try {
            $categories = SecondhandCategoryModel::select(['id', 'name', 'status'])
                ->orderBy('sort', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            $options = $categories->map(function ($category) {
                return [
                    'label' => $category->name,
                    'value' => $category->id,
                    'status' => $category->status,
                ];
            });

            return $this->success($options, '获取分类选项成功');
        } catch (\Exception $e) {
            return $this->fail('获取分类选项失败: ' . $e->getMessage());
        }
    }

    /**
     * 统一校验分类表单，返回可直接落库的数据；校验失败抛 RuntimeException。
     */
    private function normalizeCategoryData(array $input, ?string $exceptId = null): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $icon = trim((string) ($input['icon'] ?? ''));
        $sortRaw = $input['sort'] ?? 0;
        $statusRaw = $input['status'] ?? 1;

        if ($name === '') {
            throw new RuntimeException('分类名称不能为空');
        }
        if (mb_strlen($name) > 30) {
            throw new RuntimeException('分类名称不能超过30个字');
        }
        if ($icon !== '' && mb_strlen($icon) > 50) {
            throw new RuntimeException('分类图标不能超过50个字符');
        }
        if (!is_numeric($sortRaw) || (float) $sortRaw != (int) $sortRaw) {
            throw new RuntimeException('排序必须为整数');
        }
        $sort = (int) $sortRaw;
        if ($sort < 0 || $sort > 9999) {
            throw new RuntimeException('排序需在0-9999之间');
        }
        if (!in_array((int) $statusRaw, [0, 1], true)) {
            throw new RuntimeException('状态值不正确');
        }

        $existsQuery = SecondhandCategoryModel::where('name', $name);
        if ($exceptId !== null) {
            $existsQuery->where('id', '!=', $exceptId);
        }
        if ($existsQuery->exists()) {
            throw new RuntimeException('分类名称已存在');
        }

        return [
            'name' => $name,
            'icon' => $icon !== '' ? $icon : null,
            'sort' => $sort,
            'status' => (int) $statusRaw,
        ];
    }
}