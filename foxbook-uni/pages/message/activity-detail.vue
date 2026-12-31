<template>
	<view class="container" v-if="activity">
		<view class="head">
			<view class="title">{{ activity.title }}</view>
			<view class="time">{{ formatRelativeTime(activity.created_at) }}</view>
		</view>
		<image
			v-if="activity.cover"
			:src="getImageUrl(activity.cover)"
			class="cover"
			mode="aspectFill"
		/>
		<rich-text v-if="activity.content_type === 2" :nodes="activity.content"></rich-text>
	</view>
</template>

<script setup>
import { onLoad } from '@dcloudio/uni-app'
import { ref } from 'vue'
import { baseAPI } from '@/api/index'
import { formatRelativeTime } from '@/utils/timeFormat.js'
import utils from '@/utils/utils'

const activity = ref(null)

onLoad((options) => {
	const messageId = options.messageId || ''
	if (!messageId) {
		uni.showToast({
			title: '消息不存在',
			icon: 'none'
		})
		return
	}

	baseAPI.get('activityMessage/getDetail', {
		message_id: messageId
	}).then((res) => {
		if (res.code !== 200 || !res.result?.activity) {
			uni.showToast({
				title: res.message || '加载失败',
				icon: 'none'
			})
			return
		}

		activity.value = res.result.activity
		uni.setNavigationBarTitle({
			title: activity.value.title || '活动消息'
		})

		const targetUrl = normalizeUrl(activity.value.url)
		if (Number(activity.value.content_type) === 1 && targetUrl) {
			uni.redirectTo({
				url: `/pages/webview?title=${encodeURIComponent(activity.value.title || '活动消息')}&url=${encodeURIComponent(targetUrl)}`
			})
			return
		}

		if (Number(activity.value.content_type) === 1) {
			uni.showToast({
				title: '活动链接无效',
				icon: 'none'
			})
		}
	})
})

function normalizeUrl(url) {
	const value = String(url || '').trim()
	if (!value) {
		return ''
	}

	try {
		return decodeURIComponent(value)
	} catch (error) {
		return value
	}
}

function getImageUrl(url) {
	return utils.imgPath(url, false)
}
</script>

<style>
page {
	background-color: #fff;
}
</style>
<style lang="scss" scoped>
.container {
	padding: 32rpx 24rpx 48rpx;
}

.head {
	margin-bottom: 20rpx;
}

.title {
	color: #1a1a1a;
	font-size: 40rpx;
	font-weight: 700;
	line-height: 1.5;
}

.time {
	margin-top: 12rpx;
	color: #999;
	font-size: 24rpx;
}

.cover {
	width: 100%;
	height: 360rpx;
	margin-bottom: 28rpx;
	border-radius: 20rpx;
	background: #f5f5f5;
}
</style>
