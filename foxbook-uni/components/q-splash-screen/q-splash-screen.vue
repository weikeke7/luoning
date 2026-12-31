<template>
	<view
		v-if="visible"
		class="q-splash-screen"
		@touchmove.stop.prevent="noop"
		@tap.stop
	>
		<!-- 背景用同图放大模糊铺满，前景用 aspectFit 完整显示原图，适配 9:16 到 21:9 等不同手机比例 -->
		<view class="q-splash-screen__backdrop">
			<image class="q-splash-screen__backdrop-image" src="/static/splash.jpg" mode="aspectFill" aria-hidden="true" />
		</view>
		<image class="q-splash-screen__poster" src="/static/splash.jpg" mode="aspectFit" />
	</view>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

const STORAGE_KEY = 'foxbook_daily_splash_date';
const SPLASH_DURATION = 2500;

const visible = ref(false);
let hideTimer = null;

function todayKey() {
	const now = new Date();
	const month = String(now.getMonth() + 1).padStart(2, '0');
	const day = String(now.getDate()).padStart(2, '0');
	return `${now.getFullYear()}-${month}-${day}`;
}

function maybeShow() {
	if (visible.value) {
		return;
	}
	const today = todayKey();
	try {
		if (uni.getStorageSync(STORAGE_KEY) === today) {
			return;
		}
		// 当天首次展示时立即记下日期，避免首页反复切换时重复弹出
		uni.setStorageSync(STORAGE_KEY, today);
	} catch (error) {
		console.error('开屏每日记录读写失败:', error);
	}
	visible.value = true;
	if (hideTimer) {
		clearTimeout(hideTimer);
	}
	// 总展示时长固定 2.5 秒（末段 0.32 秒淡出动画由样式控制）
	hideTimer = setTimeout(() => {
		visible.value = false;
		hideTimer = null;
	}, SPLASH_DURATION);
}

function noop() {}

onMounted(() => {
	maybeShow();
});

onBeforeUnmount(() => {
	if (hideTimer) {
		clearTimeout(hideTimer);
		hideTimer = null;
	}
});

defineExpose({ maybeShow });
</script>

<style lang="scss" scoped>
.q-splash-screen {
	position: fixed;
	left: 0;
	top: 0;
	right: 0;
	bottom: 0;
	z-index: 9999;
	overflow: hidden;
	background: #cfe7fb;
	animation: q-splash-fade-out 0.32s ease 2.18s both;
}

.q-splash-screen__backdrop {
	position: absolute;
	left: -6%;
	top: -6%;
	right: -6%;
	bottom: -6%;
	overflow: hidden;
	animation: q-splash-zoom 2.5s cubic-bezier(0.22, 0.61, 0.36, 1) both;
}

.q-splash-screen__backdrop-image {
	display: block;
	width: 100%;
	height: 100%;
	transform: scale(1.16);
	filter: blur(28px);
	opacity: 0.96;
}

.q-splash-screen__poster {
	position: relative;
	z-index: 1;
	display: block;
	width: 100%;
	height: 100%;
	animation: q-splash-zoom 2.5s cubic-bezier(0.22, 0.61, 0.36, 1) both;
}

@keyframes q-splash-zoom {
	0% {
		transform: scale(1.06);
		opacity: 0.72;
	}

	16% {
		opacity: 1;
	}

	100% {
		transform: scale(1);
		opacity: 1;
	}
}

@keyframes q-splash-fade-out {
	from {
		opacity: 1;
	}

	to {
		opacity: 0;
	}
}
</style>
