<?php
namespace app\install\controller;

use support\Request;
use support\Response;
use think\Template;
use PDO;
use Ramsey\Uuid\Uuid;

class Index
{
    protected $view;

    public function __construct()
    {
        // 初始化模板引擎配置
        $config = [
            'view_path' => app_path() . '/install/view/',
            'cache_path' => runtime_path() . '/views/',
            'view_suffix' => 'html',
        ];
        $this->view = new Template($config);
    }

    /**
     * 渲染模板
     */
    protected function fetch($template, $vars = [])
    {
        ob_start();
        $this->view->fetch($template, $vars);
        $content = ob_get_clean();
        return response($content);
    }

    /**
     * 解析 .env 配置文件 (私有辅助方法)
     */
    private function getEnvConfig()
    {
        $envFile = base_path() . '/.env';
        if (!file_exists($envFile)) {
            throw new \Exception('.env 配置文件不存在');
        }

        $env = [];
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || str_starts_with($line, '#')) continue;
            
            $parts = explode('=', $line, 2);
            if (count($parts) === 2) {
                $key = trim($parts[0]);
                $val = trim($parts[1]);
                // 去除首尾的引号
                if ((str_starts_with($val, '"') && str_ends_with($val, '"')) || 
                    (str_starts_with($val, "'") && str_ends_with($val, "'"))) {
                    $val = substr($val, 1, -1);
                }
                $env[$key] = $val;
            }
        }
        return $env;
    }

    /**
     * 将值转为安全的 dotenv 行。
     */
    private function buildEnvLine(string $key, $value): string
    {
        $value = (string) $value;
        $escaped = addcslashes($value, "\\\"\n\r\t");
        return sprintf("%s=\"%s\"\n", $key, $escaped);
    }

    /**
     * 仅写入安装阶段必需的数据库与 Redis 配置。
     */
    private function writeInstallEnv(array $config): void
    {
        $envContent = '';
        foreach ($config as $key => $value) {
            $envContent .= $this->buildEnvLine($key, $value);
        }

        file_put_contents(base_path() . '/.env', $envContent);
    }

    /**
     * 安装首页
     */
    public function index(Request $request)
    {
        return $this->fetch('index/index');
    }

    /**
     * 第一步：环境检测
     */
    public function step1(Request $request)
    {
        $data = [
            'php_version' => PHP_VERSION,
            'php_version_ok' => version_compare(PHP_VERSION, '8.1.0', '>='), // PHP版本 >= 8.1
            'curl' => extension_loaded('curl'), // cURL 扩展
            'openssl' => extension_loaded('openssl'), // OpenSSL 扩展
            'simplexml' => extension_loaded('simplexml'), // SimpleXML 扩展
            'fileinfo' => extension_loaded('fileinfo'), // FileInfo 扩展
            'pdo' => extension_loaded('pdo'), // PDO 扩展
            'pdo_mysql' => extension_loaded('pdo_mysql'), // PDO MySQL 扩展
        ];
        // 检测所有必需项
        $data['all_ok'] = $data['php_version_ok'] && $data['curl'] && $data['openssl'] && $data['simplexml'] && $data['fileinfo'] && $data['pdo'] && $data['pdo_mysql'];
        
        return $this->fetch('index/step1', $data);
    }

    /**
     * 第二步：数据库配置 (页面)
     */
    public function step2(Request $request)
    {
        return $this->fetch('index/step2');
    }

    /**
     * 第二步：检测数据库连接并保存配置
     */
    public function step2_check(Request $request)
    {
        if ($request->method() !== 'POST') return json(['code' => 0, 'msg' => '非法请求']);

        $host = trim((string)$request->post('host'));
        $port = trim((string)$request->post('port'));
        $user = trim((string)$request->post('user'));
        $password = (string)$request->post('password');
        $dbname = trim((string)$request->post('dbname'));
        $prefix = trim((string)$request->post('prefix', 'fox_'));
        $redisHost = trim((string)$request->post('redis_host', '127.0.0.1'));
        $redisPort = trim((string)$request->post('redis_port', '6379'));
        $redisUsername = trim((string)$request->post('redis_username', ''));
        $redisPassword = (string)$request->post('redis_password', '');
        $redisDatabase = trim((string)$request->post('redis_database', '0'));

        if ($host === '' || $port === '' || $user === '' || $dbname === '') {
            return json(['code' => 0, 'msg' => '请完整填写 MySQL 配置']);
        }

        if ($redisHost === '' || $redisPort === '' || $redisDatabase === '') {
            return json(['code' => 0, 'msg' => '请完整填写 Redis 配置']);
        }

        try {
            // 尝试连接数据库
            $dsn = "mysql:host=$host;port=$port;charset=utf8mb4";
            $pdo = new PDO($dsn, $user, $password);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            // 如果数据库不存在则创建
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

            $this->writeInstallEnv([
                'DB_HOST' => $host,
                'DB_PORT' => $port,
                'DB_NAME' => $dbname,
                'DB_USER' => $user,
                'DB_PASSWORD' => $password,
                'DB_PREFIX' => $prefix,
                'REDIS_CLIENT' => 'predis',
                'REDIS_HOST' => $redisHost,
                'REDIS_PORT' => $redisPort,
                'REDIS_USERNAME' => $redisUsername,
                'REDIS_PASSWORD' => $redisPassword,
                'REDIS_DATABASE' => $redisDatabase,
            ]);
            return json(['code' => 1, 'msg' => '配置保存成功']);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '数据库连接失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 第二步：准备SQL数据
     */
    public function step2_prepare(Request $request)
    {
        if ($request->method() !== 'POST') return json(['code' => 0, 'msg' => '非法请求']);
        
        $prefix = $request->post('prefix', 'fox_');
        $sqlFile = base_path() . '/database.sql';
        
        if (!file_exists($sqlFile)) {
             return json(['code' => 0, 'msg' => '未找到数据库文件 database.sql']);
        }
        
        try {
            $sql = file_get_contents($sqlFile);
            // 统一换行符
            $sql = str_replace("\r\n", "\n", $sql);
            // 去除SQL注释
            $sql = preg_replace('/^--.*$/m', '', $sql); 
            $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);
            
            // 替换表前缀
            if ($prefix !== 'fox_') {
                $sql = str_replace("`fox_", "`$prefix", $sql);
            }
            
            // 简单且稳健的分割方式：
            // 标准SQL转储文件通常在每条语句结束的分号后会有换行符。
            $statements = explode(";\n", $sql);
            
            $validStatements = [];
            foreach ($statements as $stmt) {
                $stmt = trim($stmt);
                if (!empty($stmt)) {
                    $validStatements[] = $stmt . ';';
                }
            }
            
            // 缓存处理后的SQL语句到临时文件
            $cacheFile = runtime_path() . '/install_sql.php';
        
            // 考虑到安装程序的简单性，这里直接保存数组，但增加内存限制
            ini_set('memory_limit', '256M');
            
            $content = "<?php return " . var_export($validStatements, true) . ";";
            file_put_contents($cacheFile, $content);
            
            return json(['code' => 1, 'data' => ['count' => count($validStatements)]]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '解析SQL文件失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 第二步：执行SQL批次
     */
    public function step2_install(Request $request)
    {
        if ($request->method() !== 'POST') return json(['code' => 0, 'msg' => '非法请求']);
        
        $start = (int)$request->post('start', 0);
        $limit = (int)$request->post('limit', 20);
        
        // 获取数据库连接
        try {
            $env = $this->getEnvConfig();
            
            $dsn = "mysql:host={$env['DB_HOST']};port={$env['DB_PORT']};dbname={$env['DB_NAME']};charset=utf8mb4";
            $pdo = new PDO($dsn, $env['DB_USER'], $env['DB_PASSWORD']);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '数据库连接断开，请重试: ' . $e->getMessage()]);
        }

        // 读取缓存的SQL
        $cacheFile = runtime_path() . '/install_sql.php';
        if (!file_exists($cacheFile)) {
            return json(['code' => 0, 'msg' => '安装数据丢失，请刷新重试']);
        }
        
        $statements = require $cacheFile;
        $total = count($statements);
        $end = min($start + $limit, $total);
        
        for ($i = $start; $i < $end; $i++) {
            try {
                // PDO::exec 执行 SQL
                $pdo->exec($statements[$i]);
            } catch (\Exception $e) {
                $msg = $e->getMessage();
                
                // 忽略非关键错误
                if (str_contains($msg, 'already exists') || stripos($statements[$i], 'DROP TABLE') === 0) {
                     continue;
                }
                
                // 如果是空语句（只有分号），忽略
                if (trim($statements[$i]) === ';') {
                    continue;
                }

                return json(['code' => 0, 'msg' => "SQL执行错误 (第{$i}条): " . $msg]);
            }
        }
        
        // 如果是最后一批，清理缓存
        if ($end >= $total) {
            @unlink($cacheFile);
        }
        
        return json(['code' => 1, 'data' => ['next' => $end]]);
    }

    /**
     * 第三步：管理员配置
     */
    public function step3(Request $request)
    {
         if ($request->method() === 'POST') {
            $username = $request->post('username');
            $password = $request->post('password');
            $email = $request->post('email', '');
            
            if (empty($username) || empty($password)) {
                return json(['code' => 0, 'msg' => '用户名和密码不能为空']);
            }

            if (strlen($password) < 6) {
                return json(['code' => 0, 'msg' => '管理员密码长度不能少于6位']);
            }

            try {
                // 读取 .env 配置连接数据库
                $env = $this->getEnvConfig();
                
                $dsn = "mysql:host={$env['DB_HOST']};port={$env['DB_PORT']};dbname={$env['DB_NAME']};charset=utf8mb4";
                $pdo = new PDO($dsn, $env['DB_USER'], $env['DB_PASSWORD']);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                
                $tablePrefix = $env['DB_PREFIX'] ?? 'fox_';

                // 清空管理员表
                $pdo->exec("TRUNCATE TABLE `{$tablePrefix}admins`");
                
                // 插入新管理员
                $id = Uuid::uuid7()->toString();
                $roleId = '1'; // 假设 1 是超级管理员角色ID
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $realName = '超级管理员';
                $now = date('Y-m-d H:i:s');
                
                $stmt = $pdo->prepare("INSERT INTO `{$tablePrefix}admins` (id, role_id, username, password, real_name, email, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$id, $roleId, $username, $hash, $realName, $email, $now, $now]);
                
                // 创建安装锁文件
                file_put_contents(base_path() . '/install.lock', 'Installed at ' . $now);
                
                return json(['code' => 1, 'msg' => '安装完成']);
            } catch (\Exception $e) {
                return json(['code' => 0, 'msg' => '创建管理员失败: ' . $e->getMessage()]);
            }
         }
         return $this->fetch('index/step3');
    }
    
    /**
     * 安装成功页
     */
    public function success(Request $request) {
        return $this->fetch('index/success');
    }
}
