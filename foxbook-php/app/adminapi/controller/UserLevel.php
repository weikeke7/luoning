<?php

namespace app\adminapi\controller;

use app\model\UserExperienceLogModel;
use app\model\UserExperienceRuleModel;
use app\service\UserExperienceService;
use app\service\UserLevelService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class UserLevel extends BaseAdminApi
{
    protected $dataModel = UserExperienceLogModel::class;
    protected array $with = ['user', 'rule'];
    protected array $allowSearch = ['user_id', 'scene', 'created_at'];
    protected array $searchConfig = [
        'created_at' => ['type' => 'date_range'],
    ];

    public function getList()
    {
        return $this->success($this->levelService()->getLevels());
    }

    public function save(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::optional(v::stringType()->notEmpty())->setName('等级ID'),
                'name' => v::stringType()->notEmpty()->length(1, 20)->setName('等级名称'),
                'min_experience' => v::intVal()->min(0)->max(999999999)->setName('起始成长值'),
                'color' => v::stringType()->regex('/^#[0-9a-fA-F]{6}$/')->setName('等级颜色'),
                'icon' => v::optional(v::stringType()->length(0, 255))->setName('等级图标'),
                'description' => v::optional(v::stringType()->length(0, 255))->setName('等级说明'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $level = $this->levelService()->saveLevel($params['id'] ?? null, $params);

            return $this->success($level, '等级配置保存成功');
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function deleteLevel(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('等级ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $this->levelService()->deleteLevel($params['id']);

            return $this->success(null, '等级删除成功');
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function getRuleList(Request $request)
    {
        return $this->success(
            UserExperienceRuleModel::query()->orderBy('sort')->orderBy('created_at')->get()
        );
    }

    public function saveRule(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('规则ID'),
                'experience' => v::intVal()->min(1)->max(10000)->setName('单次成长值'),
                'daily_limit_count' => v::intVal()->min(0)->max(10000)->setName('每日次数上限'),
                'daily_limit_experience' => v::intVal()->min(0)->max(1000000)->setName('每日成长值上限'),
                'status' => v::intVal()->in([0, 1])->setName('状态'),
                'description' => v::optional(v::stringType()->length(0, 255))->setName('规则说明'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $rule = UserExperienceRuleModel::find($params['id']);
        if (!$rule) {
            return $this->fail('经验规则不存在');
        }

        if ((int) $params['daily_limit_experience'] > 0
            && (int) $params['daily_limit_experience'] < (int) $params['experience']) {
            return $this->fail('每日成长值上限不能小于单次奖励');
        }

        $rule->update([
            'experience' => (int) $params['experience'],
            'daily_limit_count' => (int) $params['daily_limit_count'],
            'daily_limit_experience' => (int) $params['daily_limit_experience'],
            'status' => (int) $params['status'],
            'description' => trim((string) ($params['description'] ?? '')),
        ]);

        return $this->success($rule->fresh(), '经验规则保存成功');
    }

    public function getExperienceLogList(Request $request)
    {
        $pageSize = max(1, min(self::MAX_PAGE_SIZE, (int) $request->input('pageSize', self::DEFAULT_PAGE_SIZE)));
        $query = $this->buildBaseQuery();
        $this->handleSearchConditions($query, $request->input('queryForm', []));

        $paginate = $query->orderBy('created_at', 'desc')->paginate($pageSize);
        $paginate->setCollection($paginate->getCollection()->map(function ($log) {
            $user = $log->user;
            $log->unsetRelation('user');
            $log->setAttribute('user', $user ? [
                'id' => (string) $user->id,
                'sn' => (string) ($user->sn ?? ''),
                'nickname' => (string) ($user->nickname ?? ''),
            ] : null);

            return $log;
        }));

        return $this->dataByPage($paginate);
    }

    public function adjustExperience(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'user_id' => v::stringType()->notEmpty()->setName('用户ID'),
                'change_value' => v::intVal()->between(-1000000, 1000000)->setName('调整成长值'),
                'remark' => v::stringType()->notEmpty()->length(1, 100)->setName('调整原因'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $result = (new UserExperienceService())->adjust(
                $params['user_id'],
                (int) $params['change_value'],
                (string) $request->admin_id,
                $params['remark']
            );

            return $this->success($result['log'], '成长值调整成功');
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }
    }

    private function levelService(): UserLevelService
    {
        return new UserLevelService();
    }
}
