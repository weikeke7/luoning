<template>
	<view class="navbar">
		<t-navbar title="个人中心" :z-index="20" left-arrow safe-area-inset-top fixed />
	</view>
	<view class="head-bg" :class="{ 'head-bg-custom': backgroundImage }">
		<image
			v-if="backgroundImage"
			class="head-bg-image"
			:src="backgroundImage"
			mode="aspectFill"
			@error="handleBackgroundError"
		/>
		<view v-if="backgroundImage" class="head-bg-mask"></view>
	</view>
	<view class="page-content" :class="{ 'has-cover': backgroundImage }">
		<!-- 基本信息 -->
		<view v-if="userInfo" class="user-info">
			<t-avatar
				class="user-avatar"
				size="88rpx"
				shape="circle"
				custom-style="--td-avatar-bg-color: #f2f3f5; --td-avatar-content-color: #8c8c8c;"
				:image="avatarLoadFailed ? '' : avatarImage"
				@error="handleAvatarError"
			>
				U
			</t-avatar>
			<view class="right-wrap">
				<view class="nickname-row">
					<view class="nickname" :style="{ color: utils.getUserAuthColor(userInfo) }">{{ userInfo.nickname || '未知用户' }}</view>
					<t-icon
						v-if="utils.getUserAuthColor(userInfo)"
						:name="utils.userAuthIconName"
						:color="utils.getUserAuthColor(userInfo)"
						size="24rpx"
					/>
					<view
						v-if="userInfo.level_growth && userInfo.level_growth.level"
						class="level-badge"
						:style="{
							color: userInfo.level_growth.level.color,
							borderColor: userInfo.level_growth.level.color
						}"
					>
						Lv{{ userInfo.level_growth.level.level }} {{ userInfo.level_growth.level.name }}
					</view>
				</view>
				<view class="id">ID:{{ userInfo.sn || '---' }}</view>
				<view class="intro">{{ userInfo.introduction || '这人很懒，没有留下什么...' }}</view>
			</view>
			<!-- 关注按钮 -->
			<view v-if="!isOwnProfile" class="profile-action">
				<t-button :theme="isFollowing || isMutualFollowing ? 'default' : 'primary'" size="small" :loading="followSubmitting" :disabled="followSubmitting" :class="{ followed: isFollowing || isMutualFollowing }" @click="toggleFollow">
					{{ getMutualFollowText() }}
				</t-button>
			</view>
		</view>

		<!-- 统计区块 -->
		<view class="count-wrap">
			<view
				class="count-item"
				:class="{ 'count-link': isOwnProfile }"
				:hover-class="isOwnProfile ? 'count-item-hover' : 'none'"
				@click="openFollowList('following')"
			>
				<view class="num">{{ userInfo?.follow_count || 0 }}</view>
				<view class="desc">关注</view>
			</view>
			<view
				class="count-item"
				:class="{ 'count-link': isOwnProfile }"
				:hover-class="isOwnProfile ? 'count-item-hover' : 'none'"
				@click="openFollowList('fans')"
			>
				<view class="num">{{ userInfo?.fans_count || 0 }}</view>
				<view class="desc">粉丝</view>
			</view>
			<view class="count-item">
				<view class="num">{{ userInfo?.post_count || 0 }}</view>
				<view class="desc">帖子</view>
			</view>
		</view>

		<q-my-published v-if="isOwnProfile" />
		<!-- 主要内容块 -->
		<view class="content-wrap">
			<!-- tabs -->
			<t-tabs v-model:value="tabIndex" @change="handleTabChange" swipeable>
				<block v-for="(item, index) in visibleTabs" :key="item.title">
					<t-tab-panel :label="item.title" :value="index">
						<view class="content" :class="{ dynamics: index === 0 }">
							<q-profile-post-list v-if="index === 0" :postList="item.postList" :loadStatus="item.status || 'loading'" @retry="getPostsByUserId" />
							<q-action-list v-else :list="item.postList" :loadStatus="loadStatus" :actionType="item.title" />
						</view>
					</t-tab-panel>
				</block>
			</t-tabs>
		</view>
	</view>
</template>

<script setup>
import { onLoad, onShow, onReachBottom } from '@dcloudio/uni-app';
import { computed, ref, watch } from 'vue';
import { baseAPI } from '@/api/index.js';
import { useUserStore } from '@/store/user.js';
import utils from '@/utils/utils.js';

const userStore = useUserStore();

const userInfo = ref(null);
const loadStatus = ref('loading');
const isFollowing = ref(false);
const isMutualFollowing = ref(false);
const followSubmitting = ref(false);
const currentUserId = ref(null);
const isOwnProfile = computed(() => Boolean(
	userStore.token && userStore.userInfo?.id && currentUserId.value &&
	String(userStore.userInfo.id) === String(currentUserId.value)
));
const tabIndex = ref(0);
const avatarLoadFailed = ref(false);
const backgroundLoadFailed = ref(false);
const avatarImage = computed(() => utils.getAvatarPath(userInfo.value?.avatar));
const backgroundImage = computed(() => {
	const raw = userInfo.value?.background_image;
	if (!raw || backgroundLoadFailed.value) {
		return '';
	}
	const url = utils.imgPath(raw, false);
	if (!url) {
		return '';
	}
	return url.includes('?') ? url : `${url}?x-oss-process=image/resize,w_1000,m_lfit`;
});

// 头像地址变化时重新尝试加载图片，失败后使用 TDesign 原生字符头像。
watch(avatarImage, () => {
	avatarLoadFailed.value = false;
});

watch(() => userInfo.value?.background_image, () => {
	backgroundLoadFailed.value = false;
});

const tabList = ref([
	{
		title: '动态',
		page: 1,
		postList: []
	},
	{
		title: '点赞',
		page: 1,
		postList: []
	},
	{
		title: '收藏',
		page: 1,
		postList: []
	}
]);
const visibleTabs = computed(() => isOwnProfile.value ? tabList.value : tabList.value.slice(0, 1));

// 登录身份变化后清空私有列表，避免退出或切换账号时残留上一账号的数据。
watch(isOwnProfile, () => {
	tabIndex.value = 0;
	for (const tab of tabList.value.slice(1)) {
		tab.page = 1;
		tab.postList = [];
	}
});

onLoad((options) => {
	if (options.id) {
		currentUserId.value = options.id;
		getUserInfo();
		if (userStore.userInfo && String(userStore.userInfo.id) !== String(options.id)) {
			checkFollowStatus();
		}
		// 默认加载动态
		getPostsByUserId();
	} else {
		// 如果没有传递id参数，显示错误提示
		uni.showToast({
			title: '用户ID参数缺失',
			icon: 'none'
		});
		setTimeout(() => {
			uni.navigateBack();
		}, 1500);
	}
});

onShow(() => {
	// 页面显示时刷新关注状态
	if (currentUserId.value && userStore.userInfo && String(userStore.userInfo.id) !== String(currentUserId.value)) {
		checkFollowStatus();
	}
});

onReachBottom(() => {
	if (tabIndex.value === 0 && tabList.value[0].status === 'more') getPostsByUserId();
});

// 获取用户信息
async function getUserInfo() {
	try {
		const res = await baseAPI.get('/user/getUserById', {
			user_id: currentUserId.value
		});
		if (res.code === 200) {
			userInfo.value = res.result;
		}
	} catch (error) {
		console.error('获取用户信息失败:', error);
		uni.showToast({
			title: '获取用户信息失败',
			icon: 'none'
		});
	}
}

// 页面公共函数
function handleAvatarError() {
	avatarLoadFailed.value = true;
}

function handleBackgroundError() {
	backgroundLoadFailed.value = true;
}

function handleTabChange({ value: index }) {
	if (index !== 0 && !isOwnProfile.value) return;
	tabIndex.value = index;

	const length = tabList.value[index].postList.length;

	if (index === 0 && length === 0) {
		getPostsByUserId();
	}

	if (index === 1 && length === 0) {
		getLikesByUserId();
	}

	if (index === 2 && length === 0) {
		getFavoritesByUserId();
	}
}

async function getPostsByUserId() {
	const tab = tabList.value[0];
	if (['loading', 'nomore'].includes(tab.status)) return;
	tab.status = 'loading';
	try {
		const res = await baseAPI.post('post/getListByPage', {
			page: tab.page, queryForm: { user_id: currentUserId.value }
		});
		if (res.code !== 200) {
			tab.status = 'error';
			return;
		}
		tab.postList.push(...res.result.list);
		tab.page++;
		tab.status = res.result.hasMore ? 'more' : 'nomore';
	} catch {
		tab.status = 'error';
	}
}

function getFavoritesByUserId() {
	if (!isOwnProfile.value) return;
	loadStatus.value = 'loading';
	// 调用新的后端接口，通过用户ID获取收藏列表
	baseAPI
		.get('post/favoritesByUserId', {
			user_id: currentUserId.value
		})
		.then((res) => {
			if (isOwnProfile.value && res.code == 200) {
				tabList.value[2].postList.push(...res.result.list);
			}
			loadStatus.value = 'finished';
		})
		.catch((error) => {
			console.error('获取收藏列表失败:', error);
			loadStatus.value = 'finished';
		});
}

function getLikesByUserId() {
	if (!isOwnProfile.value) return;
	loadStatus.value = 'loading';
	// 调用新的后端接口，通过用户ID获取点赞列表
	baseAPI
		.get('post/likesByUserId', {
			user_id: currentUserId.value
		})
		.then((res) => {
			if (isOwnProfile.value && res.code == 200) {
				tabList.value[1].postList.push(...res.result.list);
			}
			loadStatus.value = 'finished';
		})
		.catch((error) => {
			console.error('获取点赞列表失败:', error);
			loadStatus.value = 'finished';
		});
}

// 检查关注状态
async function checkFollowStatus() {
	try {
		const res = await baseAPI.get('user/checkFollowStatus', {
			follow_user_id: currentUserId.value
		});
		if (res.code === 200) {
			isFollowing.value = res.result.is_following;
			isMutualFollowing.value = res.result.is_mutual_following;
		}
	} catch (error) {
		console.error('检查关注状态失败:', error);
	}
}

async function refreshOwnUserInfo() {
	try {
		const res = await baseAPI.get('user/getInfo');
		if (res.code === 200 && res.result) {
			userStore.setUserInfo(res.result);
		}
	} catch (error) {
		console.error('刷新我的关注数失败:', error);
	}
}

function openFollowList(type) {
	// 其他用户的关注数和粉丝数只展示，不提供关系列表入口。
	if (!isOwnProfile.value || !currentUserId.value) return;
	uni.navigateTo({
		url: `/pages/user/follow-list?user_id=${encodeURIComponent(currentUserId.value)}&type=${type}`
	});
}

// 关注/取消关注
async function toggleFollow() {
	if (followSubmitting.value) return;
	if (!userStore.token || !userStore.userInfo) {
		utils.doLogin();
		return;
	}

	const wasFollowing = isFollowing.value;
	const action = wasFollowing ? 'unfollow' : 'follow';
	followSubmitting.value = true;
	try {
		const res = await baseAPI.post(`user/${action}`, {
			follow_user_id: currentUserId.value
		});
		if (res.code === 200) {
			isFollowing.value = !wasFollowing;
			// 同时刷新对方粉丝数、双向关注状态和自己的关注数。
			await Promise.all([checkFollowStatus(), getUserInfo(), refreshOwnUserInfo()]);
			uni.showToast({
				title: wasFollowing ? '取消关注成功' : '关注成功',
				icon: 'none'
			});
		}
	} catch (error) {
		console.error('关注操作失败:', error);
		uni.showToast({
			title: '操作失败',
			icon: 'none'
		});
	} finally {
		followSubmitting.value = false;
	}
}

// 获取关注按钮文本
function getMutualFollowText() {
	if (isMutualFollowing.value) {
		return '互相关注';
	} else if (isFollowing.value) {
		return '已关注';
	} else {
		return '关注';
	}
}
</script>

<style lang="scss" scoped>
@import './profile-header';

.navbar{
	--td-navbar-bg-color:transparent;
}

.followed {
	background-color: #f0f0f0 !important;
	color: #666 !important;
}

.content-wrap {
	border-radius: 30rpx 30rpx 0 0;
	overflow: hidden;

	.content {
		min-height: 60vh;
		padding: 20rpx;
		background-color: var(--fox-page-bg);
		&.dynamics { padding: 0; }
	}
}
</style>
