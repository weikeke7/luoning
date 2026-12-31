<template>
	<view class="message-category">
		<t-badge t-class="badge-wrap" :count="likeAndFavoriteCount" :max-count="99">
			<view class="category-item" @click="jumpMessageList('like_and_favorite')">
				<image src="/static/m_1.png" class="category-icon"></image>
				<text class="category-name">赞和收藏</text>
			</view>
		</t-badge>

		<t-badge t-class="badge-wrap" :count="tabbarStore.messageStats.follow_count" :max-count="99">
			<view class="category-item" @click="jumpMessageList('follow')">
				<image src="/static/m_2.png" class="category-icon"></image>
				<text class="category-name">新增关注</text>
			</view>
		</t-badge>

		<t-badge t-class="badge-wrap" :count="tabbarStore.messageStats.comment_count" :max-count="99">
			<view class="category-item" @click="jumpMessageList('comment')">
				<image src="/static/m_3.png" class="category-icon"></image>
				<text class="category-name">评论</text>
			</view>
		</t-badge>
	</view>
	<view class="message-cell-group">
		<navigator
			url="/pages/message/system"
			class="message-cell message-cell--system"
			hover-class="message-cell-hover"
		>
			<t-badge :count="tabbarStore.messageStats.system_count" :max-count="99">
				<view class="message-icon-wrap message-icon-wrap--system">
					<image src="/static/m_4.png" class="message-icon-image" mode="aspectFit" />
				</view>
			</t-badge>
			<view class="message-content">
				<view class="message-head">
					<text class="message-title">系统消息</text>
					<text v-if="tabbarStore.messageStats.new_system" class="message-time">
						{{ formatRelativeTime(tabbarStore.messageStats.new_system?.created_at) }}
					</text>
				</view>
				<view class="message-desc">{{ systemPreview }}</view>
			</view>
			<view class="message-arrow" aria-hidden="true"></view>
		</navigator>

		<navigator
			url="/pages/message/activity"
			class="message-cell message-cell--activity"
			hover-class="message-cell-hover"
		>
			<t-badge :count="tabbarStore.messageStats.activity_count" :max-count="99">
				<view class="message-icon-wrap message-icon-wrap--activity">
					<text class="activity-icon">活</text>
				</view>
			</t-badge>
			<view class="message-content">
				<view class="message-head">
					<text class="message-title">活动消息</text>
					<text v-if="tabbarStore.messageStats.new_activity" class="message-time">
						{{ formatRelativeTime(tabbarStore.messageStats.new_activity?.created_at) }}
					</text>
				</view>
				<view class="message-desc">{{ activityPreview }}</view>
			</view>
			<view class="message-arrow" aria-hidden="true"></view>
		</navigator>
	</view>
	<q-tabbar :selected="3"></q-tabbar>
</template>

<script setup>
import { computed } from 'vue';
import { useTabbarStore } from '@/store/tabbar';
import { formatRelativeTime } from '@/utils/timeFormat.js';

const tabbarStore = useTabbarStore();
const likeAndFavoriteCount = computed(() => {
	return Number(tabbarStore.messageStats.like_count || 0) + Number(tabbarStore.messageStats.favorite_count || 0);
});

const systemPreview = computed(() => {
	return tabbarStore.messageStats.new_system?.content || '暂无消息';
});

const activityPreview = computed(() => {
	const latest = tabbarStore.messageStats.new_activity;
	if (!latest) {
		return '暂无消息';
	}

	return latest.activity_meta?.title || latest.content || '暂无消息';
});

function jumpMessageList(type) {
	uni.navigateTo({
		url: `/pages/message/list?type=${type}`
	});
}
</script>

<style lang="scss" scoped>
.message-category {
	display: flex;
	padding: 20rpx;

	.category-item {
		display: flex;
		flex-direction: column;
		align-items: center;
		margin: auto;
		font-size: 24rpx;

		.category-icon {
			width: 80rpx;
			height: 80rpx;
		}

		.category-name {
			color: #000;
			margin-top: 10rpx;
		}
	}
}

.message-cell-group {
	display: flex;
	flex-direction: column;
	padding: 12rpx 24rpx 32rpx;
}

.message-cell {
	width: 100%;
	box-sizing: border-box;
	display: flex;
	align-items: center;
	padding: 26rpx 24rpx;
	border: 1rpx solid #edf2f0;
	border-radius: 28rpx;
	background: #fff;
	box-shadow: 0 8rpx 24rpx rgba(15, 60, 45, 0.045);
	transition: opacity 0.15s ease;
}

.message-cell + .message-cell {
	margin-top: 20rpx;
}

.message-cell--system {
	border-color: #e7f1fc;
	background: linear-gradient(135deg, #f4f9ff 0%, #ffffff 72%);
}

.message-cell--activity {
	border-color: #e4f4ec;
	background: linear-gradient(135deg, #f2fbf7 0%, #ffffff 72%);
}

.message-cell-hover {
	opacity: 0.86;
}

.message-icon-wrap {
	display: flex;
	align-items: center;
	justify-content: center;
	width: 88rpx;
	height: 88rpx;
	margin-right: 22rpx;
	flex-shrink: 0;
	border-radius: 26rpx;
	box-sizing: border-box;
}

.message-icon-wrap--system {
	background: linear-gradient(145deg, #eef7ff 0%, #d8ecff 100%);
	box-shadow: 0 6rpx 16rpx rgba(28, 136, 247, 0.12);
}

.message-icon-wrap--activity {
	background: linear-gradient(145deg, #34dc92 0%, #0fbf72 100%);
	box-shadow: 0 6rpx 16rpx rgba(15, 191, 114, 0.18);
}

.message-icon-image {
	display: block;
	width: 68rpx;
	height: 68rpx;
}

.activity-icon {
	color: #fff;
	font-size: 38rpx;
	font-weight: 700;
	line-height: 1;
}

.message-content {
	flex: 1;
	min-width: 0;
	display: flex;
	flex-direction: column;
}

.message-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
}

.message-title {
	color: #1e2b26;
	font-size: 31rpx;
	font-weight: 600;
	line-height: 1.35;
}

.message-time {
	flex-shrink: 0;
	margin-left: 12rpx;
	color: #9ba7a2;
	font-size: 22rpx;
	line-height: 1.35;
}

.message-desc {
	margin-top: 8rpx;
	overflow: hidden;
	color: #8d9994;
	font-size: 25rpx;
	line-height: 1.45;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.message-arrow {
	flex-shrink: 0;
	width: 14rpx;
	height: 14rpx;
	margin-left: 16rpx;
	margin-right: 4rpx;
	border-top: 3rpx solid #b9c5c0;
	border-right: 3rpx solid #b9c5c0;
	transform: rotate(45deg);
	opacity: 0.85;
}

:deep(.badge-wrap) {
	display: flex;
	margin: 0 auto;
}
</style>
