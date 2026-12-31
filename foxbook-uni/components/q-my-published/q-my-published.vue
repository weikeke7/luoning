<template>
	<view class="published-entries">
		<view v-for="entry in entries" :key="entry.module" class="published-entry" @tap="open(entry.module)">
			<text style="font-size:40rpx;line-height:1">{{ entry.icon }}</text>
			<text class="entry-label">{{ entry.label }}</text>
		</view>
	</view>
</template>

<script setup>
const entries = [
	{ module: 'secondhand', icon: '📦', label: '我的闲置' },
	{ module: 'ride', icon: '🚗', label: '我的顺风车' },
	{ module: 'job', icon: '💼', label: '我的招聘' }
];

function open(module) {
	uni.navigateTo({ url: `/pages/${module}/my` });
}
</script>

<style scoped>
.published-entries {
	display: flex;
	margin: 0 24rpx 24rpx;
	padding: 28rpx 12rpx;
	border-radius: 20rpx;
	background: #fff;
	box-shadow: 0 8rpx 24rpx rgba(8, 119, 86, 0.06);
}
.published-entry {
	flex: 1;
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 14rpx;
}
.entry-label { font-size: 24rpx; color: #17231f; margin-top: 12rpx; }
</style>
