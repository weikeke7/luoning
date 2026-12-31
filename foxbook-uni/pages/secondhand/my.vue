<template>
	<view class="page">
		<view class="top-bar">
			<view class="top-links">
				<view class="top-link" @click="goFavorites">
					<t-icon name="star" size="32rpx" color="#f5a623" />
					<text>我的收藏</text>
				</view>
				<view class="top-link" @click="goMessages">
					<t-icon name="chat" size="32rpx" color="#0fdc78" />
					<text>我的留言</text>
				</view>
			</view>
			<t-button size="small" theme="primary" @click="goPublish">发布闲置</t-button>
		</view>

		<view v-if="!isLoggedIn" class="login-wrap">
			<t-icon name="user-circle" size="80rpx" color="#bbb" />
			<text class="login-tip">登录后查看你发布的闲置</text>
			<t-button theme="primary" @click="handleLogin">去登录</t-button>
		</view>

		<template v-else>
			<scroll-view scroll-x class="status-scroll" :show-scrollbar="false">
				<view class="status-row">
					<view
						v-for="item in statusTabs"
						:key="item.value"
						class="status-item"
						:class="{ active: activeStatus === item.value }"
						@click="selectStatus(item.value)"
					>
						{{ item.label }}
					</view>
				</view>
			</scroll-view>

			<view class="list-wrap">
				<view
					v-for="record in list"
					:key="record.id"
					class="item-card"
					@click="goDetail(record.id)"
				>
					<view class="card-top">
						<view class="cover-wrap">
							<image class="cover" :src="utils.imgPath(record.images && record.images[0])" mode="aspectFill" />
							<QImageTags :tags="getImageTags(record.image_tags, record.images && record.images[0])" :limit="1" />
						</view>
						<view class="info">
							<view class="title">{{ record.title }}</view>
							<view class="price">¥{{ record.price_yuan }}</view>
							<view class="sub">
								<text class="status-tag" :class="`status-${record.status}`">{{ record.status_text }}</text>
								<text class="stats">浏览{{ record.view_count || 0 }} · 收藏{{ record.favorite_count || 0 }} · 留言{{ record.message_count || 0 }}</text>
							</view>
							<view v-if="record.status === 60 && record.reject_reason" class="reject">
								驳回原因：{{ record.reject_reason }}
							</view>
							<QModerationStatus :status="record.moderation_status" :reason="record.moderation_reason" type="secondhand" :id="record.id" @updated="updateModeration(record, $event)" />
						</view>
					</view>

					<view class="actions">
						<t-button
							v-if="record.status === 10 || record.status === 20"
							size="extra-small"
							variant="outline"
							@click.stop="handleAction('secondhand/offShelf', record, '下架闲置', '下架后其他用户将看不到这条闲置信息。', '已下架')"
						>
							下架
						</t-button>
						<t-button
							v-if="record.status === 50 || record.status === 60"
							size="extra-small"
							theme="primary"
							@click.stop="handleAction('secondhand/resubmit', record, '重新上架', '重新上架后需要管理员再次审核通过才会展示。', '已提交审核')"
						>
							重新上架
						</t-button>
						<t-button
							v-if="record.status === 20"
							size="extra-small"
							variant="outline"
							@click.stop="handleAction('secondhand/markSold', record, '标记已售', '标记为已售后将无法继续留言，也不会出现在闲置列表。', '已标记为已售出')"
						>
							标记已售
						</t-button>
						<t-button
							v-if="[10, 40, 50, 60].includes(record.status)"
							size="extra-small"
							theme="danger"
							variant="outline"
							@click.stop="handleAction('secondhand/deleteItem', record, '删除闲置', '删除后关联的收藏和留言会一并删除，且不可恢复。', '删除成功', true)"
						>
							删除
						</t-button>
						<t-button
							v-if="[20, 40].includes(record.status)"
							size="extra-small"
							variant="outline"
							@click.stop="goItemMessages(record.id)"
						>
							查看留言
						</t-button>
					</view>
				</view>

				<view v-if="!loading && loaded && list.length === 0" class="empty-wrap">
					<t-icon name="inbox" size="80rpx" color="#bbb" />
					<text class="empty-text">{{ activeStatus ? '该状态下暂无闲置' : '你还没有发布过闲置' }}</text>
					<t-button size="small" theme="primary" @click="goPublish">去发布闲置</t-button>
				</view>

				<view v-if="list.length > 0" class="loadmore-text">
					{{ loading ? '加载中...' : (hasMore ? '上拉加载更多' : '没有更多了') }}
				</view>
			</view>
		</template>
	</view>
</template>

<script setup>
import { onShow, onReachBottom, onPullDownRefresh } from '@dcloudio/uni-app';
import { computed, ref } from 'vue';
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
	{ label: '在售', value: 20 },
	{ label: '已售出', value: 40 },
	{ label: '已下架', value: 50 },
	{ label: '已驳回', value: 60 }
];
const activeStatus = ref('');
const list = ref([]);
const page = ref(1);
const hasMore = ref(true);
const loading = ref(false);
const loaded = ref(false);

onShow(() => {
	if (isLoggedIn.value) {
		loadList(true);
	}
});

onPullDownRefresh(() => {
	if (isLoggedIn.value) {
		loadList(true, true);
	} else {
		uni.stopPullDownRefresh();
	}
});

onReachBottom(() => {
	if (isLoggedIn.value && hasMore.value && !loading.value) {
		loadList(false);
	}
});

function loadList(reset, fromPull = false) {
	if (loading.value) {
		if (fromPull) uni.stopPullDownRefresh();
		return;
	}
	if (reset) {
		page.value = 1;
		hasMore.value = true;
	}
	loading.value = true;
	baseAPI.get('secondhand/my', {
		page: page.value,
		pageSize: 10,
		status: activeStatus.value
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
			if (fromPull) uni.stopPullDownRefresh();
		});
}

function selectStatus(value) {
	activeStatus.value = value;
	loadList(true);
}

function updateModeration(record, updated) {
	if (updated && typeof updated === 'object') Object.assign(record, updated);
}

function handleLogin() {
	utils.doLogin();
}

function goPublish() {
	uni.navigateTo({ url: '/pages/secondhand/publish' });
}

function goDetail(id) {
	uni.navigateTo({ url: `/pages/secondhand/detail?id=${id}` });
}

function goFavorites() {
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	uni.navigateTo({ url: '/pages/secondhand/favorites' });
}

function goMessages() {
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	uni.navigateTo({ url: '/pages/secondhand/messages' });
}

function goItemMessages(itemId) {
	uni.navigateTo({ url: `/pages/secondhand/messages?item_id=${itemId}` });
}

function handleAction(url, record, title, content, successText, backAfter = false) {
	uni.showModal({
		title,
		content,
		success: (res) => {
			if (!res.confirm) return;
			baseAPI.post(url, { id: record.id })
				.then((res) => {
					if (res.code !== 200) {
						if (res.code !== 400) {
							uni.showToast({ title: res.message || '操作失败', icon: 'none' });
						}
						return;
					}
					uni.showToast({ title: successText, icon: 'success' });
					if (backAfter) {
						setTimeout(() => utils.navigateBack(), 800);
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
.page {
	min-height: 100vh;
	background: #f5f6f8;
	padding-bottom: 60rpx;
}

.top-bar {
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 20rpx 24rpx;
	background: #fff;
}

.top-links {
	display: flex;
	align-items: center;
	gap: 32rpx;
}

.top-link {
	display: flex;
	align-items: center;
	gap: 8rpx;
	font-size: 28rpx;
	color: #333;
}

.login-wrap {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 24rpx;
	padding-top: 160rpx;
}

.login-tip {
	font-size: 28rpx;
	color: #888;
}

.status-scroll {
	background: #fff;
	margin-top: 2rpx;
	white-space: nowrap;
}

.status-row {
	display: inline-flex;
	padding: 0 24rpx;
}

.status-item {
	padding: 22rpx 20rpx;
	font-size: 28rpx;
	color: #666;
	border-bottom: 4rpx solid transparent;
}

.status-item.active {
	color: $-color-theme;
	font-weight: 600;
	border-bottom-color: $-color-theme;
}

.list-wrap {
	padding: 20rpx 24rpx;
}

.item-card {
	background: #fff;
	border-radius: 20rpx;
	padding: 20rpx;
	margin-bottom: 20rpx;
}

.card-top {
	display: flex;
	gap: 20rpx;
}

.cover {
	width: 180rpx;
	height: 180rpx;
	border-radius: 14rpx;
	background: #f2f3f5;
	flex-shrink: 0;
}

.cover-wrap {
	position: relative;
	width: 180rpx;
	height: 180rpx;
	flex-shrink: 0;
	border-radius: 14rpx;
	overflow: hidden;
	background: #f2f3f5;
}

.cover-wrap .cover {
	display: block;
	width: 100%;
	height: 100%;
}

.info {
	flex: 1;
	min-width: 0;
}

.title {
	font-size: 30rpx;
	font-weight: 600;
	color: #222;
	line-height: 1.4;
	display: -webkit-box;
	-webkit-line-clamp: 2;
	-webkit-box-orient: vertical;
	overflow: hidden;
}

.price {
	margin-top: 8rpx;
	font-size: 32rpx;
	font-weight: 700;
	color: #f5222d;
}

.sub {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 10rpx;
	margin-top: 10rpx;
}

.status-tag {
	font-size: 22rpx;
	padding: 4rpx 12rpx;
	border-radius: 8rpx;
	background: #f2f3f5;
	color: #666;
}

.status-tag.status-20 {
	background: #e8f8f0;
	color: #0b8f5c;
}

.status-tag.status-10 {
	background: #fff7e6;
	color: #ad6800;
}

.status-tag.status-60 {
	background: #fff1f0;
	color: #cf1322;
}

.status-tag.status-40 {
	background: #f0f5ff;
	color: #1d39c4;
}

.stats {
	font-size: 22rpx;
	color: #999;
}

.reject {
	margin-top: 10rpx;
	padding: 8rpx 12rpx;
	border-radius: 8rpx;
	background: #fff1f0;
	color: #cf1322;
	font-size: 24rpx;
	line-height: 1.5;
	word-break: break-word;
}

.actions {
	display: flex;
	flex-wrap: wrap;
	justify-content: flex-end;
	gap: 14rpx;
	margin-top: 16rpx;
	padding-top: 16rpx;
	border-top: 1rpx solid #f2f3f5;
}

.empty-wrap {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 24rpx;
	padding: 120rpx 0;
}

.empty-text {
	font-size: 26rpx;
	color: #999;
}

.loadmore-text {
	text-align: center;
	font-size: 24rpx;
	color: #999;
	padding: 20rpx 0;
}
</style>
