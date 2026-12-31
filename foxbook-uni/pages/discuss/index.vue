<template>
	<view class="category-page">
		<view class="category-header">
			<view class="category-header__title">同城分类</view>
			<view class="category-header__desc">顺风车、闲置好物、本地兼职，一站直达</view>
		</view>

		<view class="category-list">
			<view class="category-card category-card--ride" hover-class="category-card--pressed" @tap="goToRide">
				<view class="category-card__icon">🚗</view>
				<view class="category-card__body">
					<view class="category-card__title">顺风车</view>
					<view class="category-card__desc">车找人 · 人找车 · 同路拼车更省心</view>
				</view>
				<view class="category-card__enter">去看看 ›</view>
			</view>

			<view class="category-card category-card--secondhand" hover-class="category-card--pressed" @tap="goToSecondhand">
				<view class="category-card__icon">♻️</view>
				<view class="category-card__body">
					<view class="category-card__title">闲置交易</view>
					<view class="category-card__desc">闲置好物 · 信息撮合 · 面交 / 邮寄</view>
				</view>
				<view class="category-card__enter">去逛逛 ›</view>
			</view>

			<view class="category-card category-card--job" hover-class="category-card--pressed" @tap="goToJob">
				<view class="category-card__icon">💼</view>
				<view class="category-card__body">
					<view class="category-card__title">本地兼职招聘</view>
					<view class="category-card__desc">招工找活 · 本地临工 · 兼职信息</view>
				</view>
				<view class="category-card__enter">去看看 ›</view>
			</view>
		</view>

		<view class="category-tip">每个入口相互独立，点击即可进入对应分类</view>
	</view>
	<q-tabbar :selected="1"></q-tabbar>
</template>

<script setup>
function goToRide() {
	uni.navigateTo({ url: '/pages/ride/index' });
}

function goToSecondhand() {
	uni.navigateTo({ url: '/pages/secondhand/index' });
}

function goToJob() {
	uni.navigateTo({ url: '/pages/job/index' });
}
</script>

<style lang="scss" scoped>
.category-page {
	min-height: 100vh;
	padding: 28rpx 24rpx 40rpx;
	box-sizing: border-box;
	background: linear-gradient(180deg, #f1fbf5 0%, #f5f6f8 320rpx, #f5f6f8 100%);
}

.category-header {
	padding: 12rpx 8rpx 28rpx;
}

.category-header__title {
	font-size: 44rpx;
	font-weight: 700;
	color: #1f2929;
	line-height: 1.3;
}

.category-header__desc {
	margin-top: 10rpx;
	font-size: 24rpx;
	color: #7b8787;
	line-height: 1.5;
}

.category-list {
	display: flex;
	flex-direction: column;
	gap: 24rpx;
}

.category-card {
	display: flex;
	align-items: center;
	gap: 24rpx;
	padding: 32rpx 26rpx;
	border-radius: 28rpx;
	box-sizing: border-box;
	position: relative;
	overflow: hidden;
	transition: transform 0.15s ease, opacity 0.15s ease;
}

.category-card--pressed {
	transform: scale(0.985);
	opacity: 0.9;
}

.category-card--ride {
	background: linear-gradient(135deg, #fff2e4 0%, #ffe4d1 100%);
	box-shadow: 0 8rpx 24rpx rgba(255, 128, 51, 0.12);
}

.category-card--secondhand {
	background: linear-gradient(135deg, #e9f9f0 0%, #ffffff 100%);
	box-shadow: 0 8rpx 24rpx rgba(15, 220, 120, 0.1);
}

.category-card--job {
	background: linear-gradient(135deg, #ebf2ff 0%, #ffffff 100%);
	box-shadow: 0 8rpx 24rpx rgba(54, 114, 255, 0.1);
}

.category-card__icon {
	width: 96rpx;
	height: 96rpx;
	flex-shrink: 0;
	display: flex;
	align-items: center;
	justify-content: center;
	font-size: 52rpx;
	border-radius: 26rpx;
	background: rgba(255, 255, 255, 0.75);
}

.category-card__body {
	flex: 1;
	min-width: 0;
}

.category-card__title {
	font-size: 34rpx;
	font-weight: 600;
	color: #1f2929;
	line-height: 1.35;
}

.category-card__desc {
	margin-top: 8rpx;
	font-size: 23rpx;
	color: #6d7b7b;
	line-height: 1.45;
}

.category-card__enter {
	flex-shrink: 0;
	font-size: 23rpx;
	font-weight: 600;
	color: #3b6e55;
	padding: 10rpx 18rpx;
	border-radius: 999rpx;
	background: rgba(255, 255, 255, 0.68);
}

.category-tip {
	margin-top: 28rpx;
	text-align: center;
	font-size: 22rpx;
	color: #98a4a4;
	line-height: 1.5;
}
</style>