<template>
	<view v-if="poll" class="poll-card" :class="{ compact }">
		<view class="poll-head">
			<text class="poll-badge">投票</text>
			<text class="poll-status">{{ poll.status_text }}</text>
		</view>
		<view class="poll-question">{{ poll.question }}</view>

		<view class="poll-options">
			<view
				v-for="option in visibleOptions"
				:key="option.id"
				class="poll-option"
				:class="{ selected: isSelected(option.id), disabled: compact || !poll.can_vote }"
				@click="toggleOption(option.id)"
			>
				<view v-if="option.image" class="option-image-wrap">
					<image
						class="option-image"
						:src="utils.imgPath(option.image)"
						mode="aspectFill"
					/>
					<QImageTags :tags="option.image_tags || []" :limit="1" small />
				</view>
				<view class="option-main">
					<view class="option-row">
						<text class="choice-mark">{{ isSelected(option.id) ? '✓' : '' }}</text>
						<text class="option-text">{{ option.content }}</text>
						<text v-if="poll.show_results && option.percentage !== null" class="option-percent">
							{{ option.percentage }}%
						</text>
					</view>
					<view v-if="poll.show_results && option.percentage !== null" class="progress-track">
						<view class="progress-value" :style="{ width: option.percentage + '%' }"></view>
					</view>
				</view>
			</view>
		</view>

		<view class="poll-footer">
			<text>{{ poll.participant_count || 0 }} 人参与</text>
			<text v-if="compact && poll.option_count > visibleOptions.length">共 {{ poll.option_count }} 个选项</text>
			<text v-else-if="!compact">{{ poll.selection_hint }}</text>
		</view>

		<t-button
			v-if="!compact && poll.can_vote"
			theme="primary"
			block
			:loading="loading"
			:disabled="loading || !canSubmit"
			@click.stop="submitVote"
		>
			提交投票
		</t-button>
	</view>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import utils from '@/utils/utils.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';

const props = defineProps({
	poll: {
		type: Object,
		default: null
	},
	compact: {
		type: Boolean,
		default: false
	},
	loading: {
		type: Boolean,
		default: false
	}
});

const emit = defineEmits(['submit']);
const selectedIds = ref([]);

watch(
	() => props.poll?.selected_option_ids,
	(value) => {
		selectedIds.value = Array.isArray(value) ? [...value] : [];
	},
	{ immediate: true }
);

const visibleOptions = computed(() => {
	const options = Array.isArray(props.poll?.options) ? props.poll.options : [];
	return props.compact ? options.slice(0, 2) : options;
});

const canSubmit = computed(() => {
	const count = selectedIds.value.length;
	return count >= Number(props.poll?.min_choices || 1) && count <= Number(props.poll?.max_choices || 1);
});

function isSelected(optionId) {
	return selectedIds.value.includes(optionId);
}

function toggleOption(optionId) {
	if (props.compact || !props.poll?.can_vote || props.loading) {
		return;
	}

	if (Number(props.poll.max_choices || 1) === 1) {
		selectedIds.value = [optionId];
		return;
	}

	if (isSelected(optionId)) {
		selectedIds.value = selectedIds.value.filter((id) => id !== optionId);
		return;
	}

	if (selectedIds.value.length >= Number(props.poll.max_choices || 1)) {
		uni.showToast({
			title: `最多选择${props.poll.max_choices}项`,
			icon: 'none'
		});
		return;
	}

	selectedIds.value = [...selectedIds.value, optionId];
}

function submitVote() {
	if (!canSubmit.value) {
		uni.showToast({
			title: props.poll?.selection_hint || '请选择投票选项',
			icon: 'none'
		});
		return;
	}

	emit('submit', [...selectedIds.value]);
}
</script>

<style lang="scss" scoped>
.poll-card {
	margin: 24rpx 0;
	padding: 24rpx;
	border: 1rpx solid #e7eeee;
	border-radius: 20rpx;
	background: #f8fbfb;
}

.poll-head,
.poll-footer,
.option-row {
	display: flex;
	align-items: center;
}

.poll-head,
.poll-footer {
	justify-content: space-between;
}

.poll-badge {
	padding: 4rpx 14rpx;
	border-radius: 999rpx;
	background: rgba(58, 194, 184, 0.14);
	color: $-color-theme;
	font-size: 22rpx;
}

.poll-status,
.poll-footer {
	color: #7b8585;
	font-size: 24rpx;
}

.poll-question {
	margin: 18rpx 0;
	color: #1f2929;
	font-size: 30rpx;
	font-weight: 600;
	line-height: 1.5;
}

.poll-option {
	display: flex;
	min-height: 88rpx;
	margin-bottom: 16rpx;
	overflow: hidden;
	border: 2rpx solid #dfe7e7;
	border-radius: 16rpx;
	background: #fff;
}

.poll-option.selected {
	border-color: $-color-theme;
	background: #f0fffd;
}

.poll-option.disabled {
	opacity: 0.96;
}

.option-image {
	width: 112rpx;
	height: 112rpx;
	flex-shrink: 0;
}

.option-image-wrap {
	position: relative;
	width: 112rpx;
	height: 112rpx;
	flex-shrink: 0;
	border-radius: 12rpx;
	overflow: hidden;
}

.option-image-wrap .option-image {
	display: block;
	width: 100%;
	height: 100%;
}

.option-main {
	flex: 1;
	min-width: 0;
	padding: 20rpx;
}

.choice-mark {
	width: 38rpx;
	height: 38rpx;
	margin-right: 14rpx;
	border: 2rpx solid #bdcaca;
	border-radius: 50%;
	color: #fff;
	background: #fff;
	text-align: center;
	font-size: 24rpx;
	line-height: 34rpx;
}

.selected .choice-mark {
	border-color: $-color-theme;
	background: $-color-theme;
}

.option-text {
	flex: 1;
	color: #263333;
	font-size: 27rpx;
	line-height: 1.45;
}

.option-percent {
	margin-left: 12rpx;
	color: $-color-theme;
	font-size: 24rpx;
}

.progress-track {
	height: 8rpx;
	margin-top: 14rpx;
	overflow: hidden;
	border-radius: 999rpx;
	background: #e8eeee;
}

.progress-value {
	height: 100%;
	border-radius: inherit;
	background: $-color-theme;
}

.poll-footer {
	margin: 8rpx 0 20rpx;
}

.compact {
	margin: 18rpx 0 0;
	padding: 20rpx;
}

.compact .poll-question {
	margin: 14rpx 0;
	font-size: 28rpx;
}

.compact .poll-option {
	min-height: 72rpx;
	margin-bottom: 10rpx;
}

.compact .option-image {
	width: 84rpx;
	height: 84rpx;
}

.compact .option-image-wrap {
	width: 84rpx;
	height: 84rpx;
}

.compact .option-main {
	padding: 14rpx;
}

.compact .poll-footer {
	margin-bottom: 0;
}
</style>
