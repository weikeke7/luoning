<template>
	<view class="page">
		<view class="header">
			<view>
				<view class="header-title">我的顺风车</view>
				<view class="header-sub">管理我发布的拼车信息</view>
			</view>
			<view class="header-actions">
				<text @click="goFavorites">我的收藏</text>
				<text class="primary" @click="goPublish">发布</text>
			</view>
		</view>

		<view v-if="!isLoggedIn" class="login-wrap">
			<t-icon name="user-circle" size="80rpx" color="#bbb" />
			<text class="login-tip">登录后查看我的顺风车</text>
			<t-button theme="primary" @click="handleLogin">去登录</t-button>
		</view>

		<view v-else>
			<scroll-view scroll-x class="status-scroll" :show-scrollbar="false">
				<view class="status-row">
					<view v-for="tab in statusTabs" :key="tab.value" class="status-item" :class="{ active: String(activeStatus) === String(tab.value) }" @click="selectStatus(tab.value)">
						{{ tab.label }}
					</view>
				</view>
			</scroll-view>

			<view class="list-wrap">
				<view v-for="item in list" :key="item.id" class="ride-card" @click="goDetail(item.id)">
					<view class="item-cover-wrap">
						<image v-if="item.images && item.images.length" class="cover" :src="utils.imgPath(item.images[0], false)" mode="aspectFill" />
						<view v-else class="cover cover-empty">顺风车</view>
						<QImageTags v-if="item.images && item.images.length" :tags="getImageTags(item.image_tags, item.images[0])" :limit="1" />
					</view>
					<view class="item-main">
						<view class="top-row">
							<text class="title">{{ item.title }}</text>
							<text class="status" :class="'s' + item.status">{{ item.status_text }}</text>
						</view>
					<view class="route">{{ item.depart }} <t-icon name="chevron-right" size="26rpx" color="#00C885" /> {{ item.destination }}</view>
						<view class="meta">{{ formatTime(item.depart_time) }} · {{ item.seats }}座 · {{ item.fee > 0 ? '¥' + item.fee_yuan : '免费/面议' }}</view>
						<view v-if="item.status === 60 && item.reject_reason" class="reject">驳回原因：{{ item.reject_reason }}</view>
						<QModerationStatus :status="item.moderation_status" :reason="item.moderation_reason" type="ride" :id="item.id" @updated="updateModeration(item, $event)" />
						<view class="action-row" @click.stop>
							<t-button v-if="[20, 40].includes(item.status)" size="small" theme="primary" custom-style="margin: 0;" @click="goItemMessages(item.id)">查看留言</t-button>
							<t-button size="small" theme="light" custom-style="margin: 0;" @click="manageRide(item)">更多</t-button>
						</view>
					</view>
				</view>

				<view v-if="loaded && !list.length && !loading" class="empty">
					<q-service-empty emoji="🚗" :title="activeStatus === '' ? '还没有发布过顺风车' : '这个状态下没有信息'" />
				</view>
				<view v-if="loading" class="loading-tip">加载中...</view>
				<view v-else-if="loaded && !hasMore && list.length" class="end-tip">— 没有更多了 —</view>
			</view>
		</view>
	</view>
</template>

<script setup>
import { computed, ref } from 'vue';
import { onReachBottom, onPullDownRefresh, onShow } from '@dcloudio/uni-app';
import { baseAPI } from '@/api/index.js';
import { useUserStore } from '@/store/user';
import utils from '@/utils/utils.js';
import { getImageTags } from '@/utils/imageTags.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';
import QModerationStatus from '@/components/q-moderation-status/q-moderation-status.vue';

const userStore = useUserStore();
const isLoggedIn = computed(() => !!userStore.token);

const statusTabs = [
	{ label: '全部', value: '' },
	{ label: '待审核', value: 10 },
	{ label: '拼车中', value: 20 },
	{ label: '已结束', value: 40 },
	{ label: '已下架', value: 50 },
	{ label: '已驳回', value: 60 }
];
const activeStatus = ref('');
const list = ref([]);
const page = ref(1);
const pageSize = 10;
const hasMore = ref(true);
const loading = ref(false);
const loaded = ref(false);

onShow(() => {
	if (isLoggedIn.value) {
		loadList(true);
	}
});

onReachBottom(() => {
	if (hasMore.value && !loading.value && isLoggedIn.value) loadList(false);
});

onPullDownRefresh(() => {
	if (isLoggedIn.value) {
		loadList(true, true);
	} else {
		uni.stopPullDownRefresh();
	}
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
	baseAPI.get('ride/my', {
		page: page.value,
		pageSize,
		status: activeStatus.value === '' ? 0 : activeStatus.value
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
			if (fromPull) uni.stopPullDownRefresh();
		});
}

function selectStatus(value) {
	activeStatus.value = value;
	loadList(true);
}

function updateModeration(item, updated) {
	if (updated && typeof updated === 'object') Object.assign(item, updated);
}

function handleLogin() {
	utils.doLogin();
}

function goPublish() {
	uni.navigateTo({ url: '/pages/ride/publish' });
}

function goDetail(id) {
	uni.navigateTo({ url: `/pages/ride/detail?id=${id}` });
}

function goFavorites() {
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	uni.navigateTo({ url: '/pages/ride/favorites' });
}

function goMessages() {
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	uni.navigateTo({ url: '/pages/ride/messages' });
}

function goItemMessages(itemId) {
	uni.navigateTo({ url: `/pages/ride/messages?item_id=${itemId}` });
}

function formatTime(timestamp) {
	if (!timestamp) return '时间待定';
	const date = new Date(timestamp * 1000);
	const pad = (n) => String(n).padStart(2, '0');
	return `${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function manageRide(item) {
	const actions = [];
	if (item.status === 20) actions.push(['结束顺风车', 'finishRide', '结束后将不再在列表展示，确认继续？', '已结束']);
	if ([10, 20].includes(item.status)) actions.push(['下架顺风车', 'offShelf', '下架后其他用户将看不到这条信息。', '已下架']);
	if ([50, 60].includes(item.status)) actions.push(['重新提交审核', 'resubmit', '重新提交后需要管理员再次审核通过才会展示。', '已提交审核']);
	if ([10, 40, 50, 60].includes(item.status)) actions.push(['删除顺风车', 'deleteItem', '删除后关联的收藏和留言会一并删除，且不可恢复。', '删除成功']);
	if (!actions.length) return;
	uni.showActionSheet({
		itemList: actions.map(([label]) => label),
		success: ({ tapIndex }) => {
			const [title, action, content, message] = actions[tapIndex];
			handleAction(`ride/${action}`, item, title, content, message);
		}
	});
}

function handleAction(url, record, title, content, successText, backAfter = false) {
	uni.showModal({
		title,
		content,
		success: (res) => {
			if (!res.confirm) return;
			baseAPI.post(url, { id: record.id })
				.then((result) => {
					if (result.code !== 200) {
						if (result.code !== 400) uni.showToast({ title: result.message || '操作失败', icon: 'none' });
						return;
					}
					uni.showToast({ title: successText, icon: 'success' });
					if (backAfter) {
						setTimeout(() => uni.navigateBack(), 700);
					} else {
						loadList(true);
					}
				})
				.catch((error) => {
					uni.showToast({ title: error?.message || '操作失败', icon: 'none' });
				});
		}
	});
}
</script>

<style lang="scss" scoped>
.page { min-height: 100vh; background: #f5f6f8; padding-bottom: 60rpx; }
.header { display: flex; align-items: center; justify-content: space-between; gap: 20rpx; padding: 36rpx 24rpx 26rpx; background: linear-gradient(135deg, #e9fff7, #d6f7eb); border-radius: 0 0 32rpx 32rpx; }
.header-title { font-size: 40rpx; font-weight: 700; color: #087756; }
.header-sub { margin-top: 6rpx; font-size: 22rpx; color: #4d8e78; }
.header-actions { display: flex; align-items: center; gap: 18rpx; font-size: 24rpx; color: #7a3b12; }
.header-actions .primary { padding: 10rpx 22rpx; border-radius: 999rpx; background: #00a873; color: #fff; font-weight: 600; }
.login-wrap { display: flex; flex-direction: column; align-items: center; gap: 24rpx; padding-top: 180rpx; }
.login-tip { font-size: 28rpx; color: #888; }
.status-scroll { white-space: nowrap; padding: 20rpx 0 8rpx; }
.status-row { display: flex; gap: 28rpx; padding: 0 24rpx; }
.status-item { padding: 10rpx 26rpx; border-radius: 999rpx; font-size: 26rpx; color: #666; background: #fff; flex-shrink: 0; }
.status-item.active { color: #fff; background: #00a873; font-weight: 600; }
.list-wrap { padding: 16rpx 24rpx 0; display: flex; flex-direction: column; gap: 20rpx; }
.ride-card { display: flex; gap: 18rpx; padding: 20rpx; background: #fff; border-radius: 22rpx; }
.item-cover-wrap { position: relative; width: 170rpx; height: 170rpx; flex-shrink: 0; border-radius: 16rpx; overflow: hidden; }
.cover { width: 100%; height: 100%; display: block; }
.cover-empty { display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #ffe7d6, #ffc9a8); color: #b05c22; font-weight: 700; font-size: 26rpx; }
.item-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.top-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 12rpx; }
.title { font-size: 29rpx; font-weight: 600; color: #222; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; flex: 1; }
.status { font-size: 21rpx; padding: 2rpx 12rpx; border-radius: 8rpx; flex-shrink: 0; background: #f0f1f3; color: #666; }
.status.s10 { background: #fff3e0; color: #d46b08; }
.status.s20 { background: #e8f8ef; color: #1a9c5b; }
.status.s40 { background: #efeafd; color: #6c4ad1; }
.status.s60 { background: #fff1f0; color: #cf1322; }
.route { margin-top: 10rpx; font-size: 25rpx; color: #444; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.meta { margin-top: 8rpx; font-size: 23rpx; color: #888; }
.reject { margin-top: 8rpx; padding: 8rpx 12rpx; border-radius: 10rpx; background: #fff1f0; color: #cf1322; font-size: 22rpx; line-height: 1.5; }
.action-row {
	margin-top: auto;
	padding-top: 14rpx;
	display: flex;
	align-items: center;
	justify-content: flex-end;
	gap: 12rpx;
	flex-wrap: wrap;
	--td-button-small-height: 52rpx;
	--td-button-small-padding-horizontal: 20rpx;
	--td-button-small-font: 600 24rpx / 36rpx sans-serif;
}
.empty { padding: 160rpx 0 60rpx; display: flex; flex-direction: column; align-items: center; gap: 18rpx; color: #888; font-size: 27rpx; }
.empty-icon { font-size: 90rpx; }
.loading-tip, .end-tip { padding: 28rpx 0; text-align: center; font-size: 24rpx; color: #aaa; }
</style>
