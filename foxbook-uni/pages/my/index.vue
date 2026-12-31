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
	<view class="page-content">
		<view v-if="userStore.token" class="bg-actions">
			<view class="bg-action-btn" :class="{ 'bg-action-disabled': backgroundUploading }" @click="handleChooseBackground">
				<text>{{ backgroundUploading ? '处理中...' : '更换背景' }}</text>
			</view>
			<view v-if="hasBackground" class="bg-action-btn" :class="{ 'bg-action-disabled': backgroundUploading }" @click="handleClearBackground">
				<text>恢复默认</text>
			</view>
		</view>
		<!-- 基本信息 -->
		<view v-if="userStore.userInfo" class="user-info" :class="{ 'user-info-on-bg': backgroundImage }">
			<t-avatar class="user-avatar" size="120rpx" shape="circle"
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
						size="28rpx"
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
			<t-icon @click="jumpEditProfile" name="view-list" size="22px" />
		</view>
		<view v-else style="padding: 30rpx">
			<t-button @click="utils.doLogin()" theme="primary" block>登录</t-button>
		</view>
		<!-- 统计区块 -->
		<view class="count-wrap">
			<view class="count-item">
				<view class="num">{{ userStore.userInfo?.follow_count || 0 }}</view>
				<view class="desc">关注</view>
			</view>
			<view class="count-item">
				<view class="num">{{ userStore.userInfo?.fans_count || 0 }}</view>
				<view class="desc">粉丝</view>
			</view>
			<view class="count-item">
				<view class="num">{{ userStore.userInfo?.post_thumb_count || 0 + userStore.userInfo?.post_collect_count
					|| 0 }}</view>
				<view class="desc">获赞与收藏</view>
			</view>
		</view>
		<!-- 主要内容块 -->
		<q-my-published v-if="userStore.token && userStore.userInfo" />
		<view class="content-wrap">
			<!-- tabs -->
			<t-tabs v-model:value="tabIndex" @change="handleTabChange" swipeable>
				<block v-for="(item, index) in tabList" :key="index">
					<t-tab-panel :label="item.title" :value="index">
						<view class="content">
							<q-profile-post-list v-if="index === 0" :postList="item.postList"
								:loadStatus="loadStatus"></q-profile-post-list>
							<q-action-list v-else-if="index === 1" :list="item.postList"
								:loadStatus="loadStatus" actionType="点赞"></q-action-list>
							<q-action-list v-else-if="index === 2" :list="item.postList"
								:loadStatus="loadStatus" actionType="收藏"></q-action-list>
						</view>
					</t-tab-panel>
				</block>
			</t-tabs>
		</view>
	</view>
	<q-tabbar :selected="4"></q-tabbar>
</template>

<script setup>
import { onLoad, onShow, onReachBottom, onPullDownRefresh } from '@dcloudio/uni-app';
import { computed, ref, watch } from 'vue';
import { useUserStore } from '@/store/user';
import { baseAPI } from '@/api/index.js';
import utils from '@/utils/utils.js';
import { uploadImage } from '@/utils/upload.js';

// 页面公共变量
const userStore = useUserStore();
const tabIndex = ref(0);
const loadStatus = ref('loading');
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
onLoad(() => {
	if (userStore.userInfo) {
		loadTabData(0);
	}
});

onShow(() => {
	if (userStore.userInfo) {
		getUserInfo();
	}
});

// 下拉刷新
onPullDownRefresh(() => {
	// 仅刷新当前标签页数据
	const currentTab = tabList.value[tabIndex.value];
	currentTab.page = 1;
	currentTab.postList = [];
	loadTabData(tabIndex.value);
});

// 触底加载更多
onReachBottom(() => {
	const currentTab = tabList.value[tabIndex.value];
	currentTab.page++;
	loadTabData(tabIndex.value);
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
	const currentTab = tabList.value[index];
	
	// 如果当前标签页没有数据，则加载数据
	if (currentTab.postList.length === 0) {
		loadTabData(index);
	}
}

// 统一加载数据函数
function loadTabData(index) {
	loadStatus.value = 'loading';
	
	let url = '';
	switch (index) {
		case 0:
			url = 'post/currentUser';
			break;
		case 1:
			url = 'post/likes';
			break;
		case 2:
			url = 'post/favorites';
			break;
	}
	
	if (!url) return;

	const currentTab = tabList.value[index];
	
	baseAPI.get(url, {
		page: currentTab.page
	}).then((res) => {
		if (res.code === 200) {
			if (currentTab.page === 1) {
				currentTab.postList = res.result.list;
			} else {
				currentTab.postList = currentTab.postList.concat(res.result.list);
			}
			loadStatus.value = res.result.hasMore ? 'more' : 'nomore';
		}
		// 停止下拉刷新动画
		uni.stopPullDownRefresh();
	}).catch(() => {
		uni.stopPullDownRefresh();
		loadStatus.value = 'nomore';
	});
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

</script>

<style lang="scss" scoped>
.head-bg {
	width: 100%;
	height: 500rpx;
	position: absolute;
	overflow: hidden;
	background-image: linear-gradient(rgba($-color-theme, 0.5), #f5f5f5);
	z-index: 1;

	&.head-bg-custom {
		background-image: none;
		background-color: #e9edf2;
	}
}

.head-bg-image {
	width: 100%;
	height: 100%;
	display: block;
}

.head-bg-mask {
	position: absolute;
	left: 0;
	top: 0;
	right: 0;
	bottom: 0;
	background: linear-gradient(180deg, rgba(0, 0, 0, 0.15) 0%, rgba(255, 255, 255, 0.12) 36%, rgba(245, 245, 245, 0.88) 76%, #f5f5f5 100%);
}

.page-content {
	position: relative;
	z-index: 10;
	padding-top: calc(var(--status-bar-height) + 120rpx);
}

.bg-actions {
	position: absolute;
	top: calc(var(--status-bar-height) + 24rpx);
	right: $base-spacing;
	display: flex;
	gap: 12rpx;
	z-index: 20;
}

.bg-action-btn {
	padding: 8rpx 22rpx;
	border-radius: 999rpx;
	background: rgba(0, 0, 0, 0.42);
	color: #fff;
	font-size: 24rpx;
	line-height: 36rpx;
}

.bg-action-disabled {
	opacity: 0.6;
}

.user-info {
	padding: $base-spacing;
	display: flex;
	align-items: center;

	.right-wrap {
		flex: 1;
		margin-left: 20rpx;

		.nickname {
			font-weight: 600;
		}

		.nickname-row {
			display: flex;
			align-items: center;
			gap: 6rpx;
			margin-bottom: 5rpx;
		}

		.id {
			font-size: 20rpx;
			color: #616161;
		}

		.intro {
			margin-top: 8rpx;
			font-size: 24rpx;
			color: #616161;
			line-height: 1.4;
			word-break: break-word;
		}
	}
}

.user-info-on-bg {
	margin: 0 $base-spacing;
	padding: 24rpx;
	border-radius: $base-radius;
	background: rgba(255, 255, 255, 0.78);
}

.user-avatar {
	flex-shrink: 0;
}

.level-badge {
	padding: 2rpx 10rpx;
	border: 1rpx solid;
	border-radius: 999rpx;
	font-size: 18rpx;
	font-weight: 600;
}

.count-wrap {
	margin-top: 100rpx;
	display: flex;
	align-items: center;
	// background-color: #fff;
	border-radius: $base-radius;
	padding: $base-spacing;
	margin: $base-spacing;

	.count-item {
		flex: 1;
		text-align: center;

		.num {
			font-weight: 600;
		}

		.desc {
			font-size: 24rpx;
			color: #616161;
		}
	}
}

.content-wrap {
	border-radius: 30rpx 30rpx 0 0;
	overflow: hidden;

	.content {
		min-height: 60vh;
		padding: 20rpx;
	}
}

</style>
