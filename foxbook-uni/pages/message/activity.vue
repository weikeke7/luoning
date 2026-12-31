<template>
	<view class="container">
		<view
			v-for="item in messageList"
			:key="item.id"
			class="message-item"
			:class="{ unread: !item.is_read }"
			@click="openDetail(item)"
		>
			<view class="message-head">
				<view class="title">{{ item.activity_meta?.title || '活动消息' }}</view>
				<view v-if="!item.is_read" class="dot"></view>
			</view>
			<view class="time">{{ formatRelativeTime(item.created_at) }}</view>
			<view v-if="Number(item.activity_meta?.content_type) !== 1" class="content">
				{{ item.activity_meta?.summary || item.content }}
			</view>
			<image
				v-if="item.activity_meta?.cover"
				:src="getImageUrl(item.activity_meta.cover)"
				class="cover"
				mode="aspectFill"
			/>
			<view v-if="Number(item.activity_meta?.content_type) === 1" class="detail-entry">
				<text class="detail-entry-text">查看详情</text>
				<u-icon name="arrow-rightward" color="#999999" size="16"></u-icon>
			</view>
		</view>

		<q-empty v-if="messageList.length === 0" description="暂无消息" />
		<q-loadmore v-else :list="messageList" :status="loadStatus" />
	</view>
</template>

<script setup>
import { onLoad } from '@dcloudio/uni-app'
import { ref } from 'vue'
import { baseAPI } from '@/api/index'
import { formatRelativeTime } from '@/utils/timeFormat.js'
import utils from '@/utils/utils'

const messageList = ref([])
const loadStatus = ref('nomore')

onLoad(() => {
	getDataList()
})

function getDataList() {
	baseAPI.post('message/getUserMsgList', {
		type: 10,
		page: 1
	}).then((res) => {
		if (res.code === 200) {
			messageList.value = res.result?.list || []
			loadStatus.value = res.result?.hasMore ? 'more' : 'nomore'
		}
	})
}

function openDetail(message) {
	uni.navigateTo({
		url: `/pages/message/activity-detail?messageId=${message.id}`
	})
}

function getImageUrl(url) {
	return utils.imgPath(url, false)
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

	&.unread {
		border-color: rgba(15, 220, 120, 0.24);
	}
}

.message-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 12rpx;
}

.title {
	color: #1a1a1a;
	font-size: 32rpx;
	font-weight: 600;
	line-height: 1.5;
}

.dot {
	width: 14rpx;
	height: 14rpx;
	border-radius: 50%;
	background-color: #ff4d4f;
}

.time {
	color: #999;
	margin-bottom: 16rpx;
	font-size: 24rpx;
}

.content {
	color: #616161;
	font-size: 28rpx;
	line-height: 1.7;
}

.cover {
	margin-top: 20rpx;
	width: 100%;
	height: 320rpx;
	border-radius: 18rpx;
	background: #f5f5f5;
}

.detail-entry {
	margin-top: 20rpx;
	display: flex;
	align-items: center;
	justify-content: flex-end;
	gap: 12rpx;
	color: #999;
	font-size: 26rpx;
	font-weight: 500;
}
</style>
