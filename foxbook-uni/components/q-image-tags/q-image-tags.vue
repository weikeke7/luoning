<template>
	<view class="q-image-tags" :class="{ 'is-small': small }">
		<view
			v-for="item in placedTags"
			:key="item.key"
			v-show="item.visible"
			class="q-image-pin"
			:class="{ 'is-left': item.left, 'is-small': small }"
			:style="{ left: item.leftPercent, top: item.topPercent }"
		>
			<view class="q-image-pin-dot" />
			<view class="q-image-pin-stem" />
			<view v-if="item.showLabel" class="q-image-pin-label" :style="item.labelStyle">{{ item.text }}</view>
		</view>
		<view v-if="legacyTags.length" class="q-image-legacy">
			<text v-for="tag in legacyTags" :key="tag.key" class="q-image-tag">{{ tag.text }}</text>
		</view>
	</view>
</template>

<script setup>
import { computed, getCurrentInstance, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { normalizeImageTags } from '@/utils/imageTags.js';

const props = defineProps({
	tags: {
		type: Array,
		default: () => []
	},
	limit: {
		type: Number,
		default: 3
	},
	small: {
		type: Boolean,
		default: false
	}
});

const instance = getCurrentInstance();
const containerRatio = ref(1);
const containerWidth = ref(0);
let measureTimer = null;
let unmounted = false;
let rpxUnit = 0.5;

const normalizedTags = computed(() => normalizeImageTags(props.tags));
const visibleTags = computed(() => normalizedTags.value.slice(0, Math.max(0, Number(props.limit) || 0)));

const placedTags = computed(() => {
	const containerAspect = containerRatio.value > 0 ? containerRatio.value : 1;
	const width = containerWidth.value > 0 ? containerWidth.value : 0;
	const labelOffset = rpxUnit * (props.small ? 20 : 29);
	const labelCap = uni.upx2px(props.small ? 140 : 240);
	const result = [];
	visibleTags.value.forEach((tag, index) => {
		if (tag.x === null || tag.y === null) {
			return;
		}
		const imageAspect = Number(tag.aspect) > 0 ? Number(tag.aspect) : 1;
		let x = tag.x;
		let y = tag.y;
		// 显示容器使用 aspectFill 时会裁切图片，把原图坐标换算成当前可见区域的坐标
		if (imageAspect > containerAspect) {
			x = 0.5 + (imageAspect / containerAspect) * (x - 0.5);
		} else if (imageAspect < containerAspect) {
			y = 0.5 + (containerAspect / imageAspect) * (y - 0.5);
		}
		const visible = x >= 0 && x <= 1 && y >= 0 && y <= 1;
		const left = x > 0.5;
		const sideSpace = width > 0 ? (left ? x : 1 - x) * width : 0;
		const labelWidth = width > 0 ? Math.min(labelCap, Math.max(0, sideSpace - labelOffset)) : 0;
		const showLabel = !props.small || width === 0 || width >= 60;
		result.push({
			key: `pin-${index}-${tag.text}`,
			text: tag.text,
			visible,
			left,
			showLabel: showLabel && (width === 0 || labelWidth > 0),
			labelStyle: labelWidth > 0 ? { maxWidth: `${labelWidth}px` } : {},
			leftPercent: `${(x * 100).toFixed(3)}%`,
			topPercent: `${(y * 100).toFixed(3)}%`
		});
	});
	return result;
});

const legacyTags = computed(() => {
	return visibleTags.value
		.map((tag, index) => ({ key: `legacy-${index}-${tag.text}`, text: tag.text, pinned: tag.x !== null && tag.y !== null }))
		.filter((tag) => !tag.pinned)
		.map((tag) => ({ key: tag.key, text: tag.text }));
});

function measureContainer() {
	if (unmounted || !instance) {
		return;
	}
	const proxy = instance.proxy || instance;
	uni.createSelectorQuery().in(proxy).select('.q-image-tags').boundingClientRect((rect) => {
		if (!rect || !(rect.width > 0) || !(rect.height > 0)) {
			return;
		}
		if (typeof uni.upx2px === 'function') {
			rpxUnit = Number(uni.upx2px(100)) / 100 || 0.5;
		}
		containerWidth.value = rect.width;
		const ratio = rect.width / rect.height;
		if (Number.isFinite(ratio) && ratio > 0) {
			containerRatio.value = ratio;
		}
	}).exec();
}

onMounted(() => {
	nextTick(() => {
		measureContainer();
		// 图片异步加载、容器布局完成后其宽高可能变化，补测一次
		measureTimer = setTimeout(measureContainer, 160);
	});
});

watch(() => props.tags, () => {
	nextTick(measureContainer);
}, { deep: true });

onBeforeUnmount(() => {
	unmounted = true;
	if (measureTimer) {
		clearTimeout(measureTimer);
		measureTimer = null;
	}
});
</script>

<style lang="scss" scoped>
.q-image-tags {
	position: absolute;
	left: 0;
	top: 0;
	right: 0;
	bottom: 0;
	z-index: 2;
	pointer-events: none;
	box-sizing: border-box;
}

.q-image-pin {
	position: absolute;
	width: 0;
	height: 0;
	z-index: 2;
}

.q-image-pin-dot {
	position: absolute;
	left: 0;
	top: 0;
	width: 18rpx;
	height: 18rpx;
	margin: -9rpx 0 0 -9rpx;
	border-radius: 50%;
	background: #ffd400;
	box-shadow: 0 0 0 8rpx rgba(255, 255, 255, 0.35);
}

.q-image-pin-stem {
	position: absolute;
	left: 11rpx;
	top: -2rpx;
	width: 16rpx;
	height: 4rpx;
	background: rgba(255, 255, 255, 0.9);
}

.q-image-pin-label {
	position: absolute;
	left: 29rpx;
	top: 0;
	transform: translateY(-50%);
	max-width: 240rpx;
	padding: 7rpx 18rpx;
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

.q-image-pin.is-left .q-image-pin-stem {
	left: auto;
	right: 11rpx;
}

.q-image-pin.is-left .q-image-pin-label {
	left: auto;
	right: 29rpx;
}

.q-image-pin.is-small .q-image-pin-dot {
	width: 12rpx;
	height: 12rpx;
	margin: -6rpx 0 0 -6rpx;
	box-shadow: 0 0 0 4rpx rgba(255, 255, 255, 0.32);
}

.q-image-pin.is-small .q-image-pin-stem {
	left: 7rpx;
	top: -1.5rpx;
	width: 9rpx;
	height: 3rpx;
}

.q-image-pin.is-small .q-image-pin-label {
	left: 20rpx;
	max-width: 140rpx;
	padding: 2rpx 10rpx;
	font-size: 17rpx;
	line-height: 1.4;
}

.q-image-pin.is-small.is-left .q-image-pin-stem {
	left: auto;
	right: 7rpx;
}

.q-image-pin.is-small.is-left .q-image-pin-label {
	left: auto;
	right: 20rpx;
}

.q-image-legacy {
	position: absolute;
	left: 10rpx;
	bottom: 10rpx;
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 6rpx;
	max-width: calc(100% - 20rpx);
	box-sizing: border-box;
}

.q-image-tag {
	max-width: 100%;
	padding: 0 10rpx;
	overflow: hidden;
	border-radius: 999rpx;
	background: rgba(0, 0, 0, 0.62);
	color: #fff;
	font-size: 20rpx;
	line-height: 1.55;
	text-overflow: ellipsis;
	white-space: nowrap;
	box-sizing: border-box;
}

.q-image-tags.is-small .q-image-legacy {
	left: 6rpx;
	bottom: 6rpx;
	gap: 4rpx;
	max-width: calc(100% - 12rpx);
}

.q-image-tags.is-small .q-image-tag {
	padding: 0 8rpx;
	font-size: 17rpx;
}
</style>
