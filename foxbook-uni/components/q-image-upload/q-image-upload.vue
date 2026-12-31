<template>
	<view class="q-image-upload">
		<view class="q-image-grid">
			<view v-for="(file, index) in files" :key="`${index}-${file.url}`" class="q-image-tile" @click="openEditor(index)">
				<image class="q-image" :src="file.url" mode="aspectFill" />
				<QImageTags v-if="Array.isArray(file.tags) && file.tags.length" :tags="file.tags" :limit="maxTags" small />
				<view class="q-image-edit">标签</view>
				<view class="q-image-remove" @touchstart.stop @click.stop="removeFile(index)">×</view>
			</view>

			<view v-if="files.length < max" class="q-image-tile q-image-add" @click="chooseImages">
				<view class="q-image-add-inner">
					<text class="q-image-add-plus">+</text>
					<text class="q-image-add-text">上传图片</text>
				</view>
			</view>
		</view>
		<view v-if="files.length" class="q-image-tip">点击图片，在图片上点选位置即可添加标签，每张最多 {{ maxTags }} 个</view>

		<view v-if="editingIndex >= 0" class="q-tag-mask" @click="closeEditor" @touchmove.stop.prevent="noop">
			<view class="q-tag-panel" @click.stop @touchmove.stop>
				<scroll-view scroll-y class="q-tag-panel-scroll" :show-scrollbar="false">
				<view class="q-tag-panel-inner">
				<view class="q-tag-panel-header">
					<text class="q-tag-panel-title">给图片加标签</text>
					<text class="q-tag-panel-count">{{ filledCount }}/{{ maxTags }}</text>
				</view>

				<!-- 图片按原比例完整展示，并限制最大高度避免竖图把整个编辑面板撑满；坐标仍以原图宽高为基准归一化保存 -->
				<view class="q-tag-photo-wrap">
					<view class="q-tag-photo" :style="photoFrameStyle" @touchstart="onPhotoTouchStart" @touchend="onPhotoTouchEnd">
						<image class="q-tag-photo-image" :src="editingFile?.url || ''" mode="aspectFit" @load="onPreviewLoad" />
						<view
							v-for="(tag, index) in draftTags"
							:key="index"
							class="q-tag-pin"
							:class="{ 'is-left': tag.x > 0.56, 'is-active': activeIndex === index, 'is-empty': !tag.text }"
							:style="pinStyle(tag)"
							@touchstart.stop="onMarkerTouchStart"
							@touchend.stop
							@click.stop="selectTag(index)"
						>
							<view class="q-tag-pin-dot" />
							<view class="q-tag-pin-stem" />
							<view class="q-tag-pin-label">{{ tag.text || '点击添加标签' }}</view>
						</view>
					</view>
				</view>

				<view class="q-tag-editor-hint">
					{{ activeIndex >= 0 ? '输入标签内容，点“确定”完成当前标记' : `点击照片上的位置添加标签（最多 ${maxTags} 个）` }}
				</view>

				<view v-if="namedTags.length" class="q-tag-manage">
					<view class="q-tag-manage-title">已添加标签（点 × 删除）</view>
					<view class="q-tag-manage-list">
						<view
							v-for="item in namedTags"
							:key="item.index"
							class="q-tag-manage-item"
							:class="{ 'is-active': activeIndex === item.index }"
							@click.stop="selectTag(item.index)"
						>
							<text class="q-tag-manage-text">{{ item.text }}</text>
							<!-- 真机上 text 的可点区域太小且易被父级点击抢走，这里用独立 view 扩大热区并直接停止冒泡 -->
							<view class="q-tag-manage-remove" hover-class="q-tag-manage-remove-hover" @tap.stop="removeTagAt(item.index)">×</view>
						</view>
					</view>
				</view>

				<view class="q-tag-custom-row">
					<input
						v-model="customTag"
						class="q-tag-input"
						:class="{ 'is-disabled': activeIndex < 0 }"
						:disabled="activeIndex < 0"
						:focus="tagInputFocus"
						:maxlength="maxLength"
						cursor-spacing="24"
						placeholder="点击图片位置后输入标签，最多8个字"
						confirm-type="done"
						@blur="onTagInputBlur"
						@confirm="applyCustomTag"
					/>
					<view class="q-tag-add-btn" :class="{ 'is-disabled': !canApplyCustom }" @click="applyCustomTag">确定</view>
				</view>

				<view v-if="activeIndex >= 0" class="q-tag-active-row">
					<text class="q-tag-active-text">当前标记：{{ activeTagText || '未填写标签' }}</text>
					<text class="q-tag-remove-btn" @click.stop="removeActiveTag">移除该标记</text>
				</view>

				<view class="q-tag-section-title">常用标签（先点图片位置，再选标签）</view>
				<view class="q-tag-chip-row">
					<view
						v-for="tag in presetTags"
						:key="tag"
						class="q-tag-chip"
						:class="{ 'q-tag-chip-active': activeTagText === tag }"
						@click="applyPreset(tag)"
					>
						{{ tag }}
					</view>
				</view>

				<view class="q-tag-done-btn" @click="closeEditor">完成</view>
				</view>
				</scroll-view>
			</view>
		</view>
	</view>
</template>

<script setup>
import { computed, getCurrentInstance, nextTick, ref } from 'vue';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';
import { IMAGE_TAG_MAX_LENGTH, IMAGE_TAG_MAX_PER_IMAGE, normalizeImageTags } from '@/utils/imageTags.js';
import { imageUploadSizeLimit } from '@/utils/upload.js';

const props = defineProps({
	modelValue: {
		type: Array,
		default: () => []
	},
	max: {
		type: Number,
		default: 9
	},
	presets: {
		type: Array,
		default: () => []
	}
});
const emit = defineEmits(['update:modelValue']);

const instance = getCurrentInstance();
const maxTags = IMAGE_TAG_MAX_PER_IMAGE;
const maxLength = IMAGE_TAG_MAX_LENGTH;

const files = computed(() => (Array.isArray(props.modelValue) ? props.modelValue : []));
const editingIndex = ref(-1);
const draftTags = ref([]);
const activeIndex = ref(-1);
const customTag = ref('');
const previewAspect = ref(1);
const photoWrapWidth = ref(0);
const tagInputFocus = ref(false);
let touchStart = null;

const editingFile = computed(() => {
	return editingIndex.value >= 0 ? files.value[editingIndex.value] : null;
});
const presetTags = computed(() => {
	const list = Array.isArray(props.presets) ? props.presets : [];
	return [...new Set(list.filter((tag) => typeof tag === 'string' && tag.trim()).map((tag) => tag.trim()))];
});
const filledCount = computed(() => draftTags.value.filter((tag) => String(tag.text || '').trim() !== '').length);
const namedTags = computed(() => draftTags.value
	.map((tag, index) => ({ text: String(tag.text || '').trim(), index }))
	.filter((item) => item.text !== ''));
const activeTagText = computed(() => {
	const tag = activeIndex.value >= 0 ? draftTags.value[activeIndex.value] : null;
	return tag ? String(tag.text || '') : '';
});
const canApplyCustom = computed(() => {
	return activeIndex.value >= 0 && customTag.value.trim() !== '' && customTag.value.trim().length <= maxLength;
});

const photoFrameStyle = computed(() => {
	const systemInfo = uni.getSystemInfoSync();
	const windowWidth = Number(systemInfo?.windowWidth) || 375;
	const windowHeight = Number(systemInfo?.windowHeight) || 667;
	// 面板左右内边距共 56rpx，未测量到容器宽度时先按这个宽度估算，随后用真实测得的宽度修正
	const fallbackWidth = Math.max(160, windowWidth - (56 * windowWidth) / 750);
	const availableWidth = photoWrapWidth.value > 0 ? photoWrapWidth.value : fallbackWidth;
	const aspect = Number(previewAspect.value) > 0 ? Number(previewAspect.value) : 1;
	// 限制竖图高度，让输入框、常用标签和完成按钮在手机上一屏内尽可能可见
	const maxHeight = Math.max(140, Math.round(windowHeight * 0.34));
	let width = availableWidth;
	let height = width / aspect;
	if (height > maxHeight) {
		height = maxHeight;
		width = height * aspect;
	}
	return {
		width: `${Math.max(1, Math.round(width))}px`,
		height: `${Math.max(1, Math.round(height))}px`
	};
});

function noop() {}

function toast(title) {
	uni.showToast({ title, icon: 'none' });
}

function focusTagInput() {
	tagInputFocus.value = false;
	nextTick(() => {
		tagInputFocus.value = true;
	});
}

function onTagInputBlur() {
	tagInputFocus.value = false;
}

function measurePhotoWrap() {
	if (editingIndex.value < 0 || !instance) {
		return;
	}
	const proxy = instance.proxy || instance;
	uni.createSelectorQuery().in(proxy).select('.q-tag-photo-wrap').boundingClientRect((rect) => {
		if (rect && rect.width > 0) {
			photoWrapWidth.value = rect.width;
		}
	}).exec();
}

function pinStyle(tag) {
	return {
		left: `${Number(tag.x) * 100}%`,
		top: `${Number(tag.y) * 100}%`
	};
}

function openEditor(index) {
	const current = files.value[index];
	if (!current) {
		return;
	}
	editingIndex.value = index;
	activeIndex.value = -1;
	customTag.value = '';
	tagInputFocus.value = false;
	touchStart = null;
	previewAspect.value = Number(current.width) > 0 && Number(current.height) > 0
		? Number(current.width) / Number(current.height)
		: 1;
	// 老数据只有文字没有坐标，编辑时给一个初始位置，保存后即成为可定位标签
	draftTags.value = normalizeImageTags(current.tags || []).map((tag, tagIndex) => {
		if (tag.x === null || tag.y === null) {
			return { text: tag.text, x: 0.32, y: Math.min(0.8, 0.26 + tagIndex * 0.18) };
		}
		return { text: tag.text, x: tag.x, y: tag.y };
	});
	nextTick(() => {
		measurePhotoWrap();
	});
}

function onPreviewLoad(event) {
	const width = Number(event?.detail?.width || 0);
	const height = Number(event?.detail?.height || 0);
	if (width > 0 && height > 0) {
		previewAspect.value = width / height;
		nextTick(measurePhotoWrap);
		return;
	}
	// 部分安卓机型图片 load 事件不带尺寸，兜底用 getImageInfo 获取真实宽高，避免标签偏移
	const src = editingFile.value?.url;
	if (!src) {
		return;
	}
	uni.getImageInfo({
		src,
		success(res) {
			const realWidth = Number(res.width) || 0;
			const realHeight = Number(res.height) || 0;
			if (realWidth > 0 && realHeight > 0) {
				previewAspect.value = realWidth / realHeight;
				nextTick(measurePhotoWrap);
			}
		}
	});
}

function getTouchPoint(event) {
	const touch = (event.changedTouches && event.changedTouches[0])
		|| (event.touches && event.touches[0]);
	if (!touch) {
		return null;
	}
	const x = Number(touch.clientX);
	const y = Number(touch.clientY);
	if (!Number.isFinite(x) || !Number.isFinite(y)) {
		return null;
	}
	return { x, y };
}

function onPhotoTouchStart(event) {
	const point = getTouchPoint(event);
	touchStart = point ? { ...point, time: Date.now() } : null;
}

function onMarkerTouchStart() {
	// 点已有标记时清掉父级的轻点记录，避免把选择标记误判为新增位置
	touchStart = null;
}

function onPhotoTouchEnd(event) {
	if (!touchStart) {
		return;
	}
	const start = touchStart;
	touchStart = null;
	const point = getTouchPoint(event);
	if (!point) {
		return;
	}
	const moved = Math.abs(point.x - start.x) + Math.abs(point.y - start.y);
	// 滑动面板滚动时不新增标记，仅轻点图片才添加
	if (moved > 10 || Date.now() - start.time > 800) {
		return;
	}
	const proxy = instance && instance.proxy ? instance.proxy : instance;
	uni.createSelectorQuery().in(proxy).select('.q-tag-photo').boundingClientRect((rect) => {
		if (!rect || !rect.width || !rect.height) {
			return;
		}
		const x = Math.min(0.9, Math.max(0.1, (point.x - rect.left) / rect.width));
		const y = Math.min(0.92, Math.max(0.08, (point.y - rect.top) / rect.height));
		addPin(x, y);
	}).exec();
}

function addPin(x, y) {
	if (draftTags.value.length >= maxTags) {
		toast(`每张图片最多添加${maxTags}个标签`);
		return;
	}
	const next = {
		text: '',
		x: Number(Number(x).toFixed(4)),
		y: Number(Number(y).toFixed(4))
	};
	draftTags.value = [...draftTags.value, next];
	activeIndex.value = draftTags.value.length - 1;
	customTag.value = '';
	focusTagInput();
}

function selectTag(index) {
	const tag = draftTags.value[index];
	if (!tag) {
		return;
	}
	activeIndex.value = index;
	customTag.value = tag.text || '';
	focusTagInput();
}

function setActiveTagText(text) {
	const index = activeIndex.value;
	if (index < 0 || !draftTags.value[index]) {
		return;
	}
	draftTags.value = draftTags.value.map((tag, tagIndex) => {
		return tagIndex === index ? { ...tag, text } : tag;
	});
}

function finishActive() {
	activeIndex.value = -1;
	customTag.value = '';
	tagInputFocus.value = false;
}

function applyCustomTag() {
	if (activeIndex.value < 0) {
		toast('请先点击照片上的位置');
		return;
	}
	const text = customTag.value.trim();
	if (!text) {
		toast('请输入标签内容');
		return;
	}
	if (text.length > maxLength) {
		toast(`单个标签最多${maxLength}个字`);
		return;
	}
	setActiveTagText(text);
	finishActive();
}

function applyPreset(tag) {
	if (activeIndex.value >= 0) {
		setActiveTagText(tag);
		finishActive();
		return;
	}
	if (draftTags.value.length >= maxTags) {
		toast(`每张图片最多添加${maxTags}个标签`);
		return;
	}
	// 未先点位置时，选常用标签自动放到默认位置，之后可点标记再调整或移除
	const offset = draftTags.value.length;
	const spot = { x: 0.32, y: Math.min(0.8, 0.26 + offset * 0.18) };
	draftTags.value = [...draftTags.value, { text: tag, x: spot.x, y: spot.y }];
	finishActive();
}

function removeActiveTag() {
	const index = activeIndex.value;
	if (index < 0) {
		return;
	}
	removeTagAt(index);
}

function removeTagAt(index) {
	if (index < 0 || index >= draftTags.value.length) {
		return;
	}
	draftTags.value = draftTags.value.filter((_, tagIndex) => tagIndex !== index);
	if (activeIndex.value === index) {
		finishActive();
		return;
	}
	if (activeIndex.value > index) {
		activeIndex.value -= 1;
	}
}

function commitEditing() {
	if (editingIndex.value < 0) {
		return;
	}
	const index = editingIndex.value;
	const aspect = Number(previewAspect.value) > 0 ? Number(Number(previewAspect.value).toFixed(4)) : 1;
	const tags = draftTags.value
		.map((tag) => ({
			text: String(tag.text || '').trim(),
			x: Number(tag.x),
			y: Number(tag.y)
		}))
		.filter((tag) => tag.text !== '' && Number.isFinite(tag.x) && Number.isFinite(tag.y))
		.slice(0, maxTags)
		.map((tag) => ({
			text: tag.text,
			x: Number(tag.x.toFixed(4)),
			y: Number(tag.y.toFixed(4)),
			aspect
		}));
	if (files.value[index]) {
		const next = files.value.map((file, fileIndex) => {
			if (fileIndex !== index) {
				return file;
			}
			return { ...file, tags };
		});
		emit('update:modelValue', next);
	}
	editingIndex.value = -1;
	draftTags.value = [];
	finishActive();
}

function closeEditor() {
	commitEditing();
}

function removeFile(index) {
	const next = files.value.filter((_, fileIndex) => fileIndex !== index);
	emit('update:modelValue', next);
}

function getFileSize(filePath) {
	return new Promise((resolve) => {
		uni.getFileInfo({
			filePath,
			success(res) {
				resolve(Number(res.size) || 0);
			},
			fail() {
				resolve(0);
			}
		});
	});
}

function getImageSize(filePath) {
	return new Promise((resolve) => {
		uni.getImageInfo({
			src: filePath,
			success(res) {
				resolve({ width: Number(res.width) || 0, height: Number(res.height) || 0 });
			},
			fail() {
				resolve({ width: 0, height: 0 });
			}
		});
	});
}

function chooseImages() {
	const remaining = Number(props.max) - files.value.length;
	if (remaining <= 0) {
		return;
	}
	uni.chooseImage({
		count: remaining,
		sizeType: ['compressed'],
		sourceType: ['album', 'camera'],
		success: async (res) => {
			const paths = Array.isArray(res.tempFilePaths) ? res.tempFilePaths : [];
			if (!paths.length) {
				return;
			}
			const maxBytes = Number(imageUploadSizeLimit?.size || 10) * 1024 * 1024;
			const selected = [];
			let hasOversized = false;
			for (const filePath of paths) {
				const size = await getFileSize(filePath);
				if (size > maxBytes) {
					hasOversized = true;
					continue;
				}
				const info = await getImageSize(filePath);
				selected.push({ url: filePath, tags: [], width: info.width, height: info.height });
			}
			if (hasOversized) {
				const message = String(imageUploadSizeLimit?.message || '图片大小不能超过 {sizeLimit}MB')
					.replace('{sizeLimit}', String(imageUploadSizeLimit?.size || 10));
				toast(message);
			}
			if (!selected.length) {
				return;
			}
			const next = [...files.value, ...selected].slice(0, Number(props.max));
			emit('update:modelValue', next);
		}
	});
}
</script>

<style lang="scss" scoped>
.q-image-upload {
	width: 100%;
}

.q-image-grid {
	display: flex;
	flex-wrap: wrap;
	gap: 16rpx;
}

.q-image-tile {
	position: relative;
	width: calc((100% - 32rpx) / 3);
	height: 0;
	padding-bottom: calc((100% - 32rpx) / 3);
	overflow: hidden;
	border-radius: 16rpx;
	background: #f2f4f4;
	box-sizing: border-box;
}

.q-image {
	position: absolute;
	left: 0;
	top: 0;
	width: 100%;
	height: 100%;
	background: #f2f4f4;
}

.q-image-edit {
	position: absolute;
	left: 8rpx;
	top: 8rpx;
	z-index: 3;
	padding: 2rpx 10rpx;
	border-radius: 999rpx;
	background: rgba(0, 0, 0, 0.55);
	color: #fff;
	font-size: 18rpx;
	line-height: 1.5;
	pointer-events: none;
}

.q-image-remove {
	position: absolute;
	right: 0;
	top: 0;
	z-index: 4;
	width: 46rpx;
	height: 46rpx;
	border-bottom-left-radius: 14rpx;
	background: rgba(0, 0, 0, 0.55);
	color: #fff;
	font-size: 30rpx;
	line-height: 42rpx;
	text-align: center;
}

.q-image-add {
	border: 1rpx dashed #cfd9d8;
	background: #fafcfc;
}

.q-image-add-inner {
	position: absolute;
	left: 0;
	top: 0;
	width: 100%;
	height: 100%;
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 8rpx;
	color: #7d8b8a;
}

.q-image-add-plus {
	font-size: 56rpx;
	font-weight: 300;
	line-height: 1;
	color: #7d8b8a;
}

.q-image-add-text {
	font-size: 22rpx;
}

.q-image-tip {
	margin-top: 12rpx;
	color: #8a9594;
	font-size: 22rpx;
	line-height: 1.4;
}

.q-tag-mask {
	position: fixed;
	left: 0;
	top: 0;
	right: 0;
	bottom: 0;
	z-index: 999;
	display: flex;
	align-items: flex-end;
	background: rgba(0, 0, 0, 0.5);
}

.q-tag-panel {
	width: 100%;
	height: 86vh;
	display: flex;
	flex-direction: column;
	overflow: hidden;
	border-radius: 28rpx 28rpx 0 0;
	background: #fff;
	box-sizing: border-box;
}

.q-tag-panel-scroll {
	flex: 1;
	width: 100%;
	height: 0;
}

.q-tag-panel-inner {
	padding: 28rpx 28rpx calc(28rpx + env(safe-area-inset-bottom));
	box-sizing: border-box;
}

.q-tag-panel-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 20rpx;
}

.q-tag-panel-title {
	color: #1f2929;
	font-size: 32rpx;
	font-weight: 600;
}

.q-tag-panel-count {
	color: #8a9594;
	font-size: 24rpx;
}

.q-tag-photo-wrap {
	display: flex;
	justify-content: center;
	width: 100%;
}

.q-tag-photo {
	position: relative;
	overflow: hidden;
	border-radius: 20rpx;
	background: #111;
}

.q-tag-photo-image {
	display: block;
	width: 100%;
	height: 100%;
}

.q-tag-pin {
	position: absolute;
	width: 0;
	height: 0;
	z-index: 2;
}

.q-tag-pin-dot {
	position: absolute;
	left: 0;
	top: 0;
	width: 20rpx;
	height: 20rpx;
	margin: -10rpx 0 0 -10rpx;
	border-radius: 50%;
	background: #ffd400;
	box-shadow: 0 0 0 8rpx rgba(255, 255, 255, 0.35);
}

.q-tag-pin-stem {
	position: absolute;
	left: 12rpx;
	top: -2rpx;
	width: 18rpx;
	height: 4rpx;
	background: rgba(255, 255, 255, 0.9);
}

.q-tag-pin-label {
	position: absolute;
	left: 32rpx;
	top: 0;
	transform: translateY(-50%);
	max-width: 240rpx;
	padding: 8rpx 20rpx;
	overflow: hidden;
	border-radius: 999rpx;
	background: rgba(54, 64, 76, 0.9);
	color: #fff;
	font-size: 24rpx;
	line-height: 1.35;
	text-overflow: ellipsis;
	white-space: nowrap;
	box-shadow: 0 2rpx 10rpx rgba(0, 0, 0, 0.18);
	box-sizing: border-box;
}

.q-tag-pin.is-left .q-tag-pin-stem {
	left: auto;
	right: 12rpx;
}

.q-tag-pin.is-left .q-tag-pin-label {
	left: auto;
	right: 32rpx;
}

.q-tag-pin.is-active .q-tag-pin-dot {
	background: #ffbf00;
	box-shadow: 0 0 0 8rpx rgba(255, 255, 255, 0.5), 0 0 0 16rpx rgba(58, 194, 184, 0.28);
}

.q-tag-pin.is-active .q-tag-pin-label {
	border: 2rpx solid #ffd400;
	background: rgba(38, 48, 58, 0.95);
}

.q-tag-pin.is-empty .q-tag-pin-label {
	color: rgba(255, 255, 255, 0.92);
}

.q-tag-editor-hint {
	margin: 16rpx 0 14rpx;
	color: #7d8b8a;
	font-size: 23rpx;
	line-height: 1.5;
}

.q-tag-manage {
	margin-bottom: 16rpx;
	padding: 14rpx 16rpx 4rpx;
	border-radius: 14rpx;
	background: #f7f8fa;
}

.q-tag-manage-title {
	margin-bottom: 10rpx;
	color: #4b5857;
	font-size: 23rpx;
	line-height: 1.4;
}

.q-tag-manage-list {
	display: flex;
	flex-wrap: wrap;
	gap: 12rpx;
}

.q-tag-manage-item {
	display: inline-flex;
	align-items: center;
	margin-bottom: 10rpx;
	padding: 6rpx 8rpx 6rpx 20rpx;
	border: 1rpx solid transparent;
	border-radius: 999rpx;
	background: #fff;
	color: #4b5857;
	font-size: 24rpx;
	line-height: 1.4;
	box-shadow: 0 2rpx 8rpx rgba(0, 0, 0, 0.04);
}

.q-tag-manage-item.is-active {
	border-color: #8de0cd;
	background: #e8f8f4;
	color: #0f9b85;
}

.q-tag-manage-text {
	max-width: 280rpx;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.q-tag-manage-remove {
	display: flex;
	align-items: center;
	justify-content: center;
	min-width: 56rpx;
	height: 56rpx;
	margin-left: 6rpx;
	padding: 0;
	color: #e05a4f;
	font-size: 32rpx;
	font-weight: 600;
	line-height: 1;
	border-radius: 50%;
	box-sizing: border-box;
}

.q-tag-manage-remove-hover {
	background: #fde8e6;
}

.q-tag-section-title {
	margin-bottom: 12rpx;
	color: #263130;
	font-size: 26rpx;
	font-weight: 600;
}

.q-tag-chip-row {
	display: flex;
	flex-wrap: wrap;
	gap: 12rpx;
	margin-bottom: 24rpx;
}

.q-tag-chip {
	display: inline-flex;
	align-items: center;
	padding: 8rpx 20rpx;
	border: 1rpx solid transparent;
	border-radius: 999rpx;
	background: #f3f6f6;
	color: #4b5857;
	font-size: 24rpx;
	line-height: 1.4;
}

.q-tag-chip-active {
	border-color: #8de0cd;
	background: #e8f8f4;
	color: #0f9b85;
}

.q-tag-custom-row {
	display: flex;
	align-items: center;
	gap: 16rpx;
	margin-bottom: 12rpx;
}

.q-tag-input {
	flex: 1;
	height: 76rpx;
	padding: 0 20rpx;
	border-radius: 14rpx;
	background: #f7f8fa;
	color: #333;
	font-size: 26rpx;
	box-sizing: border-box;
}

.q-tag-input.is-disabled {
	opacity: 0.65;
}

.q-tag-add-btn {
	width: 132rpx;
	height: 76rpx;
	border-radius: 14rpx;
	background: #3ac2b8;
	color: #fff;
	font-size: 26rpx;
	line-height: 76rpx;
	text-align: center;
}

.q-tag-add-btn.is-disabled {
	opacity: 0.45;
}

.q-tag-active-row {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 22rpx;
	padding: 12rpx 16rpx;
	border-radius: 12rpx;
	background: #f7f8fa;
}

.q-tag-active-text {
	color: #4b5857;
	font-size: 23rpx;
}

.q-tag-remove-btn {
	color: #e05a4f;
	font-size: 23rpx;
}

.q-tag-done-btn {
	height: 88rpx;
	border-radius: 44rpx;
	background: #3ac2b8;
	color: #fff;
	font-size: 30rpx;
	font-weight: 600;
	line-height: 88rpx;
	text-align: center;
}
</style>
