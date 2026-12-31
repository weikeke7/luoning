<template>
	<view class="follow-page">
		<view v-if="accessDenied" class="state-block">
			<text class="state-text">仅本人可查看关注和粉丝</text>
		</view>
		<view v-else-if="loadError" class="state-block">
			<text class="state-text">加载失败，请重试</text>
			<t-button size="small" theme="primary" variant="outline" @click="reload">重新加载</t-button>
		</view>
		<template v-else>
			<view v-if="users.length" class="user-list">
				<navigator
					v-for="item in users"
					:key="item.relation_id"
					:url="`/pages/user/profile?id=${encodeURIComponent(item.user.id)}`"
					class="user-row"
					hover-class="user-row-hover"
				>
					<t-avatar
						size="88rpx"
						shape="circle"
						custom-style="--td-avatar-bg-color: #f2f3f5; --td-avatar-content-color: #8c8c8c;"
						:image="utils.getAvatarPath(item.user.avatar)"
					>
						U
					</t-avatar>
					<view class="user-info">
						<view class="nickname-row">
							<text
								class="nickname"
								:style="{ color: utils.getUserAuthColor(item.user) }"
							>{{ item.user.nickname || '用户' }}</text>
							<t-icon
								v-if="utils.getUserAuthColor(item.user)"
								:name="utils.userAuthIconName"
								:color="utils.getUserAuthColor(item.user)"
								size="28rpx"
							/>
						</view>
						<view class="user-id">ID:{{ item.user.sn || '---' }}</view>
						<view class="user-intro">{{ item.user.introduction || '这人很懒，没有留下什么...' }}</view>
					</view>
					<t-icon name="chevron-right" size="36rpx" color="#c8c9cc" />
				</navigator>
				<q-loadmore :list="users" :status="loadStatus" />
			</view>
			<q-empty v-else-if="!loading" :description="emptyText" />
			<view v-else class="state-block">
				<text class="state-text">正在加载...</text>
			</view>
		</template>
	</view>
</template>

<script setup>
import { computed, ref } from 'vue';
import { onLoad, onShow, onReachBottom, onPullDownRefresh } from '@dcloudio/uni-app';
import { baseAPI } from '@/api/index.js';
import { useUserStore } from '@/store/user.js';
import utils from '@/utils/utils.js';

const userStore = useUserStore();
const userId = ref('');
const listType = ref('following');
const users = ref([]);
const page = ref(1);
const loadStatus = ref('more');
const loading = ref(false);
const loadError = ref(false);
const accessDenied = ref(false);
const emptyText = computed(() => listType.value === 'fans' ? '还没有粉丝' : '还没有关注任何人');

function isOwnList() {
	return Boolean(
		userStore.token && userStore.userInfo?.id && userId.value &&
		String(userStore.userInfo.id) === String(userId.value)
	);
}

onLoad((options) => {
	userId.value = options.user_id ? decodeURIComponent(options.user_id) : '';
	listType.value = options.type === 'fans' ? 'fans' : 'following';
	accessDenied.value = !isOwnList();
	uni.setNavigationBarTitle({
		title: listType.value === 'fans' ? '粉丝' : '关注'
	});
});

// 从个人主页取消关注后返回列表时也要以服务端最新关系为准。
onShow(() => {
	if (!userId.value) return;
	// 切换账号或退出登录后，不保留上一账号的关系列表。
	if (!isOwnList()) {
		accessDenied.value = true;
		loadError.value = false;
		users.value = [];
		return;
	}
	accessDenied.value = false;
	loadPage(true);
});

onPullDownRefresh(() => {
	loadPage(true);
});

onReachBottom(() => {
	if (loadStatus.value === 'more') {
		loadPage(false);
	}
});

async function loadPage(reset) {
	if (!userId.value || loading.value) return;
	if (!reset && loadStatus.value !== 'more') return;
	if (!isOwnList()) {
		accessDenied.value = true;
		users.value = [];
		return;
	}

	loading.value = true;
	loadError.value = false;
	loadStatus.value = 'loading';
	const targetPage = reset ? 1 : page.value;
	const endpoint = listType.value === 'fans' ? 'user/getFansList' : 'user/getFollowingList';

	try {
		const res = await baseAPI.get(endpoint, {
			user_id: userId.value,
			page: targetPage,
			pageSize: 20
		});
		if (res.code === 200 && res.result) {
			const incoming = Array.isArray(res.result.list) ? res.result.list : [];
			users.value = reset ? incoming : users.value.concat(incoming);
			page.value = targetPage + 1;
			loadStatus.value = res.result.hasMore ? 'more' : 'nomore';
		} else if (res.code === 403) {
			users.value = [];
			accessDenied.value = true;
		} else {
			loadError.value = true;
		}
	} catch (error) {
		console.error('获取关注列表失败:', error);
		loadError.value = true;
	} finally {
		loading.value = false;
		if (reset) {
			uni.stopPullDownRefresh();
		}
	}
}

function reload() {
	loadPage(true);
}
</script>

<style lang="scss" scoped>
.follow-page {
	min-height: 100vh;
	background: #f5f5f5;
}

.user-list {
	background: #fff;
}

.user-row {
	display: flex;
	align-items: center;
	padding: 24rpx $base-spacing;
	border-bottom: 1rpx solid #f2f3f5;
}

.user-row-hover {
	background: #f9f9f9;
}

.user-info {
	flex: 1;
	min-width: 0;
	margin: 0 20rpx;
}

.nickname-row {
	display: flex;
	align-items: center;
	gap: 6rpx;
}

.nickname {
	overflow: hidden;
	color: #222;
	font-size: 30rpx;
	font-weight: 600;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.user-id {
	margin-top: 4rpx;
	color: #999;
	font-size: 22rpx;
}

.user-intro {
	margin-top: 6rpx;
	overflow: hidden;
	color: #666;
	font-size: 24rpx;
	line-height: 1.4;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.state-block {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 24rpx;
	padding: 160rpx 32rpx;
}

.state-text {
	color: #999;
	font-size: 26rpx;
}
</style>
