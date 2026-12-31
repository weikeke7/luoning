<?php

namespace app\service;

use app\model\SensitiveWordModel;

class SensitiveWordService
{
    private ?array $words = null;

    /** 本地词库是硬拦截，不修改原文，也不允许人工放行。 */
    public function assertAllowed(string $content): void
    {
        foreach ($this->getWords() as $word) {
            if (mb_stripos($content, $word, 0, 'UTF-8') !== false) {
                throw new \RuntimeException('内容包含平台禁止的敏感词，请修改后重新提交');
            }
        }
    }

    public function replaceText(?string $content): string
    {
        $content = (string) ($content ?? '');
        $words = $this->getWords();
        if ($content === '' || empty($words)) {
            return $content;
        }

        $escapedWords = array_map(static fn (string $word) => preg_quote($word, '/'), $words);
        $pattern = '/(' . implode('|', $escapedWords) . ')/iu';

        return (string) preg_replace_callback($pattern, static function (array $matches) {
            $match = $matches[0] ?? '';
            $length = mb_strlen($match, 'UTF-8');

            return str_repeat('*', max($length, 1));
        }, $content);
    }

    public function replaceFields(array $payload, array $fields): array
    {
        foreach ($fields as $field) {
            if (array_key_exists($field, $payload)) {
                $payload[$field] = $this->replaceText((string) $payload[$field]);
            }
        }

        return $payload;
    }

    private function getWords(): array
    {
        if ($this->words !== null) {
            return $this->words;
        }

        $words = SensitiveWordModel::where('status', 1)
            ->orderByDesc('updated_at')
            ->pluck('word')
            ->toArray();

        $words = array_values(array_filter(array_unique(array_map(static fn ($word) => trim((string) $word), $words))));
        usort($words, static fn (string $left, string $right) => mb_strlen($right, 'UTF-8') <=> mb_strlen($left, 'UTF-8'));

        $this->words = $words;

        return $this->words;
    }
}
