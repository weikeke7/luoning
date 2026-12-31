<template>
	<view class="page">
		<view class="header">
			<view class="header-title">我的收藏</view>
			<view class="header-sub">收藏的顺风车信息</view>
		</view>

		<view v-if="!isLoggedIn" class="login-wrap">
			<t-icon name="star" size="76rpx" color="#bbb" />
			<text class="login-tip">登录后查看收藏</text>
			<t-button theme="primary" @click="handleLogin">去登录</t-button>
		</view>

		<view v-else class="list-wrap">
			<view v-for="record in list" :key="record.id" class="ride-card" @click="goDetail(record.item_id)">
				<view class="item-cover-wrap">
					<image v-if="record.item && record.item.images && record.item.images.length" class="cover" :src="utils.imgPath(record.item.images[0], false)" mode="aspectFill" />
					<view v-else class="cover cover-empty">顺风车</view>
					<QImageTags v-if="record.item && record.item.images && record.item.images.length" :tags="getImageTags(record.item.image_tags, record.item.images[0])" :limit="1" />
				</view>
				<view class="item-main">
					<view class="title">{{ record.item?.title || '该信息已不可见' }}</view>
				<view v-if="record.item" class="route">{{ record.item.depart }} <t-icon name="chevron-right" size="26rpx" color="#00C885" /> {{ record.item.destination }}</view>
					<view v-if="record.item" class="meta">{{ formatTime(record.item.depart_time) }} · {{ record.item.seats }}座</view>
					<view class="bottom-line">
						<text v-if="record.item" class="fee">{{ record.item.fee > 0 ? '¥' + record.item.fee_yuan : '免费/面议' }}</text>
						<t-button size="small" theme="light" @click.stop="toggleFavorite(record)">取消收藏</t-button>
					</view>
				</view>
			</view>

			<view v-if="loaded && !list.length && !loading" class="empty">
				<text style="font-size:72rpx;line-height:1">⭐</text>
				<text>还没有收藏顺风车</text>
				<t-button theme="primary" size="small" @click="goRide">去看看</t-button>
			</view>
			<view v-if="loading" class="loading-tip">加载中...</view>
			<view v-else-if="loaded && !hasMore && list.length" class="end-tip">— 没有更多了 —</view>
		</view>
	</view>
</template>

<script setup>
import { computed, ref } from 'vue';
import { onLoad, onReachBottom, onPullDownRefresh, onShow } from '@dcloudio/uni-app';
import { baseAPI } from '@/api/index.js';
import { useUserStore } from '@/store/user';
import utils from '@/utils/utils.js';
import { getImageTags } from '@/utils/imageTags.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';

const userStore = useUserStore();
const isLoggedIn = computed(() => !!userStore.token);
const list = ref([]);
const page = ref(1);
const pageSize = 10;
const hasMore = ref(true);
const loading = ref(false);
const loaded = ref(false);

onLoad(() => {
	if (isLoggedIn.value) loadList(true);
});

onShow(() => {
	if (isLoggedIn.value) loadList(true);
});

onReachBottom(() => {
	if (hasMore.value && !loading.value && isLoggedIn.value) loadList(false);
});

onPullDownRefresh(() => {
	if (isLoggedIn.value) loadList(true, true);
	else uni.stopPullDownRefresh();
});

function loadList(reset = true, fromPull = false) {
	if (loading.value) {
		if (fromPull) uni.stopPullDownRefresh();
		return;
	}
	if (reset) {
		page.value = 1;
		hasMore.value = true;
	}
	loading.value = true;
	baseAPI.get('ride/favorites', { page: page.value, pageSize })
		.then((res) => {
			if (res.code === 200) {
				const result = res.result || {};
				const rows = result.list || [];
				list.value = reset ? rows : list.value.concat(rows);
				hasMore.value = !!result.hasMore;
				page.value += 1;
				loaded.value = true;
			} else if (res.code !== 400) {
				uni.showToast({ title: res.message || '加载失败', icon: 'none' });
			}
		})
		.catch((error) => {
			uni.showToast({ title: error?.message || '加载失败', icon: 'none' });
		})
		.finally(() => {
			loading.value = false;
			if (fromPull) uni.stopPullDownRefresh();
		});
}

function handleLogin() {
	utils.doLogin();
}

function goDetail(itemId) {
	if (!itemId) return;
	uni.navigateTo({ url: `/pages/ride/detail?id=${itemId}` });
}

function goRide() {
	uni.navigateTo({ url: '/pages/ride/index' });
}

function formatTime(timestamp) {
	if (!timestamp) return '时间待定';
	const date = new Date(timestamp * 1000);
	const pad = (n) => String(n).padStart(2, '0');
	return `${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function toggleFavorite(record) {
	baseAPI.post('ride/toggleFavorite', { id: record.item_id })
		.then((res) => {
			if (res.code === 200) {
				uni.showToast({ title: '已取消收藏', icon: 'success' });
				loadList(true);
			} else if (res.code !== 400) {
				uni.showToast({ title: res.message || '操作失败', icon: 'none' });
			}
		})
		.catch((error) => {
			uni.showToast({ title: error?.message || '操作失败', icon: 'none' });
		});
}
</script>

<style lang="scss" scoped>
.page { min-height: 100vh; background: #f5f6f8; padding-bottom: 60rpx; }
.header { padding: 36rpx 24rpx 26rpx; background: linear-gradient(135deg, #e9fff7, #d6f7eb); border-radius: 0 0 32rpx 32rpx; }
.header-title { font-size: 40rpx; font-weight: 700; color: #087756; }
.header-sub { margin-top: 6rpx; font-size: 22rpx; color: #4d8e78; }
.login-wrap { display: flex; flex-direction: column; align-items: center; gap: 24rpx; padding-top: 180rpx; }
.login-tip { font-size: 28rpx; color: #888; }
.list-wrap { padding: 22rpx 24rpx 0; display: flex; flex-direction: column; gap: 20rpx; }
.ride-card { display: flex; gap: 18rpx; padding: 20rpx; background: #fff; border-radius: 22rpx; }
.item-cover-wrap { position: relative; width: 180rpx; height: 180rpx; flex-shrink: 0; border-radius: 16rpx; overflow: hidden; }
.cover { width: 100%; height: 100%; display: block; }
.cover-empty { display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #ffe7d6, #ffc9a8); color: #b05c22; font-weight: 700; font-size: 26rpx; }
.item-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.title { font-size: 29rpx; font-weight: 600; color: #222; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.route { margin-top: 10rpx; font-size: 25rpx; color: #444; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.meta { margin-top: 8rpx; font-size: 23rpx; color: #888; }
.bottom-line { margin-top: auto; display: flex; align-items: center; justify-content: space-between; gap: 12rpx; }
.fee { font-size: 29rpx; font-weight: 700; color: #ff5722; }
.empty { padding: 160rpx 0 60rpx; display: flex; flex-direction: column; align-items: center; gap: 16rpx; color: #888; font-size: 27rpx; }
.empty-icon { font-size: 90rpx; }
.loading-tip, .end-tip { padding: 28rpx 0; text-align: center; font-size: 24rpx; color: #aaa; }
</style>
