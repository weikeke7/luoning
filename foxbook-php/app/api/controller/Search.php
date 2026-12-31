<?php

namespace app\api\controller;

use app\model\DiscussModel;
use app\model\PostModel;
use app\model\UsersModel;
use app\service\PostInteractionService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use support\Request;
use support\Response;

class Search extends BaseApi
{
    public function query(Request $request): Response
    {
        try {
            $params = v::input($request->all(), [
                'keyword' => v::stringType()->notEmpty()->length(1, 50)->setName('搜索关键词'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $keyword = trim((string) $params['keyword']);

        $users = UsersModel::with('authTagItems')
            ->where('status', UsersModel::STATUS_NORMAL)
            ->where(function ($query) use ($keyword) {
                $query->where('nickname', 'like', '%' . $keyword . '%')
                    ->orWhere('username', 'like', '%' . $keyword . '%')
                    ->orWhere('sn', 'like', '%' . $keyword . '%');
            })
            ->orderByDesc('fans_count')
            ->orderByDesc('post_count')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $posts = PostModel::with(['user.authTagItems', 'discuss:id,title'])
            ->where('moderation_status', 1)
            ->where('status', PostModel::STATUS_ON_SHELF)
            ->where(function ($query) use ($keyword) {
                $query->where('title', 'like', '%' . $keyword . '%')
                    ->orWhere('content', 'like', '%' . $keyword . '%');
            })
            ->orderByDesc('is_top')
            ->orderByDesc('top_at')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
        (new PostInteractionService())->annotateViewerState($posts, $this->getUserId(false) ?: null);

        $discusses = DiscussModel::with('user')
            ->where('moderation_status', 1)
            ->where(function ($query) use ($keyword) {
                $query->where('title', 'like', '%' . $keyword . '%')
                    ->orWhere('content', 'like', '%' . $keyword . '%');
            })
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(function ($item) {
                $item->content = $this->buildSummary((string) ($item->content ?? ''), 80);
                return $item;
            });

        return $this->success([
            'keyword' => $keyword,
            'users' => $users,
            'posts' => $posts,
            'discusses' => $discusses,
            'user_count' => $users->count(),
            'post_count' => $posts->count(),
            'discuss_count' => $discusses->count(),
        ]);
    }

    private function buildSummary(string $content, int $limit = 80): string
    {
        $plain = trim(preg_replace('/\s+/u', ' ', strip_tags($content)) ?: '');

        if ($plain === '') {
            return '';
        }

        return mb_strimwidth($plain, 0, $limit, '...');
    }
}
