<?php

namespace app\service;

use app\model\AgreementModel;
use app\model\CategoryModel;
use app\model\CommentsModel;
use app\model\LinkModel;
use app\model\MessageModel;
use app\model\PostModel;
use app\model\UsersModel;
use support\Db;

class FrontendPageDataService
{
    private ?array $categoryCache = null;
    private ?array $categoryMapCache = null;
    private ?array $linkCache = null;
    private ?array $linkModelCache = null;
    private ?array $agreementCache = null;
    private ?array $siteConfigCache = null;
    private ?array $siteStatsCache = null;
    private ?array $webTopNavCache = null;

    public function __construct(
        private readonly PlatformConfigService $platformConfigService = new PlatformConfigService(),
        private readonly WebTopNavService $webTopNavService = new WebTopNavService(),
    ) {
    }

    public function getCategories(): array
    {
        if ($this->categoryCache !== null) {
            return $this->categoryCache;
        }

        $categoryCountMap = Db::table('post')
            ->selectRaw('category_id, COUNT(*) as total')
            ->where('moderation_status', 1)
            ->where('status', PostModel::STATUS_ON_SHELF)
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->pluck('total', 'category_id')
            ->all();

        $this->categoryCache = CategoryModel::orderBy('created_at')
            ->get()
            ->map(function ($category) use ($categoryCountMap) {
                return [
                    'id' => (string) $category->id,
                    'name' => (string) $category->name,
                    'count' => (int) ($categoryCountMap[(string) $category->id] ?? $categoryCountMap[$category->id] ?? 0),
                ];
            })
            ->all();

        $this->categoryMapCache = null;

        return $this->categoryCache;
    }

    public function findCategoryById(string $categoryId): ?array
    {
        if ($categoryId === '') {
            return null;
        }

        if ($this->categoryMapCache === null) {
            $this->categoryMapCache = [];

            foreach ($this->getCategories() as $category) {
                $this->categoryMapCache[(string) $category['id']] = $category;
            }
        }

        return $this->categoryMapCache[$categoryId] ?? null;
    }

    public function getLinks(): array
    {
        if ($this->linkCache !== null) {
            return $this->linkCache;
        }

        $this->linkCache = array_map(function ($link) {
            return [
                'title' => $link->title ?: '推荐内容',
                'url' => $link->url ?: '#',
            ];
        }, $this->getLinkModels());

        return $this->linkCache;
    }

    public function getLinkModels(): array
    {
        if ($this->linkModelCache !== null) {
            return $this->linkModelCache;
        }

        $this->linkModelCache = LinkModel::orderByDesc('created_at')
            ->limit(8)
            ->get()
            ->all();

        return $this->linkModelCache;
    }

    public function getLatestAgreement(): ?array
    {
        if ($this->agreementCache !== null) {
            return $this->agreementCache;
        }

        $agreement = AgreementModel::orderByDesc('created_at')->first();
        if (!$agreement) {
            return null;
        }

        $this->agreementCache = [
            'id' => (string) $agreement->id,
            'title' => trim((string) ($agreement->title ?: '用户协议')),
            'content' => (string) ($agreement->content ?? ''),
            'url' => '/agreement/' . $agreement->id,
        ];

        return $this->agreementCache;
    }

    public function getSiteStats(): array
    {
        if ($this->siteStatsCache !== null) {
            return $this->siteStatsCache;
        }

        $this->siteStatsCache = [
            'post_count' => PostModel::where('moderation_status', 1)->where('status', PostModel::STATUS_ON_SHELF)->count(),
            'user_count' => UsersModel::count(),
            'comment_count' => Db::table('comments')
                ->where('moderation_status', 1)
                ->where('status', CommentsModel::STATUS_ON_SHELF)
                ->where(function ($query) {
                    $query->where('root_id', '0')->orWhereExists(function ($root) {
                        $root->select(Db::raw(1))->from('comments as root')
                            ->whereColumn('root.id', 'comments.root_id')
                            ->where('root.moderation_status', 1)
                            ->where('root.status', CommentsModel::STATUS_ON_SHELF);
                    });
                })
                ->whereExists(function ($query) {
                    $query->select(Db::raw(1))
                        ->from('post')
                        ->whereColumn('post.id', 'comments.post_id')
                        ->where('post.moderation_status', 1)
                        ->where('post.status', PostModel::STATUS_ON_SHELF);
                })
                ->count(),
            'category_count' => CategoryModel::count(),
        ];

        return $this->siteStatsCache;
    }

    public function getSiteConfig(): array
    {
        if ($this->siteConfigCache !== null) {
            return $this->siteConfigCache;
        }

        $this->siteConfigCache = $this->platformConfigService->getSiteSettings();

        return $this->siteConfigCache;
    }

    public function getWebTopNavItems(): array
    {
        if ($this->webTopNavCache !== null) {
            return $this->webTopNavCache;
        }

        $this->webTopNavCache = $this->webTopNavService->getVisibleItems();

        return $this->webTopNavCache;
    }

    public function getUnreadMessageCount(?UsersModel $user = null): int
    {
        if (!$user) {
            return 0;
        }

        return MessageModel::where('to_user_id', (string) $user->id)
            ->where('is_read', 0)
            ->count();
    }
}
