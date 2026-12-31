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
					<t-icon name="search" size="40rpx" color="#999" />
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
					<q-post-list :postList="item.postList" :loadStatus="loadStatus" @postClick="goToPostDetail"></q-post-list>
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
const loadStatus = ref('more');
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
	categoryList.value[tabIndex.value].page++;
	getPostList();
});

onPullDownRefresh(() => {
	getCategory();
	uni.stopPullDownRefresh();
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
	if (categoryList.value[index].postList.length === 0) {
		getPostList();
	}
}

function getCategory() {
	baseAPI.get('category/getList').then((res) => {
		if (res.code === 200) {
			categoryList.value = [
				{
					id: '',
					name: '推荐',
					postList: [],
					page: 1
				},
				...res.result
					.filter((item) => !HOME_EXCLUDED_CATEGORY_NAMES.includes(String(item.name || '').trim()))
					.map((item) => ({
						...item,
						postList: [],
						page: 1
					}))
			];

			getPostList();
		}
	});
}

function getPostList() {
	const category = categoryList.value[tabIndex.value];
	loadStatus.value = 'loading';

	baseAPI
		.post('post/getListByPage', {
			page: categoryList.value[tabIndex.value].page || 1,
			queryForm: {
				category_id: category?.id || ''
			}
		})
		.then((res) => {
			if (res.code === 200) {
				categoryList.value[tabIndex.value].postList = categoryList.value[tabIndex.value].postList.concat(res.result.list);
				loadStatus.value = res.result.hasMore ? 'more' : 'nomore';
			}
		});
}

function goToPostDetail(postId) {
	uni.navigateTo({
		url: `/pages/post/detail?id=${postId}`
	});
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
	background: #f5f5f5;
}

.page-body {
	padding: 20rpx;
}

.search-entry {
	box-sizing: border-box;
	display: flex;
	align-items: center;
	height: 64rpx;
	padding: 0 20rpx;
	border-radius: 999rpx;
	background: #f5f5f5;
}

.search-entry--active {
	opacity: 0.75;
}

.search-entry__placeholder {
	margin-left: 12rpx;
	color: #999;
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
	margin-bottom: 20rpx;
}

:deep(.t-tabs__item) {
	padding: 0 20rpx !important;

	&:last-child {
		padding-left: 0 !important;
	}
}

</style>
