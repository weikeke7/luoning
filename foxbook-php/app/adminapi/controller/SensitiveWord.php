<?php

namespace app\adminapi\controller;

use app\model\SensitiveWordModel;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class SensitiveWord extends BaseAdminApi
{
    protected $dataModel = SensitiveWordModel::class;
    protected array $allowSearch = ['word', 'status'];
    protected array $searchConfig = [
        'word' => ['type' => 'like'],
    ];

    public function save(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::optional(v::stringType()->notEmpty())->setName('敏感词ID'),
                'word' => v::stringType()->notEmpty()->length(1, 50)->setName('敏感词'),
                'status' => v::intVal()->in([0, 1])->setName('状态'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $word = trim((string) $params['word']);

        try {
            $query = SensitiveWordModel::where('word', $word);
            if (!empty($params['id'])) {
                $query->where('id', '!=', $params['id']);
            }

            if ($query->exists()) {
                return $this->fail('敏感词已存在');
            }

            $payload = [
                'word' => $word,
                'status' => (int) $params['status'],
            ];

            if (!empty($params['id'])) {
                $record = SensitiveWordModel::find($params['id']);
                if (!$record) {
                    return $this->fail('敏感词不存在');
                }
                $record->update($payload);
            } else {
                $record = SensitiveWordModel::create($payload);
            }

            return $this->success($record->fresh(), '保存成功');
        } catch (\Throwable $e) {
            return $this->fail('保存失败：' . $e->getMessage());
        }
    }

    public function deleteWord(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('敏感词ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $record = SensitiveWordModel::find($params['id']);
        if (!$record) {
            return $this->fail('敏感词不存在');
        }

        $record->delete();

        return $this->success(null, '删除成功');
    }

    public function toggleStatus(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('敏感词ID'),
                'status' => v::intVal()->in([0, 1])->setName('状态'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $record = SensitiveWordModel::find($params['id']);
        if (!$record) {
            return $this->fail('敏感词不存在');
        }

        $record->update(['status' => (int) $params['status']]);

        return $this->success($record->fresh(), '状态更新成功');
    }
}
