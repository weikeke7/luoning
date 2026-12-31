<?php

namespace app\service;

use app\model\WebTopNavModel;

class WebTopNavService
{
    public function getVisibleItems(): array
    {
        $items = WebTopNavModel::query()
            ->where('status', 1)
            ->orderBy('sort', 'asc')
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function (WebTopNavModel $item) {
                return $this->formatItem($item);
            })
            ->filter()
            ->values()
            ->all();

        return !empty($items) ? $items : $this->getDefaultItems();
    }

    private function formatItem(WebTopNavModel $item): ?array
    {
        $title = trim((string) ($item->title ?? ''));
        $url = trim((string) ($item->url ?? ''));

        if ($title === '' || $url === '') {
            return null;
        }

        return [
            'id' => (string) $item->id,
            'title' => $title,
            'url' => $url,
            'nav_key' => trim((string) ($item->nav_key ?? '')),
            'target' => (int) ($item->target ?? 1) === 2 ? '_blank' : '_self',
            'target_blank' => (int) ($item->target ?? 1) === 2,
            'sort' => (int) ($item->sort ?? 0),
        ];
    }

    private function getDefaultItems(): array
    {
        return [
            [
                'id' => 'default-home',
                'title' => '首页',
                'url' => '/',
                'nav_key' => 'home',
                'target' => '_self',
                'target_blank' => false,
                'sort' => 0,
            ],
            [
                'id' => 'default-discuss',
                'title' => '话题',
                'url' => '/discuss',
                'nav_key' => 'discuss',
                'target' => '_self',
                'target_blank' => false,
                'sort' => 10,
            ],
        ];
    }
}
