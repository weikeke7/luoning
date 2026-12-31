<template>
	<view class="empty">
		<view class="empty-image"><text v-if="emoji" style="font-size:52rpx;line-height:1">{{ emoji }}</text><t-icon v-else name="folder-open" size="52rpx" color="#087756" /></view>
		<text class="empty-description">{{ description }}</text>
	</view>
</template>

<script setup>
defineProps({
	emoji: String,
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
	display: flex;
	align-items: center;
	justify-content: center;
	width: 104rpx;
	height: 104rpx;
	border-radius: 50%;
	background: var(--fox-color-brand-light);
}

.empty-description {
	margin-top: 24rpx;
	color: #737b80;
	font-size: 26rpx;
	line-height: 1.6;
	text-align: center;
}
</style>
