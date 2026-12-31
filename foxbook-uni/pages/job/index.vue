<template>
	<view class="page">
		<view class="search-bar">
			<view class="search-input-wrap">
				<t-icon name="search" size="36rpx" color="#999" />
				<input v-model="keyword" class="search-input" placeholder="搜索岗位、单位或地点" confirm-type="search" @confirm="loadList(true)" />
			</view>
			<view class="search-btn" @click="loadList(true)">搜索</view>
		</view>

		<view class="filter-row">
			<view class="type-tabs">
				<text :class="{ active: type === 0 }" @click="changeType(0)">全部</text>
				<text :class="{ active: type === 1 }" @click="changeType(1)">兼职</text>
				<text :class="{ active: type === 2 }" @click="changeType(2)">全职</text>
				<text :class="{ active: type === 3 }" @click="changeType(3)">临时工</text>
			</view>
			<picker mode="selector" :range="sortLabels" :value="sortIndex" @change="changeSort">
				<view class="sort-picker">{{ sortLabels[sortIndex] }} <t-icon name="chevron-down" size="22rpx" /></view>
			</picker>
		</view>

		<scroll-view scroll-x class="category-scroll" :show-scrollbar="false">
			<view class="category-tabs">
				<text :class="{ active: category === 0 }" @click="changeCategory(0)">💼 全部岗位</text>
				<text v-for="item in categoryOptions" :key="item.value" :class="{ active: category === item.value }" @click="changeCategory(item.value)">{{ item.label }}</text>
			</view>
		</scroll-view>

		<view class="list-wrap">
			<view v-for="item in list" :key="item.id" class="ride-card" @click="goDetail(item.id)">
				<view v-if="item.images && item.images.length" class="item-cover-wrap">
					<image v-if="item.images && item.images.length" class="cover" :src="utils.imgPath(item.images[0], false)" mode="aspectFill" />
					<QImageTags v-if="item.images && item.images.length" :tags="getImageTags(item.image_tags, item.images[0])" :limit="1" />
				</view>
				<view class="item-main">
					<view class="headline">
						<text class="item-title">{{ item.title }}</text>
						<text class="fee">{{ item.salary_text }}</text>
					</view>
					<view class="route">{{ item.company }} <text class="arrow">·</text> {{ item.location }}</view>
					<view class="meta-line">{{ item.category_text }} · 招{{ item.headcount }}人{{ item.work_time ? ' · ' + item.work_time : '' }}</view>
					<view class="bottom-line">
						<text class="type-badge">{{ item.type_text }}</text>
						<text class="publisher">{{ item.user?.nickname || '用户' }}</text>
					</view>
				</view>
			</view>
			<q-service-empty emoji="💼" v-if="loaded && !list.length && !loading" title="暂时没有招聘信息" />
			<view v-if="loading" class="loading-tip">加载中...</view>
			<view v-else-if="loaded && !hasMore && list.length" class="end-tip">— 没有更多了 —</view>
		</view>
		<q-service-publish label="发布招聘" @publish="goPublish" />
	</view>
</template>

<script setup>
import { ref } from 'vue';
import { onLoad, onReachBottom, onPullDownRefresh } from '@dcloudio/uni-app';
import { baseAPI } from '@/api/index.js';
import utils from '@/utils/utils.js';
import { getImageTags } from '@/utils/imageTags.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';

const sortOptions = [
	{ label: '最新发布', value: 'latest' },
	{ label: '薪资从高到低', value: 'salary_desc' },
	{ label: '薪资从低到高', value: 'salary_asc' }
];
const sortLabels = sortOptions.map((item) => item.label);
const sortIndex = ref(0);
const sort = ref('latest');
const keyword = ref('');
const type = ref(0);
const category = ref(0);
const categoryOptions = [
	{ label: '🍜 餐饮服务', value: 1 },
	{ label: '🛍️ 零售促销', value: 2 },
	{ label: '📚 教师家教', value: 3 },
	{ label: '🚚 司机物流', value: 4 },
	{ label: '🎧 文员客服', value: 5 },
	{ label: '🛠️ 技工普工', value: 6 },
	{ label: '🧩 其他', value: 7 }
];
const list = ref([]);
const page = ref(1);
const pageSize = 10;
const hasMore = ref(true);
const loading = ref(false);
const loaded = ref(false);

onLoad(() => {
	loadList(true);
});

onReachBottom(() => {
	if (hasMore.value && !loading.value) {
		loadList(false);
	}
});

onPullDownRefresh(() => {
	loadList(true, true);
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
	if (fromPull) uni.showLoading({ title: '刷新中' });
	baseAPI.get('job/getItemList', {
		page: page.value,
		pageSize,
		keyword: keyword.value.trim(),
		type: type.value,
		category: category.value,
		sort: sort.value
	})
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
			uni.showToast({ title: error?.message || '加载失败，请稍后重试', icon: 'none' });
		})
		.finally(() => {
			loading.value = false;
			if (fromPull) {
				uni.hideLoading();
				uni.stopPullDownRefresh();
			}
		});
}

function changeType(value) {
	type.value = value;
	loadList(true);
}

function changeCategory(value) {
	category.value = value;
	loadList(true);
}

function changeSort(event) {
	sortIndex.value = Number(event.detail.value);
	sort.value = sortOptions[sortIndex.value].value;
	loadList(true);
}

function goDetail(id) {
	uni.navigateTo({ url: `/pages/job/detail?id=${id}` });
}

function goPublish() {
	uni.navigateTo({ url: '/pages/job/publish' });
}
</script>

<style lang="scss" scoped>
.page { min-height: 100vh; background: #f6f7f8; padding-bottom: 200rpx; }
.search-bar { display: flex; align-items: center; gap: 16rpx; padding: 20rpx 24rpx 10rpx; }
.search-input-wrap { flex: 1; display: flex; align-items: center; gap: 10rpx; height: 76rpx; padding: 0 24rpx; background: #fff; border-radius: 999rpx; box-sizing: border-box; }
.search-input { flex: 1; font-size: 26rpx; color: #333; }
.search-btn { height: 76rpx; line-height: 76rpx; padding: 0 22rpx; color: #087756; font-size: 26rpx; font-weight: 600; }
.filter-row { display: flex; align-items: center; justify-content: space-between; padding: 12rpx 24rpx 8rpx; }
.type-tabs { display: flex; gap: 26rpx; }
.type-tabs .active { color: #087756; font-weight: 700; font-size: 30rpx; }
.type-tabs text { font-size: 27rpx; color: #666; }
.sort-picker { padding: 10rpx 18rpx; background: #fff; border-radius: 999rpx; font-size: 23rpx; color: #555; white-space: nowrap; }
.category-scroll { width: 100%; }
.category-tabs { display: inline-flex; gap: 14rpx; padding: 12rpx 24rpx 18rpx; }
.category-tabs text { flex-shrink: 0; padding: 10rpx 22rpx; border-radius: 999rpx; background: #fff; font-size: 24rpx; color: #666; }
.category-tabs text.active { background: #00C885; color: #fff; font-weight: 600; }
.list-wrap { padding: 0 24rpx; display: flex; flex-direction: column; gap: 20rpx; }
.ride-card { display: flex; gap: 20rpx; padding: 20rpx; background: #fff; border-radius: 20rpx; }
.item-cover-wrap { position: relative; width: 112rpx; height: 112rpx; flex-shrink: 0; border-radius: 16rpx; overflow: hidden; }
.cover { width: 100%; height: 100%; display: block; }
.headline { display: flex; align-items: baseline; justify-content: space-between; gap: 12rpx; }
.type-badge { color: #087756; background: #e8faf3; padding: 4rpx 14rpx; border-radius: 8rpx; font-size: 23rpx; }
.item-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.item-title { font-size: 30rpx; font-weight: 600; color: #222; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.route { margin-top: 10rpx; font-size: 26rpx; color: #444; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.arrow { color: #087756; margin: 0 4rpx; }
.meta-line { margin-top: 8rpx; font-size: 23rpx; color: #888; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bottom-line { margin-top: 16rpx; display: flex; align-items: center; justify-content: space-between; gap: 12rpx; }
.fee { font-size: 32rpx; font-weight: 700; color: #ff5722; flex-shrink: 0; max-width: 60%; word-break: break-all; }
.publisher { font-size: 22rpx; color: #999; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.loading-tip, .end-tip { padding: 28rpx 0; text-align: center; font-size: 24rpx; color: #aaa; }
</style>
