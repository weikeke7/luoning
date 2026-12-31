<?php

namespace app\service;

use RuntimeException;

/**
 * 图片标签归一化：只保留与当前图片 object key 对应的标签，限制每张图最多 3 个、单个标签最多 8 个字。
 * 标签支持图片内坐标（0~1 归一化），用于在图片对应位置绘制标签标记；老数据中的纯文本标签仍兼容。
 */
class ImageTagService
{
    public const MAX_TAGS_PER_IMAGE = 3;
    public const MAX_TAG_LENGTH = 8;

    /**
     * 归一化 key => 标签数组 的映射。非图片 key 的标签会被丢弃，不报错，避免前端脏数据阻塞发布。
     */
    public function normalizeMap(mixed $raw, array $imageKeys): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }
        if (!is_array($raw)) {
            throw new RuntimeException('图片标签格式不正确');
        }

        $validKeys = array_fill_keys($imageKeys, true);
        $result = [];
        foreach ($raw as $key => $tags) {
            $key = trim((string) $key);
            if ($key === '' || !isset($validKeys[$key])) {
                continue;
            }
            $normalizedTags = $this->normalizeList($tags);
            if ($normalizedTags !== []) {
                $result[$key] = $normalizedTags;
            }
        }

        return $result;
    }

    /**
     * 归一化单张图片的标签数组（用于投票选项图片）。
     */
    public function normalizeList(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [$raw];
        }
        if (!is_array($raw)) {
            throw new RuntimeException('图片标签格式不正确');
        }

        // 保留送审原文，避免人工复核只能看到替换后的星号。
        $tags = [];
        $seen = [];
        foreach ($raw as $tag) {
            if (is_object($tag)) {
                $tag = (array) $tag;
            }

            $text = self::textOf($tag);
            $x = null;
            $y = null;
            $aspect = null;

            if (is_array($tag)) {
                if ($text === '') {
                    continue;
                }
                $hasX = array_key_exists('x', $tag) && $tag['x'] !== null && $tag['x'] !== '';
                $hasY = array_key_exists('y', $tag) && $tag['y'] !== null && $tag['y'] !== '';
                if ($hasX !== $hasY) {
                    throw new RuntimeException('图片标签位置不正确');
                }
                if ($hasX) {
                    if (!is_numeric($tag['x']) || !is_numeric($tag['y'])) {
                        throw new RuntimeException('图片标签位置不正确');
                    }
                    $x = (float) $tag['x'];
                    $y = (float) $tag['y'];
                    if ($x < 0 || $x > 1 || $y < 0 || $y > 1) {
                        throw new RuntimeException('图片标签位置不正确');
                    }
                    $aspectValue = $tag['aspect'] ?? null;
                    if (!is_numeric($aspectValue) || (float) $aspectValue <= 0) {
                        throw new RuntimeException('图片标签位置不正确');
                    }
                    $aspect = round((float) $aspectValue, 4);
                }
            } elseif (!is_string($tag) && !is_int($tag) && !is_float($tag)) {
                continue;
            }

            if ($text === '') {
                continue;
            }
            if (mb_strlen($text) > self::MAX_TAG_LENGTH) {
                throw new RuntimeException('单个图片标签不能超过' . self::MAX_TAG_LENGTH . '个字');
            }
            $text = trim($text);
            if ($text === '') {
                continue;
            }

            // 同一文字允许出现在不同位置；同一文字、同一位置视为重复标签。
            $dedupeKey = $text . '|' . ($x === null ? '' : round($x, 4)) . '|' . ($y === null ? '' : round($y, 4));
            if (isset($seen[$dedupeKey])) {
                continue;
            }
            if (count($tags) >= self::MAX_TAGS_PER_IMAGE) {
                throw new RuntimeException('每张图片最多添加' . self::MAX_TAGS_PER_IMAGE . '个标签');
            }
            $seen[$dedupeKey] = true;
            $tags[] = $x === null
                ? ['text' => $text, 'x' => null, 'y' => null, 'aspect' => null]
                : ['text' => $text, 'x' => round($x, 4), 'y' => round($y, 4), 'aspect' => $aspect];
        }

        return $tags;
    }

    /**
     * 将所有标签拼成文本，供内容安全检测使用。
     */
    public function securityText(array $map): string
    {
        $lines = [];
        foreach ($map as $tags) {
            foreach ((array) $tags as $tag) {
                $text = self::textOf($tag);
                if ($text !== '') {
                    $lines[] = $text;
                }
            }
        }

        return trim(implode("\n", array_unique($lines)));
    }

    /**
     * 从纯文本标签或带坐标的标签对象中读取标签文字。
     */
    public static function textOf(mixed $tag): string
    {
        if (is_array($tag) || is_object($tag)) {
            $tag = (array) $tag;
            return trim((string) ($tag['text'] ?? $tag['tag'] ?? $tag['label'] ?? ''));
        }
        if (is_bool($tag) || $tag === null) {
            return '';
        }

        return trim((string) $tag);
    }
}
