<template>
	<view class="announcement-page">
		<view v-if="content" class="announcement-card">
			<view class="announcement-card__head">
				<view class="announcement-card__badge">公告</view>
				<view class="announcement-card__title">{{ title }}</view>
			</view>
			<view class="announcement-card__meta">
				<text class="announcement-card__meta-name">{{ siteName }}</text>
				<text v-if="updatedText" class="announcement-card__meta-time">{{ updatedText }}</text>
			</view>
			<view class="announcement-card__divider"></view>
			<view class="announcement-card__content">
				<text user-select>{{ content }}</text>
			</view>
		</view>

		<view v-else class="announcement-empty">
			<view class="announcement-empty__icon">📢</view>
			<view class="announcement-empty__text">暂无公告内容</view>
		</view>

		<view class="announcement-footer">感谢你的关注与支持</view>
	</view>
</template>

<script setup>
import { computed } from 'vue';
import { onLoad, onPullDownRefresh } from '@dcloudio/uni-app';
import { useSiteStore } from '@/store/site';

const siteStore = useSiteStore();
const announcement = computed(() => siteStore.siteConfig.announcement || {});
const title = computed(() => String(announcement.value.title || '').trim() || '站点公告');
const content = computed(() => String(announcement.value.content || '').trim());
const siteName = computed(() => siteStore.siteConfig.title || '永宁');
const updatedText = computed(() => formatTime(announcement.value.updated_at));

function formatTime(value) {
	const timestamp = Number(value);
	if (!Number.isFinite(timestamp) || timestamp <= 0) {
		return '';
	}
	const date = new Date(timestamp > 1e12 ? timestamp : timestamp * 1000);
	const pad = (number) => (number < 10 ? `0${number}` : String(number));
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function refresh() {
	return siteStore.loadSiteConfig(true);
}

onLoad(() => {
	siteStore.applyNavigationTitle('站点公告');
	refresh();
});

onPullDownRefresh(() => {
	refresh().finally(() => {
		uni.stopPullDownRefresh();
	});
});
</script>

<style lang="scss" scoped>
.announcement-page {
	min-height: 100vh;
	box-sizing: border-box;
	padding: 32rpx 28rpx 48rpx;
	background: #f5f5f5;
}

.announcement-card {
	padding: 36rpx 32rpx 40rpx;
	border-radius: 24rpx;
	background: #ffffff;
	box-shadow: 0 6rpx 24rpx rgba(0, 0, 0, 0.05);
}

.announcement-card__head {
	display: flex;
	align-items: center;
	gap: 14rpx;
}

.announcement-card__badge {
	flex-shrink: 0;
	padding: 4rpx 14rpx;
	border-radius: 8rpx;
	background: #ff7a1a;
	color: #ffffff;
	font-size: 22rpx;
	font-weight: 600;
	line-height: 1.4;
}

.announcement-card__title {
	flex: 1;
	min-width: 0;
	font-size: 34rpx;
	font-weight: 600;
	color: #1f2929;
	line-height: 1.45;
	word-break: break-all;
}

.announcement-card__meta {
	display: flex;
	align-items: center;
	gap: 16rpx;
	margin-top: 14rpx;
	color: #9aa3a2;
	font-size: 23rpx;
}

.announcement-card__divider {
	height: 1rpx;
	margin: 28rpx 0;
	background: #eef1f1;
}

.announcement-card__content {
	font-size: 29rpx;
	color: #3d4747;
	line-height: 1.85;
	white-space: pre-wrap;
	word-break: break-word;
}

.announcement-empty {
	display: flex;
	flex-direction: column;
	align-items: center;
	padding: 140rpx 0 60rpx;
}

.announcement-empty__icon {
	font-size: 80rpx;
	opacity: 0.65;
}

.announcement-empty__text {
	margin-top: 24rpx;
	color: #9aa3a2;
	font-size: 28rpx;
}

.announcement-footer {
	margin-top: 36rpx;
	text-align: center;
	color: #b3bbba;
	font-size: 22rpx;
}
</style>
