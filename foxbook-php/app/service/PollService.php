<?php

namespace app\service;

use app\model\MediaCheckTaskModel;
use app\model\PostPollBallotItemModel;
use app\model\PostPollBallotModel;
use app\model\PostPollModel;
use app\model\PostPollOptionModel;
use app\model\PostModel;
use RuntimeException;
use support\Db;

class PollService
{
    private const MIN_OPTION_COUNT = 2;
    private const MAX_OPTION_COUNT = 10;

    public function normalizePayload(?array $payload, string $imagePrefix = ''): ?array
    {
        if ($payload === null || $payload === []) {
            return null;
        }

        $question = trim((string) ($payload['question'] ?? ''));
        if ($question === '' || mb_strlen($question) > 120) {
            throw new RuntimeException('投票问题不能为空且不能超过120个字');
        }

        $rawOptions = $payload['options'] ?? [];
        if (!is_array($rawOptions) || count($rawOptions) < self::MIN_OPTION_COUNT || count($rawOptions) > self::MAX_OPTION_COUNT) {
            throw new RuntimeException('投票选项数量必须在2到10个之间');
        }

        $options = [];
        $contentMap = [];

        foreach ($rawOptions as $index => $rawOption) {
            if (!is_array($rawOption)) {
                throw new RuntimeException('投票选项格式不正确');
            }

            $content = trim((string) ($rawOption['content'] ?? ''));
            if ($content === '' || mb_strlen($content) > 80) {
                throw new RuntimeException('每个投票选项都必须填写文字，且不能超过80个字');
            }

            $contentKey = mb_strtolower($content);
            if (isset($contentMap[$contentKey])) {
                throw new RuntimeException('投票选项不能重复');
            }
            $contentMap[$contentKey] = true;

            $imageKey = trim((string) ($rawOption['image_key'] ?? $rawOption['image'] ?? ''));
            if ($imageKey !== '') {
                if (mb_strlen($imageKey) > 512 || preg_match('#^https?://#i', $imageKey) || str_contains($imageKey, '..')) {
                    throw new RuntimeException('投票选项图片地址不合法');
                }
                if ($imagePrefix !== '' && !str_starts_with($imageKey, $imagePrefix)) {
                    throw new RuntimeException('投票选项图片不属于当前用户');
                }
            }

            $imageTags = $imageKey !== ''
                ? (new ImageTagService())->normalizeList($rawOption['image_tags'] ?? [])
                : [];

            $options[] = [
                'content' => $content,
                'image_key' => $imageKey !== '' ? $imageKey : null,
                'image_tags' => $imageTags,
                'sort' => $index + 1,
            ];
        }

        $optionCount = count($options);
        $minChoices = max(1, (int) ($payload['min_choices'] ?? 1));
        $maxChoices = max(1, (int) ($payload['max_choices'] ?? 1));
        if ($minChoices > $maxChoices || $maxChoices > $optionCount) {
            throw new RuntimeException('投票选择数量设置不正确');
        }

        $resultVisibility = (int) ($payload['result_visibility'] ?? PostPollModel::RESULT_AFTER_VOTE);
        if (!in_array($resultVisibility, [
            PostPollModel::RESULT_ALWAYS,
            PostPollModel::RESULT_AFTER_VOTE,
            PostPollModel::RESULT_AFTER_END,
        ], true)) {
            throw new RuntimeException('投票结果展示方式不正确');
        }

        return [
            'question' => $question,
            'min_choices' => $minChoices,
            'max_choices' => $maxChoices,
            'result_visibility' => $resultVisibility,
            'end_at' => $this->normalizeEndAt($payload['end_at'] ?? null),
            'options' => $options,
        ];
    }

    public function createForPost(string $postId, array $payload): PostPollModel
    {
        $poll = PostPollModel::create([
            'post_id' => $postId,
            'question' => $payload['question'],
            'min_choices' => $payload['min_choices'],
            'max_choices' => $payload['max_choices'],
            'result_visibility' => $payload['result_visibility'],
            'status' => PostPollModel::STATUS_ACTIVE,
            'end_at' => $payload['end_at'],
            'closed_at' => null,
            'participant_count' => 0,
        ]);

        foreach ($payload['options'] as $option) {
            PostPollOptionModel::create([
                'poll_id' => (string) $poll->id,
                'content' => $option['content'],
                'image_key' => $option['image_key'],
                'image_tags' => $option['image_tags'],
                'sort' => $option['sort'],
                'vote_count' => 0,
            ]);
        }

        return $poll->load('options');
    }

    public function submitVote(string $pollId, string $userId, array $optionIds): array
    {
        $optionIds = array_values(array_unique(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            $optionIds
        ))));

        Db::transaction(function () use ($pollId, $userId, $optionIds) {
            $poll = PostPollModel::where('id', $pollId)->lockForUpdate()->first();
            if (!$poll) {
                throw new RuntimeException('投票不存在');
            }
            $post = PostModel::where('id', $poll->post_id)->lockForUpdate()->first();
            if (!$post || (int) $post->moderation_status !== 1
                || (int) $post->status !== PostModel::STATUS_ON_SHELF) {
                throw new RuntimeException('帖子尚未通过审核');
            }
            if (!$this->isActive($poll)) {
                throw new RuntimeException('投票已结束');
            }

            $selectionCount = count($optionIds);
            if ($selectionCount < (int) $poll->min_choices || $selectionCount > (int) $poll->max_choices) {
                throw new RuntimeException($this->selectionHint($poll));
            }

            $options = PostPollOptionModel::where('poll_id', $pollId)
                ->whereIn('id', $optionIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($options->count() !== $selectionCount) {
                throw new RuntimeException('包含不属于当前投票的选项');
            }

            $ballot = PostPollBallotModel::where('poll_id', $pollId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if ($ballot) {
                $currentIds = PostPollBallotItemModel::where('ballot_id', $ballot->id)
                    ->pluck('option_id')
                    ->map(static fn ($id) => (string) $id)
                    ->all();
                sort($currentIds);
                $requestedIds = $optionIds;
                sort($requestedIds);

                if ($currentIds === $requestedIds) {
                    return;
                }
                throw new RuntimeException('你已经参与过该投票');
            } else {
                $ballot = PostPollBallotModel::create([
                    'poll_id' => $pollId,
                    'user_id' => $userId,
                ]);
                $poll->increment('participant_count');
            }

            foreach ($optionIds as $optionId) {
                PostPollBallotItemModel::create([
                    'ballot_id' => (string) $ballot->id,
                    'option_id' => $optionId,
                ]);
                $options[$optionId]->increment('vote_count');
            }
        });

        return $this->format(PostPollModel::with('options')->find($pollId), $userId);
    }

    public function close(string $pollId): array
    {
        Db::transaction(function () use ($pollId) {
            $poll = PostPollModel::where('id', $pollId)->lockForUpdate()->first();
            if (!$poll) {
                throw new RuntimeException('投票不存在');
            }

            if ((int) $poll->status !== PostPollModel::STATUS_CLOSED) {
                $poll->update([
                    'status' => PostPollModel::STATUS_CLOSED,
                    'closed_at' => date('Y-m-d H:i:s'),
                ]);
            }
        });

        return $this->format(PostPollModel::with('options')->find($pollId), null, true);
    }

    public function format(?PostPollModel $poll, ?string $viewerUserId = null, bool $forceResults = false): ?array
    {
        if (!$poll) {
            return null;
        }
        if (!$poll->relationLoaded('options')) {
            $poll->load('options');
        }

        $ballot = null;
        $selectedIds = [];
        if ($viewerUserId) {
            $ballot = PostPollBallotModel::with('items')
                ->where('poll_id', $poll->id)
                ->where('user_id', $viewerUserId)
                ->first();
            if ($ballot) {
                $selectedIds = $ballot->items->pluck('option_id')
                    ->map(static fn ($id) => (string) $id)
                    ->all();
            }
        }

        $selectedMap = array_fill_keys($selectedIds, true);
        $isEnded = !$this->isActive($poll);
        $hasVoted = $ballot !== null;
        $showResults = $forceResults
            || (int) $poll->result_visibility === PostPollModel::RESULT_ALWAYS
            || $isEnded
            || ((int) $poll->result_visibility === PostPollModel::RESULT_AFTER_VOTE && $hasVoted);
        $participantCount = max((int) $poll->participant_count, 0);

        $options = [];
        foreach ($poll->options as $option) {
            $voteCount = max((int) $option->vote_count, 0);
            $options[] = [
                'id' => (string) $option->id,
                'content' => (string) $option->content,
                'image' => (string) ($option->image_key ?? ''),
                'image_tags' => is_array($option->image_tags) ? array_values($option->image_tags) : [],
                'sort' => (int) $option->sort,
                'is_selected' => isset($selectedMap[(string) $option->id]),
                'vote_count' => $showResults ? $voteCount : null,
                'percentage' => $showResults
                    ? ($participantCount > 0 ? round($voteCount * 100 / $participantCount, 1) : 0)
                    : null,
            ];
        }

        return [
            'id' => (string) $poll->id,
            'question' => (string) $poll->question,
            'min_choices' => (int) $poll->min_choices,
            'max_choices' => (int) $poll->max_choices,
            'result_visibility' => (int) $poll->result_visibility,
            'status' => $isEnded ? 'closed' : 'active',
            'status_text' => $isEnded ? '投票已结束' : '投票进行中',
            'end_at' => $poll->end_at ? (int) $poll->end_at : null,
            'participant_count' => $participantCount,
            'has_voted' => $hasVoted,
            'selected_option_ids' => $selectedIds,
            'can_vote' => !$isEnded && !$hasVoted,
            'show_results' => $showResults,
            'selection_hint' => $this->selectionHint($poll),
            'options' => $options,
        ];
    }

    public function preview(?PostPollModel $poll): ?array
    {
        if (!$poll) {
            return null;
        }
        if (!$poll->relationLoaded('options')) {
            $poll->load('options');
        }

        $isActive = $this->isActive($poll);

        return [
            'id' => (string) $poll->id,
            'question' => (string) $poll->question,
            'status' => $isActive ? 'active' : 'closed',
            'status_text' => $isActive ? '投票进行中' : '投票已结束',
            'end_at' => $poll->end_at ? (int) $poll->end_at : null,
            'participant_count' => max((int) $poll->participant_count, 0),
            'option_count' => $poll->options->count(),
            'options' => $poll->options->take(2)->map(static fn ($option) => [
                'id' => (string) $option->id,
                'content' => (string) $option->content,
                'image' => (string) ($option->image_key ?? ''),
                'image_tags' => is_array($option->image_tags) ? array_values($option->image_tags) : [],
            ])->values()->all(),
        ];
    }

    public function deleteByPostId(string $postId): void
    {
        $poll = PostPollModel::where('post_id', $postId)->first();
        if (!$poll) {
            MediaCheckTaskModel::where('post_id', $postId)->delete();
            return;
        }

        $ballotIds = PostPollBallotModel::where('poll_id', $poll->id)->pluck('id')->all();
        if (!empty($ballotIds)) {
            PostPollBallotItemModel::whereIn('ballot_id', $ballotIds)->delete();
        }
        PostPollBallotModel::where('poll_id', $poll->id)->delete();
        PostPollOptionModel::where('poll_id', $poll->id)->delete();
        MediaCheckTaskModel::where('post_id', $postId)->delete();
        $poll->delete();
    }

    public function isActive(PostPollModel $poll): bool
    {
        if ((int) $poll->status !== PostPollModel::STATUS_ACTIVE) {
            return false;
        }

        return !$poll->end_at || (int) $poll->end_at > time();
    }

    public function securityText(?array $pollPayload): string
    {
        if (!$pollPayload) {
            return '';
        }

        $lines = [(string) $pollPayload['question']];
        foreach ($pollPayload['options'] as $option) {
            $lines[] = (string) $option['content'];
            foreach (($option['image_tags'] ?? []) as $tag) {
                $text = ImageTagService::textOf($tag);
                if ($text !== '') {
                    $lines[] = $text;
                }
            }
        }

        return trim(implode("\n", $lines));
    }

    private function normalizeEndAt(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $timestamp = is_numeric($value) ? (int) $value : strtotime((string) $value);
        if (!$timestamp || $timestamp <= time()) {
            throw new RuntimeException('投票截止时间必须晚于当前时间');
        }

        return date('Y-m-d H:i:s', $timestamp);
    }

    private function selectionHint(PostPollModel $poll): string
    {
        $min = (int) $poll->min_choices;
        $max = (int) $poll->max_choices;

        if ($min === 1 && $max === 1) {
            return '请选择1项';
        }
        if ($min === $max) {
            return "请选择{$min}项";
        }

        return "请选择{$min}至{$max}项";
    }
}
