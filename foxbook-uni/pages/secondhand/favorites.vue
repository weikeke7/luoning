<template>
	<view class="page">
		<view v-if="!isLoggedIn" class="login-wrap">
			<t-icon name="user-circle" size="80rpx" color="#bbb" />
			<text class="login-tip">登录后查看你收藏的闲置</text>
			<t-button theme="primary" @click="handleLogin">去登录</t-button>
		</view>

		<view v-else class="list-wrap">
			<view class="page-tip">收藏的闲置仅保留在售与已售出的信息，已下架或删除的商品会自动隐藏。</view>

			<view
				v-for="record in list"
				:key="record.id"
				class="item-card"
				@click="goDetail(record.item.id)"
			>
				<view class="cover-wrap">
					<image class="cover" :src="utils.imgPath(record.item.images && record.item.images[0])" mode="aspectFill" />
					<QImageTags :tags="getImageTags(record.item.image_tags, record.item.images && record.item.images[0])" :limit="1" />
				</view>
				<view class="info">
					<view class="title">{{ record.item.title }}</view>
					<view class="price-row">
						<text class="price">¥{{ record.item.price_yuan }}</text>
						<text v-if="record.item.status === 40" class="sold-tag">已售出</text>
					</view>
					<view class="tags">
						<text class="sub">{{ record.item.condition_text }}</text>
						<text class="sub">{{ record.item.trade_mode_text }}</text>
						<text class="sub">{{ record.item.region_text }}</text>
					</view>
					<view class="seller">
						<text>卖家：{{ record.item.user?.nickname || '匿名用户' }}</text>
						<text>收藏于 {{ formatDate(record.created_at) }}</text>
					</view>
				</view>
			</view>

			<view v-if="!loading && loaded && list.length === 0" class="empty-wrap">
				<t-icon name="star" size="80rpx" color="#bbb" />
				<text class="empty-text">还没有收藏的闲置</text>
				<t-button size="small" theme="primary" @click="goIndex">去逛逛二手闲置</t-button>
			</view>

			<view v-if="list.length > 0" class="loadmore-text">
				{{ loading ? '加载中...' : (hasMore ? '上拉加载更多' : '没有更多了') }}
			</view>
		</view>
	</view>
</template>

<script setup>
import { onShow, onReachBottom, onPullDownRefresh } from '@dcloudio/uni-app';
import { computed, ref } from 'vue';
import { baseAPI } from '@/api/index.js';
import { useUserStore } from '@/store/user';
import utils from '@/utils/utils.js';
import { getImageTags } from '@/utils/imageTags.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';

const userStore = useUserStore();
const isLoggedIn = computed(() => !!userStore.token);

const list = ref([]);
const page = ref(1);
const hasMore = ref(true);
const loading = ref(false);
const loaded = ref(false);

onShow(() => {
	if (isLoggedIn.value) {
		loadList(true);
	}
});

onPullDownRefresh(() => {
	if (isLoggedIn.value) {
		loadList(true, true);
	} else {
		uni.stopPullDownRefresh();
	}
});

onReachBottom(() => {
	if (isLoggedIn.value && hasMore.value && !loading.value) {
		loadList(false);
	}
});

function loadList(reset, fromPull = false) {
	if (loading.value) {
		if (fromPull) uni.stopPullDownRefresh();
		return;
	}
	if (reset) {
		page.value = 1;
		hasMore.value = true;
	}
	loading.value = true;
	baseAPI.get('secondhand/favorites', {
		page: page.value,
		pageSize: 10
	})
		.then((res) => {
			if (res.code === 200) {
				const result = res.result || {};
				const rows = result.list || [];
				list.value = reset ? rows : list.value.concat(rows);
				hasMore.value = !!result.hasMore;
				page.value += 1;
				loaded.value = true;
			}
		})
		.catch((error) => {
			uni.showToast({ title: error?.message || '加载失败，请稍后重试', icon: 'none' });
		})
		.finally(() => {
			loading.value = false;
			if (fromPull) uni.stopPullDownRefresh();
		});
}

function handleLogin() {
	utils.doLogin();
}

function goDetail(id) {
	uni.navigateTo({ url: `/pages/secondhand/detail?id=${id}` });
}

function goIndex() {
	uni.navigateTo({ url: '/pages/secondhand/index' });
}

function formatDate(timestamp) {
	const ts = Number(timestamp || 0);
	if (!ts) return '';
	const date = new Date(ts * 1000);
	return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}
</script>

<style lang="scss" scoped>
.page {
	min-height: 100vh;
	background: #f5f6f8;
	padding-bottom: 60rpx;
}

.login-wrap {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 24rpx;
	padding-top: 180rpx;
}

.login-tip {
	font-size: 28rpx;
	color: #888;
}

.list-wrap {
	padding: 20rpx 24rpx;
}

.page-tip {
	padding: 16rpx 20rpx;
	margin-bottom: 20rpx;
	border-radius: 14rpx;
	background: #fffbe6;
	color: #8c6b2f;
	font-size: 24rpx;
	line-height: 1.6;
}

.item-card {
	display: flex;
	gap: 20rpx;
	background: #fff;
	border-radius: 20rpx;
	padding: 20rpx;
	margin-bottom: 20rpx;
}

.cover {
	width: 190rpx;
	height: 190rpx;
	border-radius: 14rpx;
	background: #f2f3f5;
	flex-shrink: 0;
}

.cover-wrap {
	position: relative;
	width: 190rpx;
	height: 190rpx;
	flex-shrink: 0;
	border-radius: 14rpx;
	overflow: hidden;
	background: #f2f3f5;
}

.cover-wrap .cover {
	display: block;
	width: 100%;
	height: 100%;
}

.info {
	flex: 1;
	min-width: 0;
	display: flex;
	flex-direction: column;
}

.title {
	font-size: 30rpx;
	font-weight: 600;
	color: #222;
	line-height: 1.4;
	display: -webkit-box;
	-webkit-line-clamp: 2;
	-webkit-box-orient: vertical;
	overflow: hidden;
}

.price-row {
	display: flex;
	align-items: center;
	gap: 12rpx;
	margin-top: 8rpx;
}

.price {
	color: #f5222d;
	font-size: 32rpx;
	font-weight: 700;
}

.sold-tag {
	font-size: 22rpx;
	padding: 2rpx 12rpx;
	border-radius: 8rpx;
	background: #f0f5ff;
	color: #1d39c4;
}

.tags {
	display: flex;
	flex-wrap: wrap;
	gap: 10rpx;
	margin-top: 10rpx;
}

.sub {
	font-size: 22rpx;
	color: #888;
}

.seller {
	margin-top: auto;
	padding-top: 10rpx;
	display: flex;
	justify-content: space-between;
	gap: 10rpx;
	font-size: 22rpx;
	color: #999;
}

.empty-wrap {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 24rpx;
	padding: 120rpx 0;
}

.empty-text {
	font-size: 26rpx;
	color: #999;
}

.loadmore-text {
	text-align: center;
	font-size: 24rpx;
	color: #999;
	padding: 20rpx 0;
}
</style>