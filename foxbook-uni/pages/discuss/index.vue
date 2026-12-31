<template>
	<view class="category-page">
		<view class="category-header">
			<view class="category-header__title">同城分类</view>
		<view class="category-header__desc">本地生活服务，分类查看更方便</view>
		</view>

		<view class="category-list">
			<view class="category-card category-card--ride" hover-class="category-card--pressed" @tap="goToRide">
				<view class="category-card__icon"><text style="font-size:44rpx;line-height:1">🚗</text></view>
				<view class="category-card__body">
					<view class="category-card__title">顺风车</view>
				<view class="category-card__desc">车找人，人找车</view>
				</view>
				<view class="category-card__enter">查看</view>
			</view>

			<view class="category-card category-card--secondhand" hover-class="category-card--pressed" @tap="goToSecondhand">
				<view class="category-card__icon"><text style="font-size:44rpx;line-height:1">♻️</text></view>
				<view class="category-card__body">
					<view class="category-card__title">闲置交易</view>
				<view class="category-card__desc">闲置好物，轻松交易</view>
				</view>
				<view class="category-card__enter">查看</view>
			</view>

			<view class="category-card category-card--job" hover-class="category-card--pressed" @tap="goToJob">
				<view class="category-card__icon"><text style="font-size:44rpx;line-height:1">💼</text></view>
				<view class="category-card__body">
					<view class="category-card__title">本地兼职招聘</view>
				<view class="category-card__desc">招工找活，本地岗位</view>
				</view>
				<view class="category-card__enter">查看</view>
			</view>
		</view>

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
	background: #f6f7f8;
}

.category-header {
	padding: 12rpx 8rpx 28rpx;
}

.category-header__title {
	font-size: 44rpx;
	font-weight: 700;
	color: #087756;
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
	background: #fff;
}

.category-card--secondhand {
	background: #fff;
}

.category-card--job {
	background: #fff;
}

.category-card__icon {
	width: 96rpx;
	height: 96rpx;
	flex-shrink: 0;
	display: flex;
	align-items: center;
	justify-content: center;
	font-size: 44rpx;
	border-radius: 26rpx;
	background: #e8faf4;
}

.category-card__body {
	flex: 1;
	min-width: 0;
}

.category-card__title {
	font-size: 34rpx;
	font-weight: 600;
	color: #17231f;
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
	color: #087756;
	padding: 10rpx 18rpx;
	border-radius: 999rpx;
	background: #e8faf4;
}

</style>
