<template>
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
		<view v-if="userStore.token" class="bg-actions">
			<view class="bg-action-btn" :class="{ 'bg-action-disabled': backgroundUploading }" @click="handleChooseBackground">
				<text>{{ backgroundUploading ? '处理中...' : '更换背景' }}</text>
			</view>
			<view v-if="hasBackground" class="bg-action-btn" :class="{ 'bg-action-disabled': backgroundUploading }" @click="handleClearBackground">
				<text>恢复默认</text>
			</view>
		</view>
		<!-- 基本信息 -->
		<view v-if="userStore.userInfo" class="user-info">
			<t-avatar class="user-avatar" size="88rpx" shape="circle"
				custom-style="--td-avatar-bg-color: #f2f3f5; --td-avatar-content-color: #8c8c8c;"
				:image="avatarLoadFailed ? '' : avatarImage" @error="handleAvatarError">
				U
			</t-avatar>
			<view class="right-wrap">
				<view class="nickname-row">
					<view class="nickname" :style="{ color: utils.getUserAuthColor(userStore.userInfo) }">{{ userStore.userInfo.nickname }}</view>
					<t-icon
						v-if="utils.getUserAuthColor(userStore.userInfo)"
						:name="utils.userAuthIconName"
						:color="utils.getUserAuthColor(userStore.userInfo)"
						size="24rpx"
					/>
					<view
						v-if="userLevel"
						class="level-badge"
						:style="{ color: userLevel.color, borderColor: userLevel.color }"
					>
						Lv{{ userLevel.level }} {{ userLevel.name }}
					</view>
				</view>
				<view class="id">ID:{{ userStore.userInfo.sn }}</view>
				<view class="intro">{{ userStore.userInfo.introduction || '这人很懒，没有留下什么...' }}</view>
			</view>
			<view class="profile-action">
				<t-button theme="primary" size="small" @click="jumpEditProfile">编辑资料</t-button>
			</view>
		</view>
		<view v-else style="padding: 30rpx">
			<t-button @click="utils.doLogin()" theme="primary" block>登录</t-button>
		</view>
		<!-- 统计区块 -->
		<view class="count-wrap">
			<view class="count-item count-link" hover-class="count-item-hover" @click="openFollowList('following')">
				<view class="num">{{ userStore.userInfo?.follow_count || 0 }}</view>
				<view class="desc">关注</view>
			</view>
			<view class="count-item count-link" hover-class="count-item-hover" @click="openFollowList('fans')">
				<view class="num">{{ userStore.userInfo?.fans_count || 0 }}</view>
				<view class="desc">粉丝</view>
			</view>
			<view class="count-item">
				<view class="num">{{ Number(userStore.userInfo?.post_thumb_count || 0) + Number(userStore.userInfo?.post_collect_count || 0) }}</view>
				<view class="desc">获赞与收藏</view>
			</view>
		</view>
		<!-- 主要内容块 -->
		<q-my-published v-if="userStore.token && userStore.userInfo" />
		<view v-if="userStore.token && userStore.userInfo" class="content-wrap">
			<!-- tabs -->
			<t-tabs v-model:value="tabIndex" @change="handleTabChange" swipeable>
				<block v-for="(item, index) in tabList" :key="index">
					<t-tab-panel :label="item.title" :value="index">
						<view class="content" :class="{ dynamics: index === 0 }">
							<q-profile-post-list v-if="index === 0" @retry="loadTabData(0)" :postList="item.postList"
								:loadStatus="item.status || 'nomore'"></q-profile-post-list>
							<q-action-list v-else-if="index === 1" :list="item.postList"
								:loadStatus="item.status || 'nomore'" actionType="点赞"></q-action-list>
							<q-action-list v-else-if="index === 2" :list="item.postList"
								:loadStatus="item.status || 'nomore'" actionType="收藏"></q-action-list>
						</view>
					</t-tab-panel>
				</block>
			</t-tabs>
		</view>
	</view>
	<q-tabbar :selected="4"></q-tabbar>
</template>

<script setup>
import { onShow, onReachBottom, onPullDownRefresh } from '@dcloudio/uni-app';
import { computed, ref, watch } from 'vue';
import { useUserStore } from '@/store/user';
import { baseAPI } from '@/api/index.js';
import utils from '@/utils/utils.js';
import { uploadImage } from '@/utils/upload.js';

// 页面公共变量
const userStore = useUserStore();
const tabIndex = ref(0);
const avatarLoadFailed = ref(false);
const avatarImage = computed(() => utils.getAvatarPath(userStore.userInfo?.avatar));
const userLevel = computed(() => userStore.userInfo?.level_growth?.level || null);
const backgroundUploading = ref(false);
const backgroundLoadFailed = ref(false);
const hasBackground = computed(() => Boolean(userStore.userInfo?.background_image));
const backgroundImage = computed(() => {
	const raw = userStore.userInfo?.background_image;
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

watch(() => userStore.userInfo?.background_image, () => {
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

// 页面生命周期
watch(() => userStore.userInfo?.id, (id) => {
	for (const tab of tabList.value) {
		tab.postList = [];
		tab.page = 1;
		tab.status = '';
		tab.request = null;
	}
	tabIndex.value = 0;
	if (id) loadTabData(0);
}, { immediate: true });

onShow(() => {
	if (userStore.userInfo) {
		getUserInfo();
	}
});

// 下拉刷新
onPullDownRefresh(() => {
	loadTabData(tabIndex.value, true).finally(() => uni.stopPullDownRefresh());
});

onReachBottom(() => {
	if (tabList.value[tabIndex.value].status === 'more') loadTabData(tabIndex.value);
});

// 页面公共函数
function handleAvatarError() {
	avatarLoadFailed.value = true;
}

function handleBackgroundError() {
	backgroundLoadFailed.value = true;
}

function chooseBackgroundFile() {
	return new Promise((resolve, reject) => {
		uni.chooseImage({
			count: 1,
			sizeType: ['compressed'],
			sourceType: ['album', 'camera'],
			success: resolve,
			fail: reject
		});
	});
}

async function saveBackground(value, successMessage) {
	backgroundUploading.value = true;
	try {
		const res = await baseAPI.post('user/updateProfile', {
			field: 'background_image',
			value
		});
		if (res.code !== 200 || !res.result) {
			uni.showToast({
				title: res.message || '背景图保存失败',
				icon: 'none'
			});
			return;
		}
		userStore.setUserInfo(res.result);
		backgroundLoadFailed.value = false;
		uni.showToast({
			title: successMessage,
			icon: 'none'
		});
	} finally {
		backgroundUploading.value = false;
	}
}

async function handleChooseBackground() {
	if (backgroundUploading.value) {
		return;
	}
	if (!userStore.token) {
		utils.doLogin();
		return;
	}

	let file;
	try {
		const chooseRes = await chooseBackgroundFile();
		file = chooseRes.tempFiles?.[0];
	} catch (error) {
		if (!/cancel/i.test(error?.errMsg || '')) {
			uni.showToast({
				title: '选择图片失败',
				icon: 'none'
			});
		}
		return;
	}
	if (!file) {
		return;
	}
	if (file.size && file.size > 10 * 1024 * 1024) {
		uni.showToast({
			title: '图片大小不能超过10MB',
			icon: 'none'
		});
		return;
	}

	backgroundUploading.value = true;
	uni.showLoading({
		title: '上传中...',
		mask: true
	});
	try {
		const key = await uploadImage(file);
		await saveBackground(key, '背景图已更新');
	} catch (error) {
		// uploadImage 内部已经提示上传失败原因
	} finally {
		backgroundUploading.value = false;
		uni.hideLoading();
	}
}

function handleClearBackground() {
	if (backgroundUploading.value || !hasBackground.value) {
		return;
	}
	uni.showModal({
		title: '恢复默认背景',
		content: '确定要移除当前背景图片吗？',
		success: async (result) => {
			if (!result.confirm) {
				return;
			}
			uni.showLoading({
				title: '保存中...',
				mask: true
			});
			try {
				await saveBackground('', '已恢复默认背景');
			} catch (error) {
				// 接口失败时 request 工具已统一提示
			} finally {
				uni.hideLoading();
			}
		}
	});
}

function handleTabChange({ value: index }) {
	tabIndex.value = index;
	if (!tabList.value[index].status) loadTabData(index);
}

async function loadTabData(index, refresh = false) {
	const tab = tabList.value[index];
	if (!userStore.userInfo || (!refresh && ['loading', 'nomore'].includes(tab.status))) return;
	const url = ['post/currentUser', 'post/likes', 'post/favorites'][index];
	const page = refresh ? 1 : tab.page;
	// 刷新或切换账号后，丢弃旧请求，避免把上一批动态追加回来。
	const request = Symbol();
	tab.request = request;
	tab.status = 'loading';
	try {
		const res = await baseAPI.get(url, { page });
		if (tab.request !== request) return;
		if (res.code !== 200) {
			tab.status = 'error';
			return;
		}
		tab.postList = page === 1 ? res.result.list : tab.postList.concat(res.result.list);
		tab.page = page + 1;
		tab.status = res.result.hasMore ? 'more' : 'nomore';
	} catch {
		if (tab.request === request) tab.status = 'error';
	}
}

function getUserInfo() {
	baseAPI.get('user/getInfo').then((res) => {
		if (res.code == 200) {
			userStore.setUserInfo(res.result);
		}
	});
}

function jumpEditProfile() {
	uni.navigateTo({
		url: '/pages/user/profile-edit'
	});
}

function openFollowList(type) {
	const userId = userStore.userInfo?.id;
	if (!userStore.token || !userId) {
		utils.doLogin();
		return;
	}
	uni.navigateTo({
		url: `/pages/user/follow-list?user_id=${encodeURIComponent(userId)}&type=${type}`
	});
}

</script>

<style lang="scss" scoped>
@import '../user/profile-header';

.bg-actions {
	position: absolute;
	top: calc(var(--status-bar-height) + 24rpx);
	left: 24rpx;
	display: flex;
	gap: 12rpx;
	z-index: 20;
}

.bg-action-btn {
	padding: 6rpx 16rpx;
	border-radius: 999rpx;
	background: rgba(0, 0, 0, 0.42);
	color: #fff;
	font-size: 22rpx;
	line-height: 36rpx;
}

.bg-action-disabled {
	opacity: 0.6;
}

.content-wrap {
	border-radius: 30rpx 30rpx 0 0;
	overflow: hidden;

	.content {
		min-height: 60vh;
		padding: 20rpx;
		&.dynamics { padding: 0; }
	}
}

</style>
