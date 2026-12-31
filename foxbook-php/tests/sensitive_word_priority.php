<?php
// 独立词库测试，事务回滚所有测试词，不请求微信。
chdir(dirname(__DIR__));
require 'vendor/autoload.php';
require 'support/bootstrap.php';
use app\model\SensitiveWordModel;
use app\service\SensitiveWordService;
use app\service\ContentModerationService;
use support\Db;
Db::beginTransaction();
try {
    $word = SensitiveWordModel::create(['word' => 'PriorityTest[123]', 'status' => 1]);
    foreach (['prefix PriorityTest[123] suffix', 'prioritytest[123]'] as $text) {
        try { (new SensitiveWordService())->assertAllowed($text); throw new LogicException('未拦截'); }
        catch (RuntimeException $e) { if (!str_contains($e->getMessage(), '敏感词')) throw $e; }
    }
    try { (new ContentModerationService())->prepare('nonexistent-user', 'PriorityTest[123]'); throw new LogicException('未拦截'); }
    catch (RuntimeException $e) { if (!str_contains($e->getMessage(), '敏感词')) throw $e; }
    $word->status = 0; $word->save();
    (new SensitiveWordService())->assertAllowed('PriorityTest[123]');
    echo "PASS enabled literal/case-insensitive matching, priority before identity/network, disabled word allowed\n";
} finally { Db::rollBack(); }
