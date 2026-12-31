<template>
	<view class="container">
		<!-- 选择类目 -->
		<view v-if="categoryList.length > 0" class="class-wrap">
			<view class="title">选择类目</view>
			<scroll-view scroll-x style="width: calc(100vw - 180rpx)">
				<view class="class-list">
					<view
						v-for="(item, index) in categoryList"
						:key="item.id"
						class="class-item"
						:class="index == classIndex ? 'class-active' : ''"
						@click="chooseCategory(item, index)"
					>
						{{ item.name }}
					</view>
				</view>
			</scroll-view>
		</view>

		<!-- 普通发帖入口没有预设话题，允许在已公开的话题中选择或取消关联 -->
		<view class="topic-entry" @click="openTopicPicker">
			<view class="topic-entry-label">关联话题</view>
			<view class="topic-entry-value">
				<template v-if="selectedTopic">
					<text class="topic-entry-title">#{{ selectedTopic.title || '已选话题' }}</text>
					<view class="topic-entry-remove" @click.stop="clearTopic">
						<t-icon name="close-circle-filled" size="36rpx" color="#a8b0b0" />
					</view>
				</template>
				<template v-else>
					<text class="topic-entry-placeholder">选择话题（选填）</text>
					<text class="entry-arrow">›</text>
				</template>
			</view>
		</view>

		<t-input v-model:value="formData.title" :maxlength="20" placeholder="请输入标题(选填)" clearable />
		<textarea v-model="formData.content" class="textarea" placeholder="说点什么" maxlength="-1" />
		<view class="media-upload">
			<QImageUpload v-model="imageList" :max="9" :presets="imageTagPresets" />
		</view>

		<view v-if="!pollDraft" class="poll-entry" @click="openPollEditor">
			<view class="poll-entry-icon">+</view>
			<view class="poll-entry-content">
				<view class="section-title">添加投票</view>
				<view class="section-tip">支持文字和图片选项</view>
			</view>
			<text class="entry-arrow">›</text>
		</view>

		<view v-else class="poll-preview">
			<view class="poll-preview-header">
				<view class="poll-badge">投票</view>
				<view class="poll-actions">
					<text class="poll-action" @click.stop="openPollEditor">编辑</text>
					<text class="poll-action poll-action-danger" @click.stop="removePollDraft">移除</text>
				</view>
			</view>
			<view class="poll-question">{{ pollDraft.question }}</view>
			<view class="poll-option-list">
				<view v-for="(option, index) in pollPreviewOptions" :key="option.localId || index" class="poll-option-preview">
					<view v-if="option.files?.[0]?.url" class="poll-option-image-wrap">
						<image class="poll-option-image" :src="option.files[0].url" mode="aspectFill" />
						<QImageTags :tags="option.files[0].tags || []" :limit="1" small />
					</view>
					<view v-else class="poll-option-index">{{ index + 1 }}</view>
					<text class="poll-option-text">{{ option.content }}</text>
				</view>
				<view v-if="pollDraft.options.length > pollPreviewOptions.length" class="poll-more-options">
					还有 {{ pollDraft.options.length - pollPreviewOptions.length }} 个选项
				</view>
			</view>
			<view class="poll-meta">
				{{ pollModeLabel }} · {{ durationLabel }} · {{ visibilityLabel }}
			</view>
		</view>

		<t-button theme="primary" block :loading="publishing" :disabled="publishing" @click="onPublish">发布</t-button>

		<t-popup v-model:visible="topicPopupVisible" placement="bottom" custom-style="height: 78vh; border-radius: 28rpx 28rpx 0 0; overflow: hidden;">
			<view class="topic-picker">
				<view class="topic-picker-header">
					<text class="topic-picker-title">选择话题</text>
					<text v-if="formData.discuss_id" class="topic-picker-clear" @click="clearTopicFromPicker">不关联话题</text>
				</view>
				<view class="topic-picker-search">
					<t-search
						v-model:value="topicKeyword"
						placeholder="搜索话题标题"
						clearable
						@change="handleTopicKeywordChange"
						@submit="handleTopicSearch"
						@clear="handleTopicKeywordClear"
					/>
				</view>
				<scroll-view scroll-y class="topic-picker-list" @scrolltolower="loadMoreTopics">
					<view v-if="topicLoading && !topicList.length" class="topic-picker-state">正在加载...</view>
					<view v-else-if="!topicList.length" class="topic-picker-state">暂无话题</view>
					<view
						v-for="topic in topicList"
						:key="topic.id"
						class="topic-option"
						:class="{ 'topic-option-active': topic.id === formData.discuss_id }"
						@click="selectTopic(topic)"
					>
						<view class="topic-option-main">
							<view class="topic-option-title">#{{ topic.title }}</view>
							<view class="topic-option-meta">{{ topic.user?.nickname || '未知用户' }} · {{ topic.posts_count || 0 }} 篇帖子</view>
						</view>
						<t-icon v-if="topic.id === formData.discuss_id" name="check-circle-filled" size="40rpx" color="#23a195" />
					</view>
					<view v-if="topicList.length" class="topic-picker-footer" @click="loadMoreTopics">
						<text v-if="topicLoading">正在加载...</text>
						<text v-else-if="topicHasMore">加载更多</text>
						<text v-else>没有更多了</text>
					</view>
				</scroll-view>
			</view>
		</t-popup>
	</view>
</template>

<script setup>
import { onLoad, onUnload } from '@dcloudio/uni-app';
import { computed, reactive, ref } from 'vue';
import { abortUploads, uploadImage } from '@/utils/upload.js';
import { baseAPI } from '@/api/index.js';
import { IMAGE_TAG_PRESETS, normalizeImageTags } from '@/utils/imageTags.js';
import QImageUpload from '@/components/q-image-upload/q-image-upload.vue';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';

const categoryList = ref([]);
const imageList = ref([]);
const classIndex = ref(null);
const publishing = ref(false);
const pollDraft = ref(null);
const imageTagPresets = IMAGE_TAG_PRESETS.post;
const selectedTopic = ref(null);
const topicPopupVisible = ref(false);
const topicKeyword = ref('');
const topicList = ref([]);
const topicLoading = ref(false);
const topicHasMore = ref(false);
const topicPage = ref(1);
let topicSearchTimer = null;
let topicRequestSeq = 0;

const durationLabels = {
	0: '永久',
	86400: '1天',
	259200: '3天',
	604800: '7天'
};
const visibilityLabels = {
	1: '结果始终可见',
	2: '投票后可见',
	3: '结束后可见'
};

const pollPreviewOptions = computed(() => pollDraft.value?.options?.slice(0, 3) || []);
const pollModeLabel = computed(() => {
	const maxChoices = Number(pollDraft.value?.max_choices || 1);
	return maxChoices > 1 ? `最多选${maxChoices}项` : '单选';
});
const durationLabel = computed(() => durationLabels[pollDraft.value?.duration_seconds] || '永久');
const visibilityLabel = computed(() => visibilityLabels[pollDraft.value?.result_visibility] || '投票后可见');

const formData = reactive({
	title: '',
	content: '',
	media: [],
	category_id: '',
	discuss_id: ''
});

onLoad((option) => {
	if (option.discuss_id) {
		const discussId = String(option.discuss_id);
		formData.discuss_id = discussId;
		selectedTopic.value = { id: discussId, title: '' };
		loadSelectedTopic(discussId);
	}
	getCategory();
});

onUnload(() => {
	clearTopicSearchTimer();
	// 页面离开后让尚未返回的话题请求失效，避免继续写页面状态
	topicRequestSeq++;
	abortUploads();
});

function chooseCategory(item, index) {
	classIndex.value = index;
	formData.category_id = item.id;
}

function openTopicPicker() {
	topicPopupVisible.value = true;
	if (!topicList.value.length && !topicLoading.value) {
		searchTopics(1);
	}
}

function selectTopic(topic) {
	if (!topic?.id) {
		return;
	}
	clearTopicSearchTimer();
	formData.discuss_id = topic.id;
	selectedTopic.value = { id: topic.id, title: topic.title || '' };
	topicPopupVisible.value = false;
}

function clearTopic() {
	formData.discuss_id = '';
	selectedTopic.value = null;
}

function clearTopicFromPicker() {
	clearTopic();
	topicPopupVisible.value = false;
}

async function loadSelectedTopic(discussId) {
	try {
		const res = await baseAPI.get('discuss/getInfo', { id: discussId });
		// 用户可能在请求返回前已清除或改选话题，不能覆盖最新选择
		if (res.code === 200 && formData.discuss_id === discussId) {
			selectedTopic.value = { id: discussId, title: res.result?.title || '' };
		}
	} catch (error) {
		console.error('获取已选话题失败', error);
	}
}

function handleTopicKeywordChange({ value }) {
	topicKeyword.value = value;
	clearTopicSearchTimer();
	topicSearchTimer = setTimeout(() => {
		searchTopics(1);
	}, 300);
}

function handleTopicSearch() {
	clearTopicSearchTimer();
	searchTopics(1);
}

function handleTopicKeywordClear() {
	clearTopicSearchTimer();
	topicKeyword.value = '';
	searchTopics(1);
}

function loadMoreTopics() {
	if (topicLoading.value || !topicHasMore.value) {
		return;
	}
	searchTopics(topicPage.value + 1);
}

function clearTopicSearchTimer() {
	if (topicSearchTimer) {
		clearTimeout(topicSearchTimer);
		topicSearchTimer = null;
	}
}

async function searchTopics(page) {
	const isFirstPage = page === 1;
	if (!isFirstPage && topicLoading.value) {
		return;
	}
	const requestSeq = ++topicRequestSeq;
	const keyword = topicKeyword.value.trim();
	topicLoading.value = true;
	if (isFirstPage) {
		topicList.value = [];
		topicHasMore.value = false;
	}
	try {
		const res = await baseAPI.post('discuss/getListByPage', {
			page,
			pageSize: 15,
			queryForm: keyword ? { title: keyword } : {}
		});
		if (requestSeq !== topicRequestSeq) {
			return;
		}
		if (res.code !== 200) {
			if (isFirstPage) {
				topicList.value = [];
			}
			return;
		}
		const rows = Array.isArray(res.result?.list) ? res.result.list : [];
		const list = isFirstPage ? rows : [...topicList.value, ...rows];
		const seen = new Set();
		topicList.value = list.filter((topic) => {
			if (!topic?.id || seen.has(topic.id)) {
				return false;
			}
			seen.add(topic.id);
			return true;
		});
		topicPage.value = page;
		topicHasMore.value = Boolean(res.result?.hasMore);
	} catch (error) {
		console.error('加载话题失败', error);
	} finally {
		if (requestSeq === topicRequestSeq) {
			topicLoading.value = false;
		}
	}
}

function clonePollDraft(draft) {
	if (!draft) {
		return null;
	}

	return {
		...draft,
		options: (draft.options || []).map((option) => ({
			...option,
			files: (option.files || []).map((file) => ({
				...file,
				tags: Array.isArray(file.tags) ? [...file.tags] : []
			}))
		}))
	};
}

function openPollEditor() {
	uni.navigateTo({
		url: '/pages/post/poll-editor',
		events: {
			savePollDraft(draft) {
				pollDraft.value = clonePollDraft(draft);
			}
		},
		success(res) {
			res.eventChannel.emit('initPollDraft', clonePollDraft(pollDraft.value));
		}
	});
}

function removePollDraft() {
	uni.showModal({
		title: '移除投票',
		content: '确定从帖子中移除这个投票吗？',
		confirmColor: '#d95151',
		success(res) {
			if (res.confirm) {
				pollDraft.value = null;
			}
		}
	});
}

function buildPollPayload() {
	if (!pollDraft.value) {
		return null;
	}

	const question = String(pollDraft.value.question || '').trim();
	const options = (pollDraft.value.options || []).map((option) => ({
		content: String(option.content || '').trim(),
		files: option.files || []
	}));
	if (!question || options.length < 2 || options.some((option) => !option.content)) {
		uni.showToast({ title: '投票内容不完整，请重新编辑', icon: 'none' });
		return false;
	}

	const draftMaxChoices = Number(pollDraft.value.max_choices || 1);
	const maxChoices = Number.isInteger(draftMaxChoices)
		? Math.max(1, Math.min(draftMaxChoices, options.length))
		: 1;
	const durationSeconds = Number(pollDraft.value.duration_seconds || 0);

	return {
		question,
		options,
		min_choices: 1,
		max_choices: maxChoices,
		result_visibility: Number(pollDraft.value.result_visibility || 2),
		end_at: durationSeconds > 0 ? Math.floor(Date.now() / 1000) + durationSeconds : null
	};
}

async function onPublish() {
	if (publishing.value) {
		return;
	}
	if (!formData.content.trim()) {
		uni.showToast({ title: '帖子正文不能为空', icon: 'none' });
		return;
	}

	const pollPayload = buildPollPayload();
	if (pollPayload === false) {
		return;
	}

	publishing.value = true;
	uni.showLoading({ title: '发布中' });

	try {
		const media = [];
		const mediaTags = {};
		for (const file of imageList.value) {
			const key = file.uploadedKey || await uploadImage(file);
			file.uploadedKey = key;
			media.push(key);
			const tags = normalizeImageTags(file.tags);
			if (tags.length) {
				mediaTags[key] = tags;
			}
		}
		const poll = pollPayload ? await uploadPollImages(pollPayload) : null;
		const payload = {
			...formData,
			media,
			media_tags: mediaTags,
			poll
		};
		const res = await baseAPI.post('post/publish', payload);
		if (res.code === 200) {
			const item = res.result?.item || res.result || {};
			const status = Number(item.moderation_status);
			const messages = { 1: '发布成功', 0: '已提交，微信审核中', 2: '已提交，待人工复核', 3: '未通过审核', 4: '检测异常，未公开' };
			uni.showToast({ title: messages[status] || '已提交审核', icon: status === 1 ? 'success' : 'none' });
			setTimeout(() => {
				if (status === 1) uni.switchTab({ url: '/pages/index/index' });
				else uni.redirectTo({ url: '/pages/my/index' });
			}, 1500);
		}
	} catch (error) {
		console.error('发布失败', error);
		uni.showToast({
			title: error?.message || '发布失败，请稍后重试',
			icon: 'none'
		});
	} finally {
		uni.hideLoading();
		publishing.value = false;
	}
}

async function uploadPollImages(poll) {
	const options = await Promise.all(poll.options.map(async (option) => {
		const file = option.files?.[0];
		const tags = normalizeImageTags(file?.tags);
		let imageKey = '';
		if (file) {
			imageKey = file.uploadedKey || await uploadImage(file);
			file.uploadedKey = imageKey;
		}
		return {
			content: option.content,
			image_key: imageKey,
			image_tags: tags
		};
	}));

	return {
		...poll,
		options
	};
}

function getCategory() {
	baseAPI.get('category/getList').then((res) => {
		if (res.code === 200) {
			categoryList.value = res.result;
		}
	});
}
</script>

<style lang="scss" scoped>
.textarea {
	box-sizing: border-box;
	width: 100%;
	padding: 10rpx;
}

.media-upload {
	margin: 20rpx 0;
}

.poll-entry {
	display: flex;
	align-items: center;
	min-height: 112rpx;
	margin: 24rpx 0;
	padding: 0 24rpx;
	border: 1rpx solid #e4ebeb;
	border-radius: 18rpx;
	background: #fff;
}

.poll-entry-icon {
	width: 56rpx;
	height: 56rpx;
	margin-right: 20rpx;
	border-radius: 50%;
	background: #e9f9f7;
	color: $-color-theme;
	font-size: 38rpx;
	text-align: center;
	line-height: 52rpx;
}

.poll-entry-content {
	flex: 1;
}

.section-title {
	color: #1f2929;
	font-size: 30rpx;
	font-weight: 600;
}

.section-tip {
	margin-top: 6rpx;
	color: #929c9c;
	font-size: 22rpx;
}

.entry-arrow {
	color: #a8b0b0;
	font-size: 44rpx;
}

.topic-entry {
	display: flex;
	align-items: center;
	min-height: 104rpx;
	margin: 0 0 20rpx;
	padding: 0 24rpx;
	border: 1rpx solid #e4ebeb;
	border-radius: 18rpx;
	background: #fff;
}

.topic-entry-label {
	flex-shrink: 0;
	margin-right: 24rpx;
	color: #354140;
	font-size: 28rpx;
	font-weight: 600;
}

.topic-entry-value {
	display: flex;
	align-items: center;
	flex: 1;
	min-width: 0;
}

.topic-entry-title,
.topic-entry-placeholder {
	flex: 1;
	min-width: 0;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	font-size: 28rpx;
}

.topic-entry-title {
	color: #23877f;
	font-weight: 500;
}

.topic-entry-placeholder {
	color: #929c9c;
}

.topic-entry-remove {
	display: flex;
	align-items: center;
	justify-content: center;
	width: 68rpx;
	height: 68rpx;
	margin-right: -16rpx;
	flex-shrink: 0;
}

.topic-picker {
	display: flex;
	flex-direction: column;
	height: 78vh;
	background: #fff;
}

.topic-picker-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	flex-shrink: 0;
	padding: 30rpx 32rpx 12rpx;
}

.topic-picker-title {
	color: #1f2929;
	font-size: 34rpx;
	font-weight: 600;
}

.topic-picker-clear {
	padding: 12rpx 0 12rpx 24rpx;
	color: #23877f;
	font-size: 26rpx;
}

.topic-picker-search {
	flex-shrink: 0;
	padding: 0 20rpx;
}

.topic-picker-list {
	flex: 1;
	min-height: 0;
	padding: 0 28rpx;
	box-sizing: border-box;
}

.topic-picker-state,
.topic-picker-footer {
	padding: 36rpx 0;
	color: #929c9c;
	font-size: 26rpx;
	text-align: center;
}

.topic-option {
	display: flex;
	align-items: center;
	gap: 16rpx;
	padding: 24rpx 4rpx;
	border-bottom: 1rpx solid #eef2f2;
}

.topic-option-active {
	background: #f2faf9;
}

.topic-option-main {
	flex: 1;
	min-width: 0;
}

.topic-option-title {
	overflow: hidden;
	color: #1f2929;
	font-size: 30rpx;
	font-weight: 500;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.topic-option-active .topic-option-title {
	color: #23877f;
}

.topic-option-meta {
	margin-top: 6rpx;
	color: #929c9c;
	font-size: 23rpx;
}

.topic-picker-footer {
	padding-bottom: calc(36rpx + env(safe-area-inset-bottom));
}

.poll-preview {
	margin: 24rpx 0;
	padding: 24rpx;
	border: 1rpx solid #dcebea;
	border-radius: 20rpx;
	background: #f7fbfa;
}

.poll-preview-header,
.poll-actions,
.poll-option-preview {
	display: flex;
	align-items: center;
}

.poll-preview-header {
	justify-content: space-between;
}

.poll-badge {
	padding: 6rpx 16rpx;
	border-radius: 999rpx;
	background: #def5f2;
	color: #23877f;
	font-size: 22rpx;
}

.poll-action {
	min-width: 88rpx;
	min-height: 88rpx;
	color: #23877f;
	font-size: 26rpx;
	text-align: center;
	line-height: 88rpx;
}

.poll-action-danger {
	color: #d95151;
}

.poll-question {
	margin: 16rpx 0 20rpx;
	color: #1f2929;
	font-size: 32rpx;
	font-weight: 600;
	line-height: 1.45;
}

.poll-option-list {
	display: flex;
	flex-direction: column;
	gap: 12rpx;
}

.poll-option-preview {
	min-height: 72rpx;
	padding: 8rpx 16rpx;
	border-radius: 12rpx;
	background: #fff;
}

.poll-option-image-wrap {
	position: relative;
	width: 88rpx;
	height: 88rpx;
	margin-right: 16rpx;
	flex-shrink: 0;
	border-radius: 10rpx;
	overflow: hidden;
}

.poll-option-image-wrap .poll-option-image {
	width: 100%;
	height: 100%;
	margin-right: 0;
	border-radius: 10rpx;
}

.poll-option-image,
.poll-option-index {
	width: 52rpx;
	height: 52rpx;
	margin-right: 16rpx;
	border-radius: 10rpx;
}

.poll-option-index {
	background: #edf5f4;
	color: #617170;
	font-size: 24rpx;
	text-align: center;
	line-height: 52rpx;
}

.poll-option-text {
	overflow: hidden;
	flex: 1;
	color: #354140;
	font-size: 27rpx;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.poll-more-options,
.poll-meta {
	color: #879291;
	font-size: 23rpx;
}

.poll-more-options {
	padding: 6rpx 0 0 16rpx;
}

.poll-meta {
	margin-top: 18rpx;
}

.class-wrap {
	display: flex;
	margin: 30rpx 0;

	.title {
		margin-right: 20rpx;
		color: #999;
		font-size: 28rpx;
		white-space: nowrap;
	}

	.class-list {
		display: flex;
		align-self: center;

		.class-item {
			margin-right: 20rpx;
			padding: 10rpx 20rpx;
			border-radius: 100rpx;
			background-color: #eee;
			font-size: 24rpx;
			line-height: 1;
			white-space: nowrap;
		}

		.class-active {
			background-color: $-color-theme;
			color: $-button-primary-color;
		}
	}
}
</style>
