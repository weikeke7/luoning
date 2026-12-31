<?php
/**
 * 数据库集成测试（必须先应用内容审核升级 SQL）。
 * 运行：php tests/content_moderation_integration.php --run
 * 可选本地HTTP：FOXBOOK_TEST_ADMIN_PASSWORD=... php tests/content_moderation_integration.php --run --http
 * HTTP默认 http://127.0.0.1:8011，可用 FOXBOOK_TEST_HTTP_URL 指定其他本地端口。
 * 不调用微信：文本使用已知响应，图片任务手工入库后走真实 callback/reconcile。
 * start() 要求事务外运行，因此只创建独立 UUID 数据，并在 finally 精确清理。
 */
declare(strict_types=1);

use app\model\BaseModel;
use app\model\CommentsModel;
use app\model\ContentModerationTaskModel;
use app\model\PostModel;
use app\model\SecondhandItemModel;
use app\model\SecondhandMessageModel;
use app\model\UsersModel;
use app\service\ContentModerationService;
use app\service\ContentModerationRetryService;
use Ramsey\Uuid\Uuid;
use support\Db;
use support\Redis;

if (PHP_SAPI !== 'cli' || !in_array('--run', $argv ?? [], true)) {
    fwrite(STDERR, "Usage: php tests/content_moderation_integration.php --run [--http]\nOptional HTTP test requires FOXBOOK_TEST_ADMIN_PASSWORD.\nCreates isolated fixtures in the configured database, then removes them. No WeChat requests.\n");
    exit(2);
}
chdir(dirname(__DIR__));
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/support/bootstrap.php';

final class ModerationIntegrationTest
{
    private ContentModerationService $service;
    private array $rows = [];
    private array $users = [];
    private array $userSnapshots = [];
    private array $traces = [];
    private int $passed = 0;
    private int $failed = 0;
    private string $author;
    private string $recipient;
    private array $tokens = [];
    private ?array $adminSnapshot = null;
    private string $httpMarker = '';

    public function __construct()
    {
        $this->service = new ContentModerationService();
    }

    private function same(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException($message . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    private function rejects(callable $callback, string $contains): void
    {
        try {
            $callback();
        } catch (RuntimeException $e) {
            if (str_contains($e->getMessage(), $contains)) {
                return;
            }
            throw $e;
        }
        throw new RuntimeException('Expected rejection: ' . $contains);
    }

    private function test(string $name, callable $callback): void
    {
        try {
            $callback();
            ++$this->passed;
            echo "PASS {$name}\n";
        } catch (Throwable $e) {
            ++$this->failed;
            fwrite(STDERR, "FAIL {$name}: {$e->getMessage()}\n");
        }
    }

    private function plan(string $suggest = 'pass'): array
    {
        return [
            'version' => Uuid::uuid7()->toString(), 'status' => 0, 'reason' => '',
            'openid' => 'integration-never-send-to-wechat', 'images' => [], 'scene' => 3,
            'text_result' => ['errcode' => 0, 'result' => ['suggest' => $suggest]],
        ];
    }

    private function create(string $class, array $attributes): BaseModel
    {
        $id = Uuid::uuid7()->toString();
        $table = (new $class())->getTable();
        // 先登记 ID，即使 create 抛异常，finally 也不会漏掉可能已落库的数据。
        $this->rows[$table][] = $id;
        return $class::create(['id' => $id] + $attributes);
    }

    private function user(): string
    {
        $user = $this->create(UsersModel::class, [
            'sn' => UsersModel::generateUniqueSn(), 'nickname' => '审核集成测试',
            'openid' => null, 'status' => 0, 'post_count' => 0, 'experience' => 0,
        ]);
        $id = (string) $user->id;
        $this->users[] = $id;
        $this->userSnapshots[$id] = (array) Db::table('users')->where('id', $id)
            ->first(['post_count', 'experience', 'level_id']);
        return $id;
    }

    private function post(array $plan): PostModel
    {
        return $this->create(PostModel::class, [
            'user_id' => $this->author, 'title' => '审核集成测试', 'content' => 'isolated test fixture',
            'comment_count' => 0,
        ] + $this->service->attributes($plan));
    }

    private function comment(PostModel $post, array $plan, ?CommentsModel $parent = null): CommentsModel
    {
        return $this->create(CommentsModel::class, [
            'user_id' => $this->author, 'to_user_id' => $this->recipient, 'post_id' => $post->id,
            'content' => '审核集成测试评论', 'root_id' => $parent?->id ?? '0',
            'parent_id' => $parent?->id ?? '0', 'reply_count' => 0,
        ] + $this->service->attributes($plan));
    }

    private function item(array $plan): SecondhandItemModel
    {
        return $this->create(SecondhandItemModel::class, [
            'user_id' => $this->recipient, 'category_id' => Uuid::uuid7()->toString(),
            'title' => '审核集成测试闲置', 'content' => 'isolated fixture', 'price' => 1,
            'images' => [], 'region_code' => 'test', 'region_text' => 'test', 'contact' => 'test',
            'status' => 10, 'message_count' => 0,
        ] + $this->service->attributes($plan));
    }

    private function message(SecondhandItemModel $item, array $plan): SecondhandMessageModel
    {
        return $this->create(SecondhandMessageModel::class, [
            'item_id' => $item->id, 'from_user_id' => $this->author, 'to_user_id' => $this->recipient,
            'content' => '审核集成测试留言',
        ] + $this->service->attributes($plan));
    }

    private function tasks(string $type, BaseModel $row, int $images = 2): array
    {
        $base = ['type' => $type, 'target_id' => $row->id, 'version' => $row->moderation_version];
        $this->create(ContentModerationTaskModel::class, $base + [
            'kind' => 'text', 'object_key' => '', 'object_hash' => hash('sha256', ''),
            'status' => 'pass', 'result' => ['errcode' => 0, 'result' => ['suggest' => 'pass']],
            'attempts' => 1, 'completed_at' => date('Y-m-d H:i:s'),
        ]);
        $traces = [];
        for ($i = 0; $i < $images; ++$i) {
            $trace = 'integration-' . Uuid::uuid7()->toString();
            $key = 'integration/' . $trace . '.jpg';
            $this->traces[] = $trace;
            $traces[] = $trace;
            $this->create(ContentModerationTaskModel::class, $base + [
                'kind' => 'image', 'object_key' => $key, 'object_hash' => hash('sha256', $key),
                'status' => 'pending', 'trace_id' => $trace, 'attempts' => 1,
            ]);
        }
        $this->service->reconcile($type, (string) $row->id);
        return $traces;
    }

    private function callback(string $trace, string $suggest = 'pass', int $error = 0): void
    {
        $this->same(true, $this->service->callback([
            'trace_id' => $trace, 'errcode' => $error, 'result' => ['suggest' => $suggest],
        ]), 'known trace must be handled');
    }

    private function status(BaseModel $row, int $expected): void
    {
        $this->same($expected, (int) $row->refresh()->moderation_status, 'moderation status');
    }

    private function sideEffects(): array
    {
        return [
            'users' => Db::table('users')->whereIn('id', $this->users)->orderBy('id')
                ->get(['id', 'post_count', 'experience', 'level_id'])->map(fn ($row) => (array) $row)->all(),
            'messages' => Db::table('message')->whereIn('to_user_id', $this->users)->count(),
            'experience_logs' => Db::table('user_experience_log')->whereIn('user_id', $this->users)->count(),
            'daily' => Db::table('user_experience_daily')->whereIn('user_id', $this->users)->orderBy('id')
                ->get(['id', 'reward_count', 'reward_experience'])->map(fn ($row) => (array) $row)->all(),
        ];
    }

    private function reapprove(string $type, BaseModel $row): void
    {
        $plan = $this->plan();
        $row->update($this->service->attributes($plan));
        $this->service->start($type, $row, $plan);
        $this->status($row, 1);
    }

    private function http(string $path, array $data = [], ?string $token = null, bool $post = false): array
    {
        $base = rtrim((string) (getenv('FOXBOOK_TEST_HTTP_URL') ?: 'http://127.0.0.1:8011'), '/');
        if (!preg_match('~^http://(?:127\.0\.0\.1|localhost)(?::\d+)?$~', $base)) {
            throw new RuntimeException('HTTP tests are restricted to a local server');
        }
        $headers = ['Content-Type: application/json', 'User-Agent: ' . $this->httpMarker];
        if ($token !== null) {
            $headers[] = 'authorization: ' . $token;
        }
        $url = $base . $path . (!$post && $data !== [] ? '?' . http_build_query($data) : '');
        $options = ['method' => $post ? 'POST' : 'GET', 'header' => implode("\r\n", $headers), 'timeout' => 10, 'ignore_errors' => true];
        if ($post) {
            $options['content'] = json_encode($data, JSON_THROW_ON_ERROR);
        }
        $body = file_get_contents($url, false, stream_context_create(['http' => $options]));
        $result = json_decode((string) $body, true);
        if (!is_array($result) || !isset($result['code'])) {
            throw new RuntimeException('HTTP endpoint returned an invalid JSON envelope');
        }
        return $result;
    }

    private function testHttp(): void
    {
        $this->httpMarker = 'moderation-integration-' . Uuid::uuid7()->toString();
        $password = getenv('FOXBOOK_TEST_ADMIN_PASSWORD');
        if (!$password) {
            throw new RuntimeException('--http requires FOXBOOK_TEST_ADMIN_PASSWORD');
        }
        $username = (string) (getenv('FOXBOOK_TEST_ADMIN_USER') ?: 'admin');
        $admin = Db::table('admins')->where('username', $username)->first(['id', 'last_login_time', 'last_login_ip', 'updated_at']);
        if (!$admin) {
            throw new RuntimeException('Configured test administrator does not exist');
        }
        $this->adminSnapshot = (array) $admin;
        $login = $this->http('/adminapi/auth/login', ['username' => $username, 'password' => $password, 'remember' => false], null, true);
        $this->same(200, (int) $login['code'], 'admin login');
        $token = (string) ($login['result']['token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('Admin login did not issue a token');
        }
        $this->tokens[] = $token;
        // 使用独立测试用户的临时登录映射验证普通用户不能冒充管理员，不输出任何token。
        $userToken = Uuid::uuid7()->toString();
        $this->tokens[] = $userToken;
        Redis::setex($userToken, 60, $this->author);
        $plan = $this->plan('review');
        $post = $this->post($plan);
        $this->service->start('post', $post, $plan);
        $data = ['id' => (string) $post->id];
        $this->same(2001, (int) $this->http('/adminapi/post/getPostDetail', $data)['code'], 'anonymous admin detail');
        $this->same(2001, (int) $this->http('/adminapi/post/auditContent', $data + ['approve' => true], null, true)['code'], 'anonymous audit');
        $this->same(2001, (int) $this->http('/adminapi/post/auditContent', $data + ['approve' => true], $userToken, true)['code'], 'ordinary user is not an admin');
        $detail = $this->http('/adminapi/post/getPostDetail', $data, $token);
        $this->same(200, (int) $detail['code'], 'admin detail');
        $this->same(2, (int) $detail['result']['moderation_status'], 'detail exposes manual state');
        $approval = $this->http('/adminapi/post/auditContent', $data + [
            'approve' => true, 'admin_id' => 'spoofed-integration-admin',
        ], $token, true);
        $this->same(200, (int) $approval['code'], 'manual HTTP approval: ' . (string) ($approval['message'] ?? ''));
        $this->status($post, 1);
        $this->same((string) $admin->id, (string) Db::table('content_moderation_log')
            ->where('type', 'post')->where('target_id', $post->id)->where('decision', 'approve')
            ->value('admin_id'), 'audit log uses trusted authenticated admin, not body admin_id');
        $effects = $this->sideEffects();
        $this->same(400, (int) $this->http('/adminapi/post/auditContent', $data + ['approve' => true], $token, true)['code'], 'repeated HTTP approval rejected');
        $this->same($effects, $this->sideEffects(), 'repeated HTTP audit has no effects');
        foreach ([0, 4] as $status) {
            $pending = $this->post($this->plan());
            $pending->update(['moderation_status' => $status]);
            $this->same(400, (int) $this->http('/adminapi/post/auditContent', [
                'id' => (string) $pending->id, 'approve' => true,
            ], $token, true)['code'], 'HTTP cannot manually bypass pending/error');
            $this->status($pending, $status);
        }
    }

    public function run(): int
    {
        try {
            // 前置结构验证：迁移未完成时，在写任何测试数据之前失败。
            foreach (['users', 'post', 'comments', 'secondhand_item', 'secondhand_message',
                'content_moderation_task', 'content_moderation_log', 'user_experience_log',
                'user_experience_daily', 'user_experience_rule', 'user_level', 'message'] as $table) {
                Db::table($table)->limit(1)->get();
            }
            foreach (['post', 'comments', 'secondhand_item', 'secondhand_message'] as $table) {
                Db::table($table)->limit(1)->get(['moderation_status', 'moderation_version']);
            }
            $this->author = $this->user();
            $this->recipient = $this->user();

            $this->test('missing openid fails before network', function () {
                $this->rejects(fn () => $this->service->prepare($this->author, 'test'), '微信登录');
            });
            $this->test('start rejects an active business transaction', function () {
                $plan = $this->plan();
                $post = $this->post($plan);
                Db::beginTransaction();
                try {
                    $this->rejects(fn () => $this->service->start('post', $post, $plan), '业务事务提交后');
                } finally {
                    Db::rollBack();
                }
            });
            $this->test('text pass publishes post once across duplicate start/reconcile/version', function () {
                $before = (int) UsersModel::find($this->author)->post_count;
                $beforeExperience = (int) UsersModel::find($this->author)->experience;
                $plan = $this->plan();
                $post = $this->post($plan);
                $this->status($post, 0);
                $this->service->start('post', $post, $plan);
                $this->status($post, 1);
                $this->same($before + 1, (int) UsersModel::find($this->author)->post_count, 'post counter');
                $rule = Db::table('user_experience_rule')->where('scene', 'publish_post')->first();
                $reward = $rule && (int) $rule->status === 1 && (int) $rule->experience > 0
                    && ((int) $rule->daily_limit_experience === 0 || (int) $rule->daily_limit_experience >= (int) $rule->experience)
                    ? (int) $rule->experience : 0;
                $this->same($beforeExperience + $reward, (int) UsersModel::find($this->author)->experience, 'configured post reward');
                $this->same($reward > 0 ? 1 : 0, Db::table('user_experience_log')->where('user_id', $this->author)
                    ->where('biz_id', $post->id)->count(), 'post reward log');
                $effects = $this->sideEffects();
                $this->service->start('post', $post, $plan);
                $this->service->reconcile('post', (string) $post->id);
                $this->reapprove('post', $post);
                $this->same($effects, $this->sideEffects(), 'post rewards/counter must be idempotent');
                $this->same(2, ContentModerationTaskModel::where('target_id', $post->id)->count(), 'one text task per version');
            });
            $this->test('every image must pass and duplicate callback cannot duplicate publication', function () {
                $post = $this->post($this->plan());
                $before = $this->sideEffects();
                $traces = $this->tasks('post', $post);
                $this->status($post, 0);
                $this->same($before, $this->sideEffects(), 'pending image must not publish');
                $this->callback($traces[0]);
                $this->status($post, 0);
                $this->same($before, $this->sideEffects(), 'partial image pass must not publish');
                $this->callback($traces[1]);
                $this->status($post, 1);
                $effects = $this->sideEffects();
                $this->callback($traces[1], 'risky');
                $this->callback($traces[0]);
                $this->status($post, 1);
                $this->same($effects, $this->sideEffects(), 'duplicate callback side effects');
            });
            $this->test('review/risky require manual status; manual approval/rejection are final', function () {
                foreach (['review', 'risky'] as $suggest) {
                    $plan = $this->plan($suggest);
                    $post = $this->post($plan);
                    $this->service->start('post', $post, $plan);
                    $this->status($post, 2);
                    $approve = $suggest === 'review';
                    $this->service->review('post', (string) $post->id, $approve, 'integration review', $this->recipient);
                    $this->status($post, $approve ? 1 : 3);
                    $effects = $this->sideEffects();
                    $this->service->reconcile('post', (string) $post->id);
                    $this->status($post, $approve ? 1 : 3);
                    $this->same($effects, $this->sideEffects(), 'manual finality');
                }
            });
            $this->test('pending/error/approved/rejected cannot be manually approved', function () {
                foreach ([0, 1, 3, 4] as $status) {
                    $post = $this->post($this->plan());
                    $post->update(['moderation_status' => $status]);
                    $this->rejects(fn () => $this->service->review('post', (string) $post->id, true, '', $this->recipient), '仅微信已转人工');
                }
            });
            $this->test('image risky waits for remaining image, then enters manual; error never publishes', function () {
                $post = $this->post($this->plan());
                $traces = $this->tasks('post', $post);
                $this->callback($traces[0], 'risky');
                $this->status($post, 0);
                $this->callback($traces[1]);
                $this->status($post, 2);
                $post2 = $this->post($this->plan());
                $trace = $this->tasks('post', $post2, 1)[0];
                $before = $this->sideEffects();
                $this->callback($trace, 'pass', 50001);
                $this->status($post2, 4);
                $this->same($before, $this->sideEffects(), 'error cannot publish');
                $this->rejects(fn () => $this->service->review('post', (string) $post2->id, true, '', $this->recipient), '仅微信已转人工');
            });
            $this->test('malformed/failed text response enters error', function () {
                foreach ([['errcode' => -1], ['errcode' => 0, 'result' => []]] as $response) {
                    $plan = $this->plan();
                    $plan['text_result'] = $response;
                    $post = $this->post($plan);
                    $before = $this->sideEffects();
                    $this->service->start('post', $post, $plan);
                    $this->status($post, 4);
                    $this->same($before, $this->sideEffects(), 'failed text cannot publish');
                }
            });
            $this->test('old version callback cannot change current version', function () {
                $post = $this->post($this->plan());
                $oldTrace = $this->tasks('post', $post, 1)[0];
                $newPlan = $this->plan('review');
                $post->update($this->service->attributes($newPlan));
                $this->service->start('post', $post, $newPlan);
                $this->status($post, 2);
                $before = $this->sideEffects();
                $this->callback($oldTrace);
                $this->status($post, 2);
                $this->same($newPlan['version'], (string) $post->moderation_version, 'current version retained');
                $this->same($before, $this->sideEffects(), 'old callback cannot publish');
            });
            $this->test('comment/reply publication counters, experience and notifications are idempotent', function () {
                $plan = $this->plan();
                $post = $this->post($plan);
                $this->service->start('post', $post, $plan);
                $plan = $this->plan();
                $comment = $this->comment($post, $plan);
                $beforeMessages = $this->sideEffects()['messages'];
                $beforeExperience = (int) UsersModel::find($this->author)->experience;
                $this->service->start('comment', $comment, $plan);
                $this->status($comment, 1);
                $this->same(1, (int) $post->refresh()->comment_count, 'root comment counter');
                $this->same($beforeMessages + 1, $this->sideEffects()['messages'], 'comment notification');
                $reward = (int) Db::table('user_experience_log')->where('user_id', $this->author)
                    ->where('biz_id', $comment->id)->sum('change_value');
                $this->same($beforeExperience + $reward, (int) UsersModel::find($this->author)->experience, 'comment reward balance/log consistency');
                $plan = $this->plan();
                $reply = $this->comment($post, $plan, $comment);
                $this->service->start('comment', $reply, $plan);
                $this->same(2, (int) $post->refresh()->comment_count, 'reply post counter');
                $this->same(1, (int) $comment->refresh()->reply_count, 'root reply counter');
                $effects = $this->sideEffects();
                $this->service->reconcile('comment', (string) $reply->id);
                $this->reapprove('comment', $reply);
                $this->same($effects, $this->sideEffects(), 'comment rewards and notifications');
                $this->same(2, (int) $post->refresh()->comment_count, 'no duplicate comment count');
                $this->same(1, (int) $comment->refresh()->reply_count, 'no duplicate reply count');
            });
            $this->test('deleted post/parent comment cannot be revived by callback', function () {
                $plan = $this->plan();
                $post = $this->post($plan);
                $this->service->start('post', $post, $plan);
                $comment = $this->comment($post, $this->plan());
                $trace = $this->tasks('comment', $comment, 1)[0];
                PostModel::whereKey($post->id)->delete();
                $effects = $this->sideEffects();
                $this->callback($trace);
                $this->status($comment, 4);
                $this->same($effects, $this->sideEffects(), 'deleted post cannot publish child');

                $plan = $this->plan();
                $post = $this->post($plan);
                $this->service->start('post', $post, $plan);
                $plan = $this->plan();
                $parent = $this->comment($post, $plan);
                $this->service->start('comment', $parent, $plan);
                $reply = $this->comment($post, $this->plan(), $parent);
                $trace = $this->tasks('comment', $reply, 1)[0];
                CommentsModel::whereKey($parent->id)->delete();
                $effects = $this->sideEffects();
                $this->callback($trace);
                $this->status($reply, 4);
                $this->same($effects, $this->sideEffects(), 'deleted parent cannot publish reply');
            });
            $this->test('item message publication count and notification are idempotent', function () {
                $plan = $this->plan();
                $item = $this->item($plan);
                $this->service->start('secondhand', $item, $plan);
                $this->same(20, (int) $item->status, 'approved item is listed');
                $plan = $this->plan();
                $message = $this->message($item, $plan);
                $before = $this->sideEffects()['messages'];
                $this->service->start('secondhand_message', $message, $plan);
                $this->status($message, 1);
                $this->same(1, (int) $item->refresh()->message_count, 'message count');
                $this->same($before + 1, $this->sideEffects()['messages'], 'message notification');
                $effects = $this->sideEffects();
                $this->service->reconcile('secondhand_message', (string) $message->id);
                $this->reapprove('secondhand_message', $message);
                $this->same($effects, $this->sideEffects(), 'message side effects');
                $this->same(1, (int) $item->refresh()->message_count, 'no duplicate message count');
            });
            $this->test('retry rejects non-owner, final/manual states, fresh pending and missing openid without network', function () {
                $retry = new ContentModerationRetryService();
                $post = $this->post($this->plan());
                $post->update(['moderation_status' => 4]);
                $before = $this->sideEffects();
                $version = (string) $post->moderation_version;
                $this->rejects(fn () => $retry->retry('post', (string) $post->id, $this->recipient), '自己提交');
                $this->rejects(fn () => $retry->retry('post', (string) $post->id, $this->author), '微信登录');
                foreach ([1, 2, 3] as $status) {
                    $post->update(['moderation_status' => $status]);
                    $this->rejects(fn () => $retry->retry('post', (string) $post->id, $this->author), '仅检测异常或超时');
                }
                $post->update(['moderation_status' => 0]);
                $this->rejects(fn () => $retry->retry('post', (string) $post->id, $this->author), '尚未超时');
                $this->same($version, (string) $post->refresh()->moderation_version, 'rejected retry must not change version');
                $this->same($before, $this->sideEffects(), 'rejected retry has no publication effects');
            });
            $this->test('timeout recovery fails closed with/without tasks and ignores late callbacks', function () {
                $without = $this->post($this->plan());
                $with = $this->post($this->plan());
                $trace = $this->tasks('post', $with, 1)[0];
                $fresh = $this->post($this->plan());
                $ids = [(string) $without->id, (string) $with->id];
                $old = '2000-01-01 00:00:00';
                Db::table('post')->whereIn('id', $ids)->update(['updated_at' => $old]);
                Db::table('content_moderation_task')->where('target_id', $with->id)
                    ->update(['created_at' => $old, 'updated_at' => $old]);
                // recoverBatch 是全库扫描；限额2且先验证最老两行恰好是自己的fixture，绝不触碰真实内容。
                $candidates = PostModel::where('moderation_status', 0)
                    ->where('updated_at', '<=', date('Y-m-d H:i:s', time() - ContentModerationRetryService::TIMEOUT_SECONDS))
                    ->orderBy('updated_at')->limit(2)->pluck('id')->map(fn ($id) => (string) $id)->all();
                sort($ids);
                sort($candidates);
                $this->same($ids, $candidates, 'recovery batch must contain only owned fixtures');
                $before = $this->sideEffects();
                $this->same(2, (new ContentModerationRetryService())->recoverBatch(2), 'two timed-out fixtures recovered');
                $this->status($without, 4);
                $this->status($with, 4);
                $this->status($fresh, 0);
                $this->same('error', (string) ContentModerationTaskModel::where('trace_id', $trace)->value('status'), 'pending task becomes timeout error');
                $this->callback($trace);
                $this->status($with, 4);
                $this->service->reconcile('post', (string) $without->id);
                $this->status($without, 4);
                foreach ([$without, $with, $fresh] as $row) {
                    $this->rejects(fn () => $this->service->review('post', (string) $row->id, true, '', $this->recipient), '仅微信已转人工');
                }
                $this->same($before, $this->sideEffects(), 'recovery and late callback never publish');
            });
            $this->test('delisted/deleted item cannot publish delayed message or relist itself', function () {
                foreach ([40, 50, null] as $status) {
                    $plan = $this->plan();
                    $item = $this->item($plan);
                    $this->service->start('secondhand', $item, $plan);
                    $message = $this->message($item, $this->plan());
                    $trace = $this->tasks('secondhand_message', $message, 1)[0];
                    if ($status === null) {
                        SecondhandItemModel::whereKey($item->id)->delete();
                    } else {
                        $item->update(['status' => $status]);
                        $this->service->reconcile('secondhand', (string) $item->id);
                        $this->same($status, (int) $item->refresh()->status, 'ended item cannot relist');
                    }
                    $effects = $this->sideEffects();
                    $this->callback($trace);
                    $this->status($message, 4);
                    $this->same($effects, $this->sideEffects(), 'ended parent cannot publish message');
                }
            });
            if (in_array('--http', $GLOBALS['argv'], true)) {
                $this->test('HTTP admin detail/audit/authentication and repeated audit', fn () => $this->testHttp());
            }
        } finally {
            $this->cleanup();
        }
        echo "RESULT {$this->passed} passed, {$this->failed} failed; isolated fixtures removed.\n";
        return $this->failed === 0 ? 0 : 1;
    }

    private function cleanup(): void
    {
        foreach ($this->tokens as $token) {
            Redis::del($token);
        }
        if ($this->adminSnapshot !== null) {
            $snapshot = $this->adminSnapshot;
            $id = $snapshot['id'];
            unset($snapshot['id']);
            Db::table('admins')->where('id', $id)->update($snapshot);
        }
        if ($this->httpMarker !== '') {
            Db::table('operation_logs')->where('user_agent', $this->httpMarker)->delete();
        }
        if ($this->rows === []) {
            return;
        }
        Db::transaction(function () {
            $targetIds = array_merge(...array_values($this->rows));
            Db::table('content_moderation_log')->whereIn('target_id', $targetIds)->delete();
            if ($this->traces !== []) {
                Db::table('content_moderation_log')->whereIn('trace_id', $this->traces)->delete();
            }
            Db::table('content_moderation_task')->whereIn('target_id', $targetIds)->delete();
            if ($this->users !== []) {
                Db::table('message')->whereIn('to_user_id', $this->users)->delete();
                Db::table('message')->whereIn('user_id', $this->users)->delete();
                Db::table('user_experience_log')->whereIn('user_id', $this->users)->delete();
                Db::table('user_experience_daily')->whereIn('user_id', $this->users)->delete();
                foreach ($this->userSnapshots as $id => $snapshot) {
                    Db::table('users')->where('id', $id)->update($snapshot);
                    $restored = (array) Db::table('users')->where('id', $id)->first(array_keys($snapshot));
                    $this->same($snapshot, $restored, 'own user counters restored before removal');
                }
            }
            foreach (array_reverse($this->rows, true) as $table => $ids) {
                Db::table($table)->whereIn('id', $ids)->delete();
                $this->same(0, Db::table($table)->whereIn('id', $ids)->count(), 'fixture cleanup ' . $table);
            }
        });
    }
}

try {
    exit((new ModerationIntegrationTest())->run());
} catch (Throwable $e) {
    fwrite(STDERR, "FATAL {$e->getMessage()}\n{$e->getTraceAsString()}\n");
    exit(1);
}
