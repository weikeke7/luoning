<?php

namespace app\adminapi\controller;

use app\model\CategoryModel;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class Category extends BaseAdminApi
{
    protected $dataModel = CategoryModel::class;
    protected array $allowSearch = ['name', 'description', 'status', 'parent_id', 'created_at'];
    protected array $searchConfig = [
        'name' => ['type' => 'like'],
        'created_at' => ['type' => 'date_range'],
    ];

    public function getCategoryDetail(Request $request)
    {
        try {
            $params = v::input($request->get(), [
                'id' => v::stringType()->notEmpty()->setName('类目ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $category = CategoryModel::find($params['id']);
            if (!$category) {
                return $this->fail('类目不存在');
            }

            return $this->success($category, '获取类目详情成功');
        } catch (\Exception $e) {
            return $this->fail('获取类目详情失败: ' . $e->getMessage());
        }
    }

    public function createCategory(Request $request)
    {
        $data = $request->post();

        if (empty($data['name'])) {
            return $this->fail('类目名称不能为空');
        }

        if (mb_strlen($data['name']) > 50) {
            return $this->fail('类目名称不能超过50个字符');
        }

        if (CategoryModel::where('name', $data['name'])->exists()) {
            return $this->fail('类目名称已存在');
        }

        try {
            $category = new CategoryModel();
            $category->name = $data['name'];
            $category->save();

            return $this->success($category, '创建类目成功');
        } catch (\Exception $e) {
            return $this->fail('创建类目失败: ' . $e->getMessage());
        }
    }

    public function updateCategory(Request $request)
    {
        $data = $request->post();

        if (empty($data['id'])) {
            return $this->fail('类目ID不能为空');
        }

        if (empty($data['name'])) {
            return $this->fail('类目名称不能为空');
        }

        if (mb_strlen($data['name']) > 50) {
            return $this->fail('类目名称不能超过50个字符');
        }

        try {
            $category = CategoryModel::find($data['id']);
            if (!$category) {
                return $this->fail('类目不存在');
            }

            $exists = CategoryModel::where('name', $data['name'])
                ->where('id', '!=', $data['id'])
                ->exists();
            if ($exists) {
                return $this->fail('类目名称已存在');
            }

            $category->name = $data['name'];
            $category->updated_at = date('Y-m-d H:i:s');
            $category->save();

            return $this->success($category, '更新类目成功');
        } catch (\Exception $e) {
            return $this->fail('更新类目失败: ' . $e->getMessage());
        }
    }

    public function deleteCategory(Request $request)
    {
        $data = $request->post();

        if (empty($data['id'])) {
            return $this->fail('类目ID不能为空');
        }

        try {
            $category = CategoryModel::find($data['id']);
            if (!$category) {
                return $this->fail('类目不存在');
            }

            $category->delete();

            return $this->success(null, '删除类目成功');
        } catch (\Exception $e) {
            return $this->fail('删除类目失败: ' . $e->getMessage());
        }
    }

    public function batchDeleteCategories(Request $request)
    {
        $data = $request->post();

        if (empty($data['ids']) || !is_array($data['ids'])) {
            return $this->fail('请选择要删除的类目');
        }

        try {
            $deleteCount = CategoryModel::whereIn('id', $data['ids'])->delete();

            return $this->success(['deleted_count' => $deleteCount], '批量删除成功');
        } catch (\Exception $e) {
            return $this->fail('批量删除失败: ' . $e->getMessage());
        }
    }

    public function getCategoryOptions(Request $request)
    {
        try {
            $categories = CategoryModel::select(['id', 'name'])
                ->orderBy('created_at', 'desc')
                ->get();

            $options = $categories->map(function ($category) {
                return [
                    'label' => $category->name,
                    'value' => $category->id,
                ];
            });

            return $this->success($options, '获取类目选项成功');
        } catch (\Exception $e) {
            return $this->fail('获取类目选项失败: ' . $e->getMessage());
        }
    }
}
