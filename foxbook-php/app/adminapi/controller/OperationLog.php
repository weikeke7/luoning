<?php

namespace app\adminapi\controller;

use app\model\OperationLogModel;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class OperationLog extends BaseAdminApi
{
    protected $dataModel = OperationLogModel::class;
    protected array $allowSearch = ['is_success', 'ip', 'user_type', 'method', 'uri', 'created_at'];
    protected array $with = ['user', 'admin'];
    protected array $searchConfig = [
        'ip' => ['type' => 'like'],
        'uri' => ['type' => 'like'],
        'created_at' => ['type' => 'date_range'],
    ];

    public function getLogDetail(Request $request)
    {
        try {
            $params = v::input($request->get(), [
                'id' => v::stringType()->notEmpty()->setName('日志ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $log = OperationLogModel::with(['user', 'admin'])->find($params['id']);
        if (!$log) {
            return $this->fail('日志不存在');
        }

        return $this->success($log);
    }

    public function clearLogs(Request $request)
    {
        $params = $request->post();

        if (!empty($params['all'])) {
            $count = OperationLogModel::query()->delete();

            return $this->success("成功清理所有日志记录，共 {$count} 条");
        }

        $days = max(1, (int) ($params['days'] ?? 30));
        $date = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        $count = OperationLogModel::where('created_at', '<', $date)->delete();

        return $this->success("成功清理 {$count} 条日志记录");
    }

    public function getStatistics(Request $request)
    {
        $params = $request->get();
        $days = max(1, (int) ($params['days'] ?? 7));

        $startDate = date('Y-m-d 00:00:00', strtotime("-{$days} days"));
        $endDate = date('Y-m-d 23:59:59');
        $hasUserType = OperationLogModel::hasColumn('user_type');
        $hasMethod = OperationLogModel::hasColumn('method');

        $baseQuery = OperationLogModel::where('created_at', '>=', $startDate)
            ->where('created_at', '<=', $endDate);

        if ($hasUserType && !empty($params['user_type'])) {
            $baseQuery->where('user_type', $params['user_type']);
        }

        $totalRequests = (clone $baseQuery)->count();
        $successRequests = (clone $baseQuery)->where('is_success', 1)->count();
        $failedRequests = $totalRequests - $successRequests;
        $successRate = $totalRequests > 0 ? round(($successRequests / $totalRequests) * 100, 2) : 0;
        $avgDuration = round((float) ((clone $baseQuery)->avg('duration') ?? 0), 2);

        $dailyStats = (clone $baseQuery)
            ->selectRaw('DATE(created_at) as date, COUNT(*) as total, SUM(is_success) as success')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // 老库尚未执行补丁时，method / user_type 字段可能不存在，这里返回空数组而不是抛错。
        $methodStats = $hasMethod
            ? $this->buildMethodStats($startDate, $endDate, $params['user_type'] ?? null, $hasUserType)
            : [];
        $userTypeStats = $hasUserType
            ? $this->buildUserTypeStats($startDate, $endDate)
            : [];

        return $this->success([
            'total_requests' => $totalRequests,
            'success_requests' => $successRequests,
            'failed_requests' => $failedRequests,
            'success_rate' => $successRate,
            'avg_duration' => $avgDuration,
            'method_stats' => $methodStats,
            'daily_stats' => $dailyStats,
            'user_type_stats' => $userTypeStats,
        ]);
    }

    protected function buildMethodStats(string $startDate, string $endDate, ?string $userType, bool $hasUserType)
    {
        $query = OperationLogModel::where('created_at', '>=', $startDate)
            ->where('created_at', '<=', $endDate)
            ->selectRaw('method, COUNT(*) as count');

        if ($hasUserType && $userType) {
            $query->where('user_type', $userType);
        }

        return $query->groupBy('method')->orderBy('count', 'desc')->get();
    }

    protected function buildUserTypeStats(string $startDate, string $endDate)
    {
        return OperationLogModel::where('created_at', '>=', $startDate)
            ->where('created_at', '<=', $endDate)
            ->selectRaw('user_type, COUNT(*) as count')
            ->groupBy('user_type')
            ->orderBy('count', 'desc')
            ->get();
    }
}
