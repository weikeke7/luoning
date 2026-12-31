<template>
	<view class="container">
		<view class="message-item" :class="{ unread: !item.is_read }" @click="onMessage(item)" v-for="(item, index) in messageList" :key="index">
			<view class="message-head">
				<view class="badge-group">
					<view class="title">系统通知</view>
				</view>
				<view v-if="!item.is_read" class="dot"></view>
			</view>
			<view class="time">{{ formatRelativeTime(item.created_at) }}</view>
			<view class="content">{{ item.content }}</view>
			<view v-if="getDeletedPost(item)" class="post-section">
				<view class="post-title">{{ getDeletedPost(item).title || '已删除帖子' }}</view>
				<view v-if="getDeletedPost(item).summary" class="post-summary">{{ getDeletedPost(item).summary }}</view>
			</view>
		</view>
		<!-- 加载状态 -->
		<q-empty v-if="messageList.length === 0" description="暂无消息" />
		<q-loadmore v-else :list="messageList" :status="loadStatus" />
	</view>
</template>

<script setup>
import { onLoad, onShow } from '@dcloudio/uni-app';
import { ref } from 'vue';
import { baseAPI } from '@/api/index';
import { formatRelativeTime } from '@/utils/timeFormat.js';

//页面公共变量
let pageNum = 1;
const messageList = ref([]);
const loadStatus = ref('');

// 页面生命周期
onLoad(() => {
	getDataList();
});

onShow(() => {});

// 页面函数

function getDataList() {
	baseAPI
		.post('message/getUserMsgList', {
			type: 9,
			page: pageNum
		})
		.then((res) => {
			if (res.code == 200) {
				messageList.value = res.result?.list || [];
				loadStatus.value = res.result?.hasMore ? 'more' : 'nomore';
			}
		});
}

function onMessage(message) {
	baseAPI
		.post('message/markAsRead', {
			message_id: message.id
		})
		.then((res) => {
			if (res.code === 200) {
				message.is_read = 1;
			}
		});
}

function getDeletedPost(message) {
	if (!message) {
		return null;
	}

	return message.post_snapshot || null;
}
</script>

<style>
page {
	background-color: #f5f5f5;
}
</style>
<style lang="scss" scoped>
.container {
	padding: 24rpx;
}

.message-item {
	background-color: #fff;
	border-radius: 20rpx;
	padding: 32rpx;
	margin-bottom: 24rpx;
	border: 1px solid transparent;

	&:active {
		background-color: #f8f9fa;
		transform: scale(0.99);
	}

	&.unread {
		border-color: rgba(15, 220, 120, 0.24);
	}

	.message-head {
		display: flex;
		align-items: center;
		justify-content: space-between;
		margin-bottom: 12rpx;

		.badge-group {
			display: flex;
			align-items: center;
		}

		.title {
			color: #1a1a1a;
			font-size: 32rpx;
			font-weight: 600;
		}

		.dot {
			width: 14rpx;
			height: 14rpx;
			border-radius: 50%;
			background-color: #ff4d4f;
		}
	}

	.time {
		color: #999;
		margin-bottom: 20rpx;
		font-size: 24rpx;
	}

	.content {
		color: #616161;
		font-size: 28rpx;
		line-height: 1.7;
		margin-bottom: 20rpx;
	}

	.post-section {
		background-color: #f8f9fa;
		border-radius: 16rpx;
		padding: 20rpx 24rpx;

		.post-title {
			color: #1a1a1a;
			font-size: 28rpx;
			font-weight: 600;
			line-height: 1.6;
		}

		.post-summary {
			margin-top: 8rpx;
			color: #999;
			font-size: 24rpx;
			line-height: 1.6;
		}
	}
}
</style>
