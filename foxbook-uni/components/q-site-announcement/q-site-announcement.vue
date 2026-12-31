<template>
	<view
		v-if="visible"
		class="q-site-announcement"
		hover-class="q-site-announcement--hover"
		@click="openAnnouncement"
	>
		<view class="q-site-announcement__icon">📢</view>
		<view class="q-site-announcement__main">
			<text class="q-site-announcement__title">{{ title }}</text>
			<text class="q-site-announcement__summary">{{ summary }}</text>
		</view>
		<text class="q-site-announcement__more">查看 ›</text>
	</view>
</template>

<script setup>
import { computed } from 'vue';
import { useSiteStore } from '@/store/site';

const siteStore = useSiteStore();
const announcement = computed(() => siteStore.siteConfig.announcement || {});
const title = computed(() => String(announcement.value.title || '').trim() || '站点公告');
const content = computed(() => String(announcement.value.content || '').trim());
const summary = computed(() => {
	const text = content.value.replace(/\s+/g, ' ');
	return text.length > 42 ? `${text.slice(0, 42)}...` : text;
});
const visible = computed(() => Boolean(announcement.value.enabled) && content.value !== '');

function openAnnouncement() {
	uni.navigateTo({
		url: '/pages/site/announcement'
	});
}
</script>

<style lang="scss" scoped>
.q-site-announcement {
	display: flex;
	align-items: center;
	gap: 18rpx;
	margin-bottom: 20rpx;
	padding: 22rpx 24rpx;
	border-radius: 20rpx;
	border: 1rpx solid #ffe0bd;
	background: linear-gradient(135deg, #fff6e8, #ffffff);
	box-shadow: 0 4rpx 16rpx rgba(255, 138, 43, 0.08);
}

.q-site-announcement--hover {
	opacity: 0.85;
}

.q-site-announcement__icon {
	display: flex;
	align-items: center;
	justify-content: center;
	width: 68rpx;
	height: 68rpx;
	flex-shrink: 0;
	border-radius: 50%;
	background: #fff0dc;
	font-size: 36rpx;
}

.q-site-announcement__main {
	flex: 1;
	min-width: 0;
	display: flex;
	flex-direction: column;
	gap: 6rpx;
}

.q-site-announcement__title {
	display: block;
	font-size: 28rpx;
	font-weight: 600;
	color: #3a2c1c;
	line-height: 1.35;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.q-site-announcement__summary {
	display: block;
	font-size: 23rpx;
	color: #927b60;
	line-height: 1.4;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.q-site-announcement__more {
	flex-shrink: 0;
	font-size: 24rpx;
	font-weight: 600;
	color: #ff7a1a;
}
</style>