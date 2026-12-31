<template>
	<q-splash-screen ref="splashRef"></q-splash-screen>
	<view class="page">
		<t-navbar fixed placeholder safe-area-inset-top custom-style="background-color: #fff;">
			<template #left>
				<navigator
					class="search-entry"
					:style="{ width: searchWidth }"
					url="/pages/search/index"
					open-type="navigate"
					hover-class="search-entry--active"
					aria-role="button"
					aria-label="打开搜索页面"
				>
					<t-icon name="search" size="34rpx" color="#718580" />
					<text class="search-entry__placeholder">搜索用户、帖子、话题</text>
				</navigator>
			</template>
		</t-navbar>
		<view class="page-body">
		<q-site-announcement></q-site-announcement>
		<t-swiper
			v-if="swiperList.length"
			:list="swiperImages"
			autoplay
			:current="swiperIdenx"
			:navigation="false"
			height="260rpx"
			@click="handleSwiperClick"
			@change="handleSwiperChange"
		/>
		<t-tabs v-model:value="tabIndex" :space-evenly="false" swipeable @change="handleTabChange">
			<block v-for="(item, index) in categoryList" :key="item.id || index">
				<t-tab-panel :label="item.name" :value="index">
					<QNoteFeed :posts="item.postList" :status="item.status" @retry="getPostList(item)" />
				</t-tab-panel>
			</block>
		</t-tabs>
		</view>
	</view>
	<q-tabbar :selected="0"></q-tabbar>
</template>

<script setup>
import { onLoad, onShow, onReachBottom, onPullDownRefresh } from '@dcloudio/uni-app';
import { computed, ref } from 'vue';
import QNoteFeed from '@/components/q-note-feed/q-note-feed.vue';
import { baseAPI } from '@/api/index.js';
import { useSiteStore } from '@/store/site';

const swiperList = ref([]);
const swiperImages = computed(() => swiperList.value.map((item) => item.cover_img));
const siteStore = useSiteStore();
const splashRef = ref();

const swiperIdenx = ref(0);
const tabIndex = ref(0);
const categoryList = ref([]);
// 首页只展示社区内容分类，招聘和二手在“分类”页有独立入口
const HOME_EXCLUDED_CATEGORY_NAMES = ['求职招聘', '二手闲置'];
let categoryRequest = 0;
const menuButtonLeft = ref(0);
const navHorizontalPadding = 24;
const searchWidth = computed(() => {
	if (!menuButtonLeft.value) {
		return 'calc(100vw - 140rpx)';
	}

	return `${Math.max(menuButtonLeft.value - navHorizontalPadding, 120)}px`;
});

onLoad(() => {
  siteStore.loadSiteConfig();
  siteStore.applyNavigationTitle('首页');
	initNavLayout();
	getCategory();
	getLink();
});

onShow(() => {
	splashRef.value?.maybeShow();
});

onReachBottom(() => {
	const category = categoryList.value[tabIndex.value];
	if (category?.status === 'more') getPostList(category);
});

onPullDownRefresh(() => {
	getCategory().finally(() => uni.stopPullDownRefresh());
});

function handleSwiperClick({ index }) {
	const item = swiperList.value[index];
	if (!item) {
		return;
	}

	//跳转页面
	if (item.type == 1) {
		uni.navigateTo({
			url: item.url
		});
	}

	//跳转外部小程序
	if (item.type == 2) {
		uni.navigateToMiniProgram({
			appId: item.app_id,
			path: item.url
		});
	}

	//跳转页面
	if (item.type == 3) {
		uni.navigateTo({
			url: `/pages/webview?url=${item.url}&title=${item.title}`
		});
	}
}

function handleSwiperChange({ current }) {
	swiperIdenx.value = current;
}

function handleTabChange({ value: index }) {
	tabIndex.value = index;
	const category = categoryList.value[index];
	if (category && !category.postList.length) getPostList(category);
}

async function getCategory() {
	const request = ++categoryRequest;
	try {
		const res = await baseAPI.get('category/getList');
		if (request !== categoryRequest || res.code !== 200) return;
		const activeId = categoryList.value[tabIndex.value]?.id;
		const visible = res.result.filter(item => !HOME_EXCLUDED_CATEGORY_NAMES.includes(String(item.name || '').trim()));
		categoryList.value = [{ id: '', name: '推荐' }, ...visible].map(item => ({
			...item, postList: [], page: 1, status: 'more'
		}));
		tabIndex.value = Math.max(0, categoryList.value.findIndex(item => item.id === activeId));
		await getPostList(categoryList.value[tabIndex.value]);
	} catch {
		uni.showToast({ title: '分类加载失败，请下拉刷新', icon: 'none' });
	}
}

async function getPostList(category) {
	if (!category || category.status === 'loading' || category.status === 'nomore') return;
	// 只写回发起请求的分类，切换标签、下拉刷新都不会串页。
	category.status = 'loading';
	try {
		const res = await baseAPI.post('post/getListByPage', {
			page: category.page, queryForm: { category_id: category.id }
		});
		if (res.code !== 200) {
			category.status = 'error';
			return;
		}
		const seen = new Set(category.postList.map(post => post.id));
		category.postList.push(...res.result.list.filter(post => !seen.has(post.id)));
		category.page++;
		category.status = res.result.hasMore ? 'more' : 'nomore';
	} catch {
		category.status = 'error';
	}
}

function getLink() {
	baseAPI.get('link/getList').then((res) => {
		if (res.code == 200) {
			swiperList.value = res.result;
		}
	});
}

function initNavLayout() {
	try {
		if (typeof uni.getMenuButtonBoundingClientRect !== 'function') {
			return;
		}

		const menuButton = uni.getMenuButtonBoundingClientRect();
		menuButtonLeft.value = menuButton.left || 0;
	} catch (error) {
		menuButtonLeft.value = 0;
	}
}
</script>

<style lang="scss" scoped>
.page {
	min-height: 100vh;
	background: var(--fox-page-bg);
}

.page-body {
	padding: 6rpx 12rpx 24rpx;
	--td-tab-item-color: #66666d;
	--td-tab-track-width: 40rpx;
	--td-tab-item-height: 86rpx;
	--td-tab-border-color: transparent;
}

.search-entry {
	box-sizing: border-box;
	display: flex;
	align-items: center;
	height: 64rpx;
	padding: 0 20rpx;
	border-radius: 999rpx;
	background: #f5f5f6;
}

.search-entry--active {
	opacity: 0.75;
}

.search-entry__placeholder {
	margin-left: 12rpx;
	color: #8b8b94;
	font-size: 28rpx;
	line-height: 40rpx;
}

:deep(.t-navbar__left) {
	padding: 0 12px;
	right: 12px;
}

:deep(.t-tabs) {
	--td-tab-nav-bg-color: transparent;
}

:deep(.t-tabs__wrapper) {
	background-color: transparent;
	margin-bottom: 12rpx;
}

:deep(.t-tabs__item) {
	padding: 0 20rpx !important;

	&:last-child {
		padding-left: 0 !important;
	}
}

</style>
