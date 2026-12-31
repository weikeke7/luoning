<?php

namespace app\adminapi\controller;

use app\model\UsersModel;
use app\model\OperationLogModel;
use app\model\AdminsModel;
use app\model\PostModel;
use app\model\CommentsModel;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use support\Db;
use Webman\Http\Request;

class Dashboard extends BaseAdminApi
{
    /**
     * 获取最近操作日志
     */
    public function getRecentLogs(Request $request)
    {
        try {
            $params = v::input($request->get(), [
                'limit' => v::optional(v::intVal()->min(1)->max(100))->setName('limit'),
            ]);
            $limit = $params['limit'] ?? 10;

            $logs = OperationLogModel::with(['user'])
                ->orderBy('created_at', 'desc')
                ->limit($limit)
                ->get();

            return $this->success($logs);
        } catch (\Exception $e) {
            return $this->fail('获取操作日志失败：' . $e->getMessage());
        }
    }


    /**
     * 获取仪表盘统计数据
     */
    public function getStatistics(Request $request)
    {
        try {
            // 用户统计
            $totalUsers = UsersModel::count();
            $todayUsers = UsersModel::whereDate('created_at', date('Y-m-d'))->count();
            // 用户状态：0-正常，-1-禁用；原实现按 status=1 统计会误把禁用用户当成活跃用户
            $activeUsers = UsersModel::where('status', UsersModel::STATUS_NORMAL)->count();
            $weekUsers = UsersModel::whereBetween('created_at', [
                date('Y-m-d', strtotime('-7 days')),
                date('Y-m-d')
            ])->count();

            // 活跃用户量：近7天有登录记录或有用户端操作日志的去重正常用户
            $activeStart = date('Y-m-d 00:00:00', strtotime('-6 days'));
            $loginUserIds = UsersModel::where('status', UsersModel::STATUS_NORMAL)
                ->where('last_login_time', '>=', $activeStart)
                ->pluck('id')
                ->all();
            $operatedUserIds = OperationLogModel::where('user_type', 'user')
                ->whereNotNull('user_id')
                ->where('user_id', '!=', '')
                ->where('created_at', '>=', $activeStart)
                ->distinct()
                ->pluck('user_id')
                ->all();
            $activeUserIds = array_values(array_unique(array_merge($loginUserIds, $operatedUserIds)));
            $activeRecentUsers = empty($activeUserIds)
                ? 0
                : UsersModel::where('status', UsersModel::STATUS_NORMAL)->whereIn('id', $activeUserIds)->count();

            // 管理员统计
            $totalAdmins = AdminsModel::count();
            $activeAdmins = AdminsModel::where('status', 1)->count();

            // 操作日志统计
            $totalLogs = OperationLogModel::count();
            $todayLogs = OperationLogModel::whereDate('created_at', date('Y-m-d'))->count();
            $successLogs = OperationLogModel::where('is_success', 1)->count();
            $errorLogs = OperationLogModel::where('is_success', 0)->count();

            // 计算增长率
            $yesterdayUsers = UsersModel::whereDate('created_at', date('Y-m-d', strtotime('-1 day')))->count();
            $userGrowthRate = $yesterdayUsers > 0 ? round((($todayUsers - $yesterdayUsers) / $yesterdayUsers) * 100, 2) : 0;

            $yesterdayLogs = OperationLogModel::whereDate('created_at', date('Y-m-d', strtotime('-1 day')))->count();
            $logGrowthRate = $yesterdayLogs > 0 ? round((($todayLogs - $yesterdayLogs) / $yesterdayLogs) * 100, 2) : 0;

            $data = [
                'users' => [
                    'total' => $totalUsers,
                    'today' => $todayUsers,
                    'active' => $activeUsers,
                    'active_recent' => $activeRecentUsers,
                    'week' => $weekUsers,
                    'growth_rate' => $userGrowthRate
                ],
                'admins' => [
                    'total' => $totalAdmins,
                    'active' => $activeAdmins
                ],
                'logs' => [
                    'total' => $totalLogs,
                    'today' => $todayLogs,
                    'success' => $successLogs,
                    'error' => $errorLogs,
                    'success_rate' => $totalLogs > 0 ? round(($successLogs / $totalLogs) * 100, 2) : 0,
                    'growth_rate' => $logGrowthRate
                ]
            ];

            return $this->success($data);
        } catch (\Exception $e) {
            return $this->fail('获取统计数据失败：' . $e->getMessage());
        }
    }

    /**
     * 获取用户增长趋势（最近7天）
     */
    public function getUserGrowth(Request $request)
    {
        try {
            $data = [];
            
            for ($i = 6; $i >= 0; $i--) {
                $date = date('Y-m-d', strtotime("-{$i} days"));
                $count = UsersModel::whereDate('created_at', $date)->count();
                
                $data[] = [
                    'date' => $date,
                    'count' => $count,
                    'label' => date('m-d', strtotime($date))
                ];
            }

            return $this->success($data);
        } catch (\Exception $e) {
            return $this->fail('获取用户增长趋势失败：' . $e->getMessage());
        }
    }

    /**
     * 获取系统信息
     */
    public function getSystemInfo(Request $request)
    {
        try {
            $data = [
                'php_version' => PHP_VERSION,
                'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
                'memory_usage' => round(memory_get_usage() / 1024 / 1024, 2) . ' MB',
                'memory_peak' => round(memory_get_peak_usage() / 1024 / 1024, 2) . ' MB',
                'server_time' => date('Y-m-d H:i:s'),
                'timezone' => date_default_timezone_get(),
                'disk_free' => function_exists('disk_free_space') ? round(disk_free_space('.') / 1024 / 1024 / 1024, 2) . ' GB' : 'Unknown',
                'disk_total' => function_exists('disk_total_space') ? round(disk_total_space('.') / 1024 / 1024 / 1024, 2) . ' GB' : 'Unknown'
            ];

            return $this->success($data);
        } catch (\Exception $e) {
            return $this->fail('获取系统信息失败：' . $e->getMessage());
        }
    }

    /**
     * 获取用户分布统计（按登录类型）
     */
    public function getUserDistribution(Request $request)
    {
        try {
            $distribution = UsersModel::select('terminal', Db::raw('count(*) as count'))
                ->groupBy('terminal')
                ->get()
                ->map(function ($item) {
                    $typeMap = [
                        1 => '微信小程序',
                        2 => 'H5网页',
                        3 => 'PC网页',
                        4 => '安卓APP',
                        5 => '苹果APP'
                    ];

                    return [
                        'terminal' => $item->terminal,
                        'name' => $typeMap[$item->terminal],
                        'count' => $item->count
                    ];
                });

            return $this->success($distribution);
        } catch (\Exception $e) {
            return $this->fail('获取用户分布失败：' . $e->getMessage());
        }
    }

    /**
     * 获取用户统计数据
     */
    public function getUserStatistics(Request $request)
    {
        try {
            $today = date('Y-m-d');
            $weekStart = date('Y-m-d', strtotime('-7 days'));
            $monthStart = date('Y-m-01');
            // 不能用 strtotime('-1 month')：在 29/30/31 日会溢出到本月，需从“上月第一天”推算
            $lastMonthStart = date('Y-m-01', strtotime('first day of last month'));
            $lastMonthEnd = date('Y-m-t', strtotime($lastMonthStart));

            $statistics = [
                'today' => UsersModel::whereDate('created_at', $today)->count(),
                'week' => UsersModel::whereBetween('created_at', [$weekStart, $today . ' 23:59:59'])->count(),
                'month' => UsersModel::whereBetween('created_at', [$monthStart, $today . ' 23:59:59'])->count(),
                'lastMonth' => UsersModel::whereBetween('created_at', [$lastMonthStart, $lastMonthEnd . ' 23:59:59'])->count()
            ];

            return $this->success($statistics);
        } catch (\Exception $e) {
            return $this->fail('获取用户统计失败：' . $e->getMessage());
        }
    }

    /**
     * 获取帖子统计数据
     */
    public function getPostStatistics(Request $request)
    {
        try {
            $today = date('Y-m-d');
            $weekStart = date('Y-m-d', strtotime('-7 days'));
            $monthStart = date('Y-m-01');
            // 不能用 strtotime('-1 month')：在 29/30/31 日会溢出到本月，需从“上月第一天”推算
            $lastMonthStart = date('Y-m-01', strtotime('first day of last month'));
            $lastMonthEnd = date('Y-m-t', strtotime($lastMonthStart));

            $statistics = [
                'today' => PostModel::whereDate('created_at', $today)->count(),
                'week' => PostModel::whereBetween('created_at', [$weekStart, $today . ' 23:59:59'])->count(),
                'month' => PostModel::whereBetween('created_at', [$monthStart, $today . ' 23:59:59'])->count(),
                'lastMonth' => PostModel::whereBetween('created_at', [$lastMonthStart, $lastMonthEnd . ' 23:59:59'])->count()
            ];

            return $this->success($statistics);
        } catch (\Exception $e) {
            return $this->fail('获取帖子统计失败：' . $e->getMessage());
        }
    }

    /**
     * 获取评论统计数据
     */
    public function getCommentStatistics(Request $request)
    {
        try {
            $today = date('Y-m-d');
            $weekStart = date('Y-m-d', strtotime('-7 days'));
            $monthStart = date('Y-m-01');
            // 不能用 strtotime('-1 month')：在 29/30/31 日会溢出到本月，需从“上月第一天”推算
            $lastMonthStart = date('Y-m-01', strtotime('first day of last month'));
            $lastMonthEnd = date('Y-m-t', strtotime($lastMonthStart));

            $statistics = [
                'today' => CommentsModel::whereDate('created_at', $today)->count(),
                'week' => CommentsModel::whereBetween('created_at', [$weekStart, $today . ' 23:59:59'])->count(),
                'month' => CommentsModel::whereBetween('created_at', [$monthStart, $today . ' 23:59:59'])->count(),
                'lastMonth' => CommentsModel::whereBetween('created_at', [$lastMonthStart, $lastMonthEnd . ' 23:59:59'])->count()
            ];

            return $this->success($statistics);
        } catch (\Exception $e) {
            return $this->fail('获取评论统计失败：' . $e->getMessage());
        }
    }
}
