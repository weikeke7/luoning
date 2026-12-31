<?php

namespace app\service;

class PostContentService
{
    public function render(?string $content): string
    {
        $content = (string) ($content ?? '');

        if ($this->looksLikeMarkdown($content)) {
            return $this->renderMarkdown($content);
        }

        return nl2br(htmlspecialchars($content, ENT_QUOTES, 'UTF-8'));
    }

    public function buildSummary(?string $content, int $limit = 120): string
    {
        $content = (string) ($content ?? '');
        if ($content === '') {
            return '暂无内容摘要。';
        }

        if ($this->looksLikeMarkdown($content)) {
            $content = $this->stripMarkdown($content);
        }

        $content = trim(preg_replace('/\s+/u', ' ', strip_tags($content)) ?? '');

        return $content === ''
            ? '暂无内容摘要。'
            : mb_strimwidth($content, 0, $limit, '...');
    }

    private function looksLikeMarkdown(string $content): bool
    {
        $content = str_replace(["\r\n", "\r"], "\n", trim($content));
        if ($content === '') {
            return false;
        }

        return preg_match('/```[\s\S]*?```/u', $content) === 1
            || preg_match('/^#{1,6}\s+/mu', $content) === 1
            || preg_match('/^>\s?/mu', $content) === 1
            || preg_match('/^([-*+]|\d+\.)\s+/mu', $content) === 1
            || preg_match('/!\[[^\]]*\]\(([^)]+)\)/u', $content) === 1
            || preg_match('/\[[^\]]+\]\(([^)]+)\)/u', $content) === 1
            || preg_match('/`[^`\n]+`/u', $content) === 1
            || preg_match('/(\*\*|__)\S[\s\S]*?\1/u', $content) === 1;
    }

    private function renderMarkdown(string $content): string
    {
        $content = str_replace(["\r\n", "\r"], "\n", trim($content));
        if ($content === '') {
            return '';
        }

        $blocks = preg_split("/\n{2,}/", $content) ?: [];
        $html = [];

        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }

            $html[] = $this->renderBlock($block);
        }

        return implode("\n", $html);
    }

    private function renderBlock(string $block): string
    {
        if (preg_match('/^```([^\n]*)\n([\s\S]*?)\n```$/u', $block, $matches)) {
            $language = trim((string) ($matches[1] ?? ''));
            $code = htmlspecialchars((string) ($matches[2] ?? ''), ENT_QUOTES, 'UTF-8');
            $className = $language !== '' ? ' class="language-' . htmlspecialchars($language, ENT_QUOTES, 'UTF-8') . '"' : '';

            return '<pre><code' . $className . '>' . $code . '</code></pre>';
        }

        if (preg_match('/^(#{1,6})\s+(.*)$/u', $block, $matches)) {
            $level = strlen($matches[1]);
            $text = $this->renderInline(trim($matches[2]));

            return sprintf('<h%d>%s</h%d>', $level, $text, $level);
        }

        $lines = preg_split("/\n/u", $block) ?: [];
        if ($this->isListBlock($lines)) {
            return $this->renderList($lines);
        }

        if ($this->isQuoteBlock($lines)) {
            $quoted = array_map(static fn (string $line) => preg_replace('/^>\s?/u', '', $line) ?? '', $lines);

            return '<blockquote>' . implode('<br>', array_map([$this, 'renderInline'], $quoted)) . '</blockquote>';
        }

        return '<p>' . implode('<br>', array_map([$this, 'renderInline'], $lines)) . '</p>';
    }

    private function renderList(array $lines): string
    {
        $ordered = preg_match('/^\d+\.\s+/u', trim($lines[0] ?? '')) === 1;
        $items = [];

        foreach ($lines as $line) {
            $line = trim($line);
            $line = preg_replace($ordered ? '/^\d+\.\s+/u' : '/^[-*+]\s+/u', '', $line) ?? $line;
            $items[] = '<li>' . $this->renderInline($line) . '</li>';
        }

        return $ordered
            ? '<ol>' . implode('', $items) . '</ol>'
            : '<ul>' . implode('', $items) . '</ul>';
    }

    private function isListBlock(array $lines): bool
    {
        if (empty($lines)) {
            return false;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                return false;
            }

            if (preg_match('/^([-*+]|\d+\.)\s+/u', $line) !== 1) {
                return false;
            }
        }

        return true;
    }

    private function isQuoteBlock(array $lines): bool
    {
        if (empty($lines)) {
            return false;
        }

        foreach ($lines as $line) {
            if (preg_match('/^>\s?/u', trim($line)) !== 1) {
                return false;
            }
        }

        return true;
    }

    private function renderInline(string $text): string
    {
        $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        $replacements = [];
        $index = 0;
        $placeholder = static function (string $type, int $index): string {
            return "@@{$type}_{$index}@@";
        };

        $storeReplacement = static function (string $type, string $value) use (&$replacements, &$index, $placeholder): string {
            $key = $placeholder($type, $index);
            $replacements[$key] = $value;
            $index++;

            return $key;
        };

        $text = preg_replace_callback('/`([^`]+)`/u', function (array $matches) use ($storeReplacement) {
            return $storeReplacement('CODE', '<code>' . $matches[1] . '</code>');
        }, $text) ?? $text;

        $text = preg_replace_callback('/\[(.*?)\]\((.*?)\)/u', function (array $matches) use ($storeReplacement) {
            $label = $matches[1] ?? '';
            $url = $this->sanitizeUrl($matches[2] ?? '');

            if ($url === '') {
                return $label;
            }

            return $storeReplacement('LINK', '<a href="' . $url . '" target="_blank" rel="noreferrer">' . $label . '</a>');
        }, $text) ?? $text;

        $text = preg_replace_callback('/\*{3,}|_{3,}/u', function (array $matches) use ($storeReplacement) {
            return $storeReplacement('MASK', $matches[0] ?? '');
        }, $text) ?? $text;

        $text = preg_replace('/\*\*(?=\S)([^*\n]*?\S)\*\*/u', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/__(?=\S)([^_\n]*?\S)__/u', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/(?<!\*)\*(?=\S)([^*\n]*?\S)\*(?!\*)/u', '<em>$1</em>', $text) ?? $text;
        $text = preg_replace('/(?<!_)_(?=\S)([^_\n]*?\S)_(?!_)/u', '<em>$1</em>', $text) ?? $text;

        foreach ($replacements as $key => $value) {
            $text = str_replace($key, $value, $text);
        }

        return $text;
    }

    private function sanitizeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        if (str_starts_with($url, '/')) {
            return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        }

        if (preg_match('/^https?:\/\//i', $url) === 1) {
            return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        }

        return '';
    }

    private function stripMarkdown(string $content): string
    {
        $content = preg_replace('/```[\s\S]*?```/u', ' ', $content) ?? $content;
        $content = preg_replace('/^#{1,6}\s+/mu', '', $content) ?? $content;
        $content = preg_replace('/^>\s?/mu', '', $content) ?? $content;
        $content = preg_replace('/^([-*+]|\d+\.)\s+/mu', '', $content) ?? $content;
        $content = preg_replace('/!\[(.*?)\]\((.*?)\)/u', '$1', $content) ?? $content;
        $content = preg_replace('/\[(.*?)\]\((.*?)\)/u', '$1', $content) ?? $content;
        $content = str_replace(['**', '__', '`', '*', '_'], '', $content);

        return $content;
    }
}
