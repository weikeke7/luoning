<template>
	<view class="poll-page">
		<view class="intro-card">
			<view class="intro-title">设置投票</view>
			<view class="intro-tip">每个帖子最多添加一个投票，选项可搭配图片并设置标签。</view>
		</view>

		<view class="form-section">
			<view class="field-label">投票问题</view>
			<input v-model="question" class="question-input" maxlength="120" placeholder="请输入投票问题" />
			<view class="word-count">{{ question.length }}/120</view>
		</view>

		<view class="form-section">
			<view class="section-header">
				<view class="field-label">投票选项</view>
				<text class="option-count">{{ options.length }}/10</text>
			</view>

			<view v-for="(option, index) in options" :key="option.localId" class="option-card">
				<view class="option-header">
					<view class="option-number">{{ index + 1 }}</view>
					<text class="option-title">选项 {{ index + 1 }}</text>
					<text v-if="options.length > 2" class="remove-option" @click="removeOption(index)">删除</text>
				</view>
				<input v-model="option.content" class="option-input" maxlength="80" :placeholder="`请输入选项 ${index + 1}`" />
				<view class="image-label">选项图片（选填）</view>
				<QImageUpload v-model="option.files" :max="1" :presets="imageTagPresets" />
			</view>

			<view v-if="options.length < 10" class="add-option" @click="addOption">+ 添加选项</view>
		</view>

		<view class="form-section settings-section">
			<view class="setting-row">
				<view>
					<view class="setting-title">允许多选</view>
					<view class="setting-tip">开启后，参与者可选择多个选项</view>
				</view>
				<switch color="#3ac2b8" :checked="multiple" @change="onMultipleChange" />
			</view>

			<view v-if="multiple" class="setting-row">
				<view>
					<view class="setting-title">最多选择</view>
					<view class="setting-tip">不能超过当前选项数量</view>
				</view>
				<input v-model.number="maxChoices" class="number-input" type="number" />
			</view>

			<picker :range="durationOptions" range-key="label" :value="durationIndex" @change="onDurationChange">
				<view class="setting-row">
					<view class="setting-title">投票时长</view>
					<text class="setting-value">{{ durationOptions[durationIndex].label }} ›</text>
				</view>
			</picker>

			<picker :range="visibilityOptions" range-key="label" :value="visibilityIndex" @change="onVisibilityChange">
				<view class="setting-row setting-row-last">
					<view class="setting-title">结果可见</view>
					<text class="setting-value">{{ visibilityOptions[visibilityIndex].label }} ›</text>
				</view>
			</picker>
		</view>

		<view class="action-area">
			<t-button theme="primary" block :disabled="saving" @click="savePoll">完成</t-button>
		</view>
	</view>
</template>

<script setup>
import { getCurrentInstance, ref } from 'vue';
import { onLoad } from '@dcloudio/uni-app';
import { IMAGE_TAG_PRESETS } from '@/utils/imageTags.js';
import QImageUpload from '@/components/q-image-upload/q-image-upload.vue';

const instance = getCurrentInstance();
let openerEventChannel = null;
let optionSeed = 0;

const question = ref('');
const multiple = ref(false);
const maxChoices = ref(2);
const durationIndex = ref(0);
const visibilityIndex = ref(1);
const saving = ref(false);
const imageTagPresets = IMAGE_TAG_PRESETS.poll;

const durationOptions = [
	{ label: '永久', seconds: 0 },
	{ label: '1天', seconds: 86400 },
	{ label: '3天', seconds: 259200 },
	{ label: '7天', seconds: 604800 }
];
const visibilityOptions = [
	{ label: '始终可见', value: 1 },
	{ label: '投票后可见', value: 2 },
	{ label: '结束后可见', value: 3 }
];

const createOption = (option = {}) => ({
	// localId 只用于当前页面渲染，每次进入编辑页重新生成可避免草稿回填后出现重复 key。
	localId: ++optionSeed,
	content: option.content || '',
	files: (option.files || []).map((file) => ({
		...file,
		tags: Array.isArray(file.tags) ? [...file.tags] : []
	}))
});
const options = ref([createOption(), createOption()]);

onLoad(() => {
	openerEventChannel = instance?.proxy?.getOpenerEventChannel?.() || null;
	openerEventChannel?.on('initPollDraft', hydrateDraft);
});

function hydrateDraft(draft) {
	if (!draft) {
		return;
	}

	question.value = draft.question || '';
	options.value = (draft.options || []).slice(0, 10).map((option) => createOption(option));
	while (options.value.length < 2) {
		options.value.push(createOption());
	}

	maxChoices.value = Math.max(1, Math.min(Number(draft.max_choices || 1), options.value.length));
	multiple.value = maxChoices.value > 1;
	durationIndex.value = Math.max(0, durationOptions.findIndex((item) => item.seconds === Number(draft.duration_seconds || 0)));
	visibilityIndex.value = Math.max(0, visibilityOptions.findIndex((item) => item.value === Number(draft.result_visibility || 2)));
}

function addOption() {
	if (options.value.length < 10) {
		options.value.push(createOption());
	}
}

function removeOption(index) {
	if (options.value.length <= 2) {
		return;
	}
	options.value.splice(index, 1);
	maxChoices.value = Math.min(Number(maxChoices.value || 1), options.value.length);
}

function onMultipleChange(event) {
	multiple.value = Boolean(event.detail.value);
	maxChoices.value = multiple.value ? Math.max(2, Number(maxChoices.value || 2)) : 1;
}

function onDurationChange(event) {
	durationIndex.value = Number(event.detail.value);
}

function onVisibilityChange(event) {
	visibilityIndex.value = Number(event.detail.value);
}

function savePoll() {
	if (saving.value) {
		return;
	}

	const normalizedQuestion = question.value.trim();
	const normalizedOptions = options.value.map((option) => ({
		...option,
		content: option.content.trim(),
		files: (option.files || []).map((file) => ({
			...file,
			tags: Array.isArray(file.tags) ? [...file.tags] : []
		}))
	}));

	if (!normalizedQuestion) {
		uni.showToast({ title: '请输入投票问题', icon: 'none' });
		return;
	}
	const emptyOptionIndex = normalizedOptions.findIndex((option) => !option.content);
	if (emptyOptionIndex !== -1) {
		uni.showToast({ title: `请填写选项 ${emptyOptionIndex + 1}`, icon: 'none' });
		return;
	}
	if (new Set(normalizedOptions.map((option) => option.content.toLowerCase())).size !== normalizedOptions.length) {
		uni.showToast({ title: '投票选项不能重复', icon: 'none' });
		return;
	}

	const requestedMaxChoices = Number(maxChoices.value);
	if (
		multiple.value
		&& (!Number.isInteger(requestedMaxChoices) || requestedMaxChoices < 2 || requestedMaxChoices > normalizedOptions.length)
	) {
		uni.showToast({ title: `最多选择请填写 2-${normalizedOptions.length}`, icon: 'none' });
		return;
	}
	const normalizedMaxChoices = multiple.value ? requestedMaxChoices : 1;
	if (!openerEventChannel) {
		uni.showToast({ title: '请从帖子发布页添加投票', icon: 'none' });
		return;
	}

	saving.value = true;
	openerEventChannel.emit('savePollDraft', {
		question: normalizedQuestion,
		options: normalizedOptions,
		max_choices: normalizedMaxChoices,
		duration_seconds: durationOptions[durationIndex.value].seconds,
		result_visibility: visibilityOptions[visibilityIndex.value].value
	});
	uni.navigateBack({
		fail() {
			saving.value = false;
			uni.showToast({ title: '返回发布页失败，请重试', icon: 'none' });
		}
	});
}
</script>

<style lang="scss" scoped>
.poll-page {
	min-height: 100vh;
	box-sizing: border-box;
	padding: 24rpx 24rpx 32rpx;
	background: #f5f7f7;
}

.intro-card,
.form-section {
	margin-bottom: 24rpx;
	padding: 28rpx;
	border-radius: 20rpx;
	background: #fff;
}

.intro-card {
	background: linear-gradient(135deg, #eafaf8 0%, #f7fffe 100%);
}

.intro-title {
	color: #1f2929;
	font-size: 34rpx;
	font-weight: 600;
}

.intro-tip,
.setting-tip,
.image-label,
.word-count,
.option-count {
	color: #8a9594;
	font-size: 23rpx;
}

.intro-tip {
	margin-top: 10rpx;
	line-height: 1.5;
}

.field-label,
.setting-title {
	color: #263130;
	font-size: 29rpx;
	font-weight: 600;
}

.question-input,
.option-input,
.number-input {
	box-sizing: border-box;
	height: 88rpx;
	padding: 0 24rpx;
	border: 1rpx solid #dfe7e7;
	border-radius: 14rpx;
	background: #fafcfc;
	font-size: 28rpx;
}

.question-input {
	width: 100%;
	margin-top: 20rpx;
}

.word-count {
	margin-top: 10rpx;
	text-align: right;
}

.section-header,
.option-header,
.setting-row {
	display: flex;
	align-items: center;
	justify-content: space-between;
}

.option-card {
	margin-top: 22rpx;
	padding: 22rpx;
	border: 1rpx solid #e5eceb;
	border-radius: 16rpx;
	background: #fbfdfd;
}

.option-header {
	justify-content: flex-start;
	margin-bottom: 16rpx;
}

.option-number {
	width: 42rpx;
	height: 42rpx;
	margin-right: 12rpx;
	border-radius: 50%;
	background: $-color-theme;
	color: #fff;
	font-size: 23rpx;
	text-align: center;
	line-height: 42rpx;
}

.option-title {
	flex: 1;
	color: #4b5857;
	font-size: 26rpx;
}

.remove-option {
	min-width: 88rpx;
	min-height: 88rpx;
	color: #d95151;
	font-size: 25rpx;
	text-align: right;
	line-height: 88rpx;
}

.option-input {
	width: 100%;
}

.image-label {
	margin: 20rpx 0 12rpx;
}

.add-option {
	height: 88rpx;
	margin-top: 22rpx;
	border: 1rpx dashed $-color-theme;
	border-radius: 14rpx;
	color: $-color-theme;
	font-size: 28rpx;
	text-align: center;
	line-height: 88rpx;
}

.settings-section {
	padding-top: 4rpx;
	padding-bottom: 4rpx;
}

.setting-row {
	min-height: 112rpx;
	border-bottom: 1rpx solid #edf1f1;
}

.setting-row-last {
	border-bottom: 0;
}

.setting-tip {
	margin-top: 6rpx;
}

.setting-value {
	color: #758180;
	font-size: 27rpx;
}

.number-input {
	width: 140rpx;
	height: 72rpx;
	text-align: center;
}

.action-area {
	padding-top: 4rpx;
}
</style>
