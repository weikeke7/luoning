<?php

namespace app\adminapi\controller;

use app\model\JobApplicationModel;
use app\model\JobModel;
use support\Db;
use Webman\Http\Request;

class JobApplication extends BaseAdminApi
{
    protected $dataModel = JobApplicationModel::class;

    protected array $with = [
        'job:id,title,company,images,status',
        'user:id,nickname,avatar',
        'employer:id,nickname,avatar',
    ];

    protected array $allowSearch = [
        'job_id',
        'user_id',
        'employer_id',
        'status',
        'name',
        'created_at',
    ];

    protected array $searchConfig = [
        'name' => ['type' => 'like'],
        'created_at' => ['type' => 'date_range'],
    ];

    public function deleteApplication(Request $request)
    {
        $id = trim((string) $request->post('id', ''));
        if ($id === '') {
            return $this->fail('报名ID不能为空');
        }

        try {
            // 先锁报名记录再锁岗位行，保持与用户报名时一致的加锁顺序，避免计数竞争
            $applicationFound = false;
            Db::transaction(function () use ($id, &$applicationFound) {
                $application = JobApplicationModel::where('id', $id)->lockForUpdate()->first();
                if (!$application) {
                    return;
                }
                $applicationFound = true;
                $job = JobModel::where('id', $application->job_id)->lockForUpdate()->first();
                $application->delete();
                if ($job && (int) $job->apply_count > 0) {
                    $job->decrement('apply_count');
                }
            });

            if (!$applicationFound) {
                return $this->fail('报名记录不存在');
            }

            return $this->success(null, '删除成功');
        } catch (\Exception $e) {
            return $this->fail('删除报名失败: ' . $e->getMessage());
        }
    }
}