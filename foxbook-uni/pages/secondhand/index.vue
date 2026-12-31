<template>
	<view class="page">
		<!-- 搜索栏 -->
		<view class="search-bar">
			<view class="search-input-wrap">
				<t-icon name="search" size="36rpx" color="#999" />
				<input
					class="search-input"
					v-model="keyword"
					placeholder="搜索闲置物品"
					confirm-type="search"
					@confirm="onSearch"
				/>
			</view>
			<view class="search-btn" @click="onSearch">搜索</view>
		</view>

		<!-- 分类 -->
		<scroll-view scroll-x class="category-scroll" :show-scrollbar="false">
			<view class="category-row">
				<view
					class="category-item"
					:class="{ active: activeCategory === '' }"
					@click="selectCategory('')"
				>
					📦 全部
				</view>
				<view
					v-for="item in categories"
					:key="item.id"
					class="category-item"
					:class="{ active: activeCategory === item.id }"
					@click="selectCategory(item.id)"
				>
					{{ item.name }}
				</view>
			</view>
		</scroll-view>

		<!-- 排序与交易方式 -->
		<view class="filter-row">
			<view class="sort-tabs">
				<text :class="{ active: sort === 'latest' }" @click="changeSort('latest')">最新</text>
				<text :class="{ active: sort === 'price_asc' }" @click="changeSort('price_asc')">价格↑</text>
				<text :class="{ active: sort === 'price_desc' }" @click="changeSort('price_desc')">价格↓</text>
			</view>
			<view class="trade-tabs">
				<text :class="{ active: tradeMode === 0 }" @click="changeTrade(0)">全部</text>
				<text :class="{ active: tradeMode === 1 }" @click="changeTrade(1)">面交</text>
				<text :class="{ active: tradeMode === 2 }" @click="changeTrade(2)">邮寄</text>
			</view>
		</view>

		<!-- 列表 -->
		<view class="list-wrap">
			<view v-for="(column, side) in columns" :key="side" class="product-column">
				<view
					v-for="item in column"
					:key="item.id"
					class="item-card"
					@click="goDetail(item.id)"
				>
					<view class="item-cover-wrap" :style="{ height: item.coverHeight + 'rpx' }">
						<image class="item-cover" :src="utils.imgPath(item.images && item.images[0])" mode="aspectFill" />
						<QImageTags :tags="getImageTags(item.image_tags, item.images && item.images[0])" :limit="1" />
					</view>
					<view class="item-info">
						<view class="item-title">{{ item.title }}</view>
						<view class="item-price-row">
							<text class="item-price">¥{{ item.price_yuan }}</text>
							<text v-if="item.trade_mode_text" class="item-mode">{{ item.trade_mode_text }}</text>
						</view>
						<view class="item-tags">
							<text class="tag condition">{{ item.condition_text }}</text>
							<text class="tag region">{{ item.region_text }}</text>
						</view>
						<view class="item-foot">
							<view class="seller">
								<image
									class="seller-avatar"
									:src="utils.getAvatarPath(item.user?.avatar)"
									mode="aspectFill"
								/>
								<text class="seller-name">{{ item.user?.nickname || '匿名用户' }}</text>
							</view>
							<text class="item-time">{{ relativeTime(item.created_at) }}</text>
						</view>
					</view>
				</view>
			</view>
		</view>

			<q-service-empty emoji="🛍️" v-if="!loading && loaded && list.length === 0" title="还没有找到合适的闲置物品" />

			<view v-if="list.length > 0" class="loadmore-text">
				{{ loading ? '加载中...' : (hasMore ? '上拉加载更多' : '没有更多了') }}
			</view>

		<!-- 发布按钮 -->
		<q-service-publish label="发布闲置" @publish="goPublish" />
	</view>
</template>

<script setup>
import { onLoad, onReachBottom, onPullDownRefresh } from '@dcloudio/uni-app';
import { computed, ref } from 'vue';
import { baseAPI } from '@/api/index.js';
import utils from '@/utils/utils.js';
import { getImageTags } from '@/utils/imageTags.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';

const categories = ref([]);
const activeCategory = ref('');
const keyword = ref('');
const sort = ref('latest');
const tradeMode = ref(0);

const list = ref([]);
// 按封面比例和标题行数估算列高，分页追加时保持已有商品的位置。
const columns = computed(() => {
	const result = [[], []];
	const heights = [0, 0];
	list.value.forEach((item, index) => {
		const tags = getImageTags(item.image_tags, item.images?.[0]);
		const aspect = tags.find(tag => tag.aspect)?.aspect;
		const coverHeight = aspect ? Math.round(Math.max(260, Math.min(460, 340 / aspect))) : [380, 314, 400, 342][index % 4];
		const side = heights[0] <= heights[1] ? 0 : 1;
		result[side].push({ ...item, coverHeight });
		heights[side] += coverHeight + 220 + (item.title?.length > 10 ? 42 : 0);
	});
	return result;
});
const page = ref(1);
const pageSize = 10;
const hasMore = ref(true);
const loading = ref(false);
const loaded = ref(false);

onLoad(() => {
	getCategories();
	loadList(true);
});

onPullDownRefresh(() => {
	loadList(true, true);
});

onReachBottom(() => {
	if (hasMore.value && !loading.value) {
		loadList(false);
	}
});

function getCategories() {
	baseAPI.get('secondhand/getCategories').then((res) => {
		if (res.code === 200) {
			categories.value = res.result || [];
		}
	});
}

function loadList(reset, fromPull = false) {
	if (loading.value) {
		if (fromPull) {
			uni.stopPullDownRefresh();
		}
		return;
	}
	if (reset) {
		page.value = 1;
		hasMore.value = true;
	}
	loading.value = true;

	baseAPI.get('secondhand/getItemList', {
		page: page.value,
		pageSize,
		category_id: activeCategory.value || '',
		keyword: keyword.value.trim(),
		sort: sort.value,
		trade_mode: tradeMode.value || ''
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
			if (fromPull) {
				uni.stopPullDownRefresh();
			}
		});
}

function onSearch() {
	loadList(true);
}

function selectCategory(id) {
	activeCategory.value = id;
	loadList(true);
}

function changeSort(value) {
	sort.value = value;
	loadList(true);
}

function changeTrade(value) {
	tradeMode.value = value;
	loadList(true);
}

function goDetail(id) {
	uni.navigateTo({ url: `/pages/secondhand/detail?id=${id}` });
}

function goPublish() {
	uni.navigateTo({ url: '/pages/secondhand/publish' });
}

function relativeTime(timestamp) {
	const ts = Number(timestamp || 0);
	if (!ts) return '';
	const diff = Math.max(0, Math.floor(Date.now() / 1000) - ts);
	if (diff < 60) return '刚刚';
	if (diff < 3600) return `${Math.floor(diff / 60)}分钟前`;
	if (diff < 86400) return `${Math.floor(diff / 3600)}小时前`;
	if (diff < 2592000) return `${Math.floor(diff / 86400)}天前`;
	const date = new Date(ts * 1000);
	return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}
</script>

<style lang="scss" scoped>
.page {
	min-height: 100vh;
	background: #f5f6f8;
	padding-bottom: 160rpx;
}

.search-bar {
	display: flex;
	align-items: center;
	gap: 16rpx;
	padding: 20rpx 24rpx 12rpx;
	background: #fff;
}

.search-input-wrap {
	flex: 1;
	display: flex;
	align-items: center;
	gap: 12rpx;
	height: 72rpx;
	padding: 0 24rpx;
	border-radius: 36rpx;
	background: #f2f3f5;
}

.search-input {
	flex: 1;
	font-size: 28rpx;
	color: #333;
}

.search-btn {
	font-size: 28rpx;
	color: $-color-theme;
	font-weight: 500;
	padding: 0 8rpx;
}

.category-scroll {
	background: #fff;
	white-space: nowrap;
}

.category-row {
	display: inline-flex;
	padding: 12rpx 24rpx 0;
}

.category-item {
	margin-right: 28rpx;
	padding: 12rpx 4rpx 20rpx;
	font-size: 28rpx;
	color: #555;
	border-bottom: 4rpx solid transparent;
}

.category-item.active {
	color: $-color-theme;
	font-weight: 600;
	border-bottom-color: $-color-theme;
}

.filter-row {
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 18rpx 24rpx;
	background: #fff;
	border-top: 1rpx solid #f0f0f0;
}

.sort-tabs text,
.trade-tabs text {
	margin-right: 24rpx;
	font-size: 26rpx;
	color: #666;
}

.sort-tabs text.active,
.trade-tabs text.active {
	color: $-color-theme;
	font-weight: 600;
}

.trade-tabs text:last-child {
	margin-right: 0;
}

.list-wrap {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 20rpx;
	padding: 20rpx 24rpx;
}

.product-column { min-width: 0; }

.item-card {
	margin-bottom: 20rpx;
	display: block;
	min-width: 0;
	background: #fff;
	border-radius: 20rpx;
	overflow: hidden;
	box-shadow: 0 4rpx 16rpx rgba(16, 24, 40, .04);
}

.item-cover {
	width: 100%;
	height: 320rpx;
	flex-shrink: 0;
	border-radius: 16rpx;
	background: #f2f3f5;
}

.item-cover-wrap {
	position: relative;
	width: 100%;
	height: 320rpx;
	flex-shrink: 0;
	border-radius: 16rpx;
	overflow: hidden;
	background: #f2f3f5;
}

.item-cover-wrap .item-cover {
	display: block;
	width: 100%;
	height: 100%;
}

.item-info {
	padding: 16rpx 16rpx 18rpx;
	display: flex;
	flex-direction: column;
	min-width: 0;
}

.item-title {
	font-size: 30rpx;
	font-weight: 600;
	color: #222;
	line-height: 1.4;
	display: -webkit-box;
	-webkit-line-clamp: 2;
	-webkit-box-orient: vertical;
	overflow: hidden;
}

.item-price-row {
	display: flex;
	align-items: center;
	gap: 12rpx;
	margin-top: 10rpx;
}

.item-price {
	color: #ff5722;
	font-size: 34rpx;
	font-weight: 700;
}

.item-mode {
	font-size: 22rpx;
	color: #888;
}

.item-tags {
	display: flex;
	flex-wrap: wrap;
	gap: 10rpx;
	margin-top: 10rpx;
}

.tag {
	font-size: 22rpx;
	padding: 4rpx 12rpx;
	border-radius: 8rpx;
}

.tag.condition {
	color: #0b8f5c;
	background: #e8f8f0;
}

.tag.region {
	color: #666;
	background: #f2f3f5;
}

.item-foot {
	margin-top: auto;
	padding-top: 12rpx;
	display: flex;
	align-items: center;
	justify-content: space-between;
}

.seller {
	display: flex;
	align-items: center;
	gap: 8rpx;
	min-width: 0;
}

.seller-avatar {
	width: 36rpx;
	height: 36rpx;
	border-radius: 50%;
	background: #f2f3f5;
	flex-shrink: 0;
}

.seller-name {
	font-size: 24rpx;
	color: #666;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.item-time {
	font-size: 22rpx;
	color: #999;
	flex-shrink: 0;
}

.loadmore-text {
	margin-bottom: 140rpx;
	text-align: center;
	font-size: 24rpx;
	color: #999;
	padding: 20rpx 0;
}

</style>
