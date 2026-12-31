<template>
	<view class="empty">
		<image class="empty-image" src="/static/empty.png" mode="aspectFit" />
		<text class="empty-description">{{ description }}</text>
	</view>
</template>

<script setup>
defineProps({
	description: {
		type: String,
		default: '暂无内容'
	}
})
</script>

<style lang="scss" scoped>
.empty {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	padding: 80rpx 32rpx;
}

.empty-image {
	width: 240rpx;
	height: 240rpx;
}

.empty-description {
	margin-top: 24rpx;
	color: #999;
	font-size: 26rpx;
	line-height: 1.6;
	text-align: center;
}
</style>
