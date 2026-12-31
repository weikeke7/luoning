<template>
	<view class="page">
		<view v-if="!isLoggedIn" class="login-wrap">
			<t-icon name="user-circle" size="80rpx" color="#bbb" />
			<text class="login-tip">登录后查看你的留言</text>
			<t-button theme="primary" @click="handleLogin">去登录</t-button>
		</view>

		<view v-else class="messages-body">
			<view class="page-tip">
				{{ itemId ? '以下是该闲置收到的全部留言与回复，你可以直接回复买家。' : '这里汇总了你收到的留言和你发出的留言，可继续回复未读或待回复的消息。' }}
			</view>

			<view
				v-for="record in list"
				:key="record.id"
				class="message-card"
			>
				<view v-if="record.item" class="item-row" @click="goItem(record.item.id)">
					<image
						v-if="record.item.images && record.item.images.length"
						class="item-cover"
						:src="utils.imgPath(record.item.images[0], false)"
						mode="aspectFill"
					/>
					<view class="item-title">{{ record.item.title }}</view>
					<t-icon name="arrow-right" size="26rpx" color="#bbb" />
				</view>

				<view class="msg-header">
					<view class="msg-users">
						<text class="from-user">{{ displayName(record.from_user_id, record.fromUser) }}</text>
						<text class="arrow">→</text>
						<text class="to-user">{{ displayName(record.to_user_id, record.toUser) }}</text>
						<text v-if="record.is_mine" class="mine-tag">我发出</text>
					</view>
					<text class="msg-time">{{ relativeTime(record.created_at) }}</text>
				</view>

				<view class="msg-content">{{ record.content }}</view>
				<QModerationStatus v-if="record.is_mine" :status="record.moderation_status" :reason="record.moderation_reason" type="secondhand_message" :id="record.id" @updated="updateModeration(record, $event)" />

				<view class="msg-footer">
					<text v-if="record.can_reply" class="reply-link" @click="startReply(record)">
						{{ replyingId === record.id ? '收起' : '回复' }}
					</text>
				</view>

				<view v-if="replyingId === record.id" class="reply-box">
					<textarea
						v-model="replyContent"
						class="reply-input"
						placeholder="写下你的回复（200字以内）"
						maxlength="200"
					/>
					<view class="reply-actions">
						<t-button size="small" variant="outline" @click="cancelReply">取消</t-button>
						<t-button size="small" theme="primary" :loading="replying" :disabled="replying" @click="submitReply(record)">
							发送回复
						</t-button>
					</view>
				</view>
			</view>

			<view v-if="!loading && loaded && list.length === 0" class="empty-wrap">
				<t-icon name="chat" size="80rpx" color="#bbb" />
				<text class="empty-text">{{ itemId ? '这条闲置还没有收到留言' : '你还没有收到或发出留言' }}</text>
				<t-button size="small" theme="primary" variant="outline" @click="goBack">返回</t-button>
			</view>

			<view v-if="list.length > 0" class="loadmore-text">
				{{ loading ? '加载中...' : (hasMore ? '上拉加载更多' : '没有更多了') }}
			</view>
		</view>
	</view>
</template>

<script setup>
import { onLoad, onShow, onReachBottom, onPullDownRefresh } from '@dcloudio/uni-app';
import { computed, ref } from 'vue';
import { baseAPI } from '@/api/index.js';
import { useUserStore } from '@/store/user';
import utils from '@/utils/utils.js';
import QModerationStatus from '@/components/q-moderation-status/q-moderation-status.vue';

const userStore = useUserStore();
const isLoggedIn = computed(() => !!userStore.token);
const myId = computed(() => userStore.userInfo?.id || '');

const itemId = ref('');
const list = ref([]);
const page = ref(1);
const hasMore = ref(true);
const loading = ref(false);
const loaded = ref(false);
const replyingId = ref('');
const replyContent = ref('');
const replying = ref(false);
let initialized = false;

onLoad((options) => {
	itemId.value = options?.item_id ? String(options.item_id) : '';
	if (itemId.value) {
		uni.setNavigationBarTitle({ title: '闲置留言' });
	} else {
		uni.setNavigationBarTitle({ title: '我的留言' });
	}
});

onShow(() => {
	if (!isLoggedIn.value) return;
	if (initialized) {
		loadList(true);
		return;
	}
	initialized = true;
	loadList(true);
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
	baseAPI.get('secondhand/getMessages', {
		page: page.value,
		pageSize: 10,
		item_id: itemId.value || ''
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

function displayName(userId, user) {
	if (userId === myId.value) return '我';
	return user?.nickname || '用户';
}

function updateModeration(record, updated) {
	if (updated && typeof updated === 'object') Object.assign(record, updated);
}

function startReply(record) {
	if (replyingId.value === record.id) {
		replyingId.value = '';
		replyContent.value = '';
		return;
	}
	replyingId.value = record.id;
	replyContent.value = '';
}

function cancelReply() {
	replyingId.value = '';
	replyContent.value = '';
}

function submitReply(record) {
	const content = replyContent.value.trim();
	if (!content) {
		uni.showToast({ title: '请填写回复内容', icon: 'none' });
		return;
	}
	if (content.length > 200) {
		uni.showToast({ title: '回复不能超过200字', icon: 'none' });
		return;
	}
	if (replying.value) return;
	replying.value = true;
	baseAPI.post('secondhand/replyMessage', { message_id: record.id, content })
		.then((res) => {
			if (res.code === 200) {
				const item = res.result?.item || res.result || {};
				const status = Number(item.moderation_status);
				const messages = { 0: '回复已提交，微信审核中', 1: '回复成功', 2: '回复已提交，待人工复核', 3: '回复未通过审核', 4: '回复检测异常，未公开' };
				uni.showToast({ title: messages[status] || '回复已提交，等待审核', icon: status === 1 ? 'success' : 'none' });
				replyingId.value = '';
				replyContent.value = '';
				loadList(true);
			} else if (res.code !== 400) {
				uni.showToast({ title: res.message || '回复失败', icon: 'none' });
			}
		})
		.catch((error) => {
			uni.showToast({ title: error?.message || '回复失败', icon: 'none' });
		})
		.finally(() => {
			replying.value = false;
		});
}

function handleLogin() {
	utils.doLogin();
}

function goItem(id) {
	uni.navigateTo({ url: `/pages/secondhand/detail?id=${id}` });
}

function goBack() {
	utils.navigateBack();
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
	return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')} ${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
}
</script>

<style lang="scss" scoped>
.page {
	min-height: 100vh;
	background: #f5f6f8;
	padding-bottom: 60rpx;
}

.login-wrap {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 24rpx;
	padding-top: 180rpx;
}

.login-tip {
	font-size: 28rpx;
	color: #888;
}

.messages-body {
	padding: 20rpx 24rpx;
}

.page-tip {
	padding: 16rpx 20rpx;
	margin-bottom: 20rpx;
	border-radius: 14rpx;
	background: #e8f8f0;
	color: #0b8f5c;
	font-size: 24rpx;
	line-height: 1.6;
}

.message-card {
	background: #fff;
	border-radius: 20rpx;
	padding: 24rpx;
	margin-bottom: 20rpx;
}

.item-row {
	display: flex;
	align-items: center;
	gap: 14rpx;
	padding-bottom: 16rpx;
	margin-bottom: 16rpx;
	border-bottom: 1rpx solid #f2f3f5;
}

.item-cover {
	width: 64rpx;
	height: 64rpx;
	border-radius: 10rpx;
	background: #f2f3f5;
	flex-shrink: 0;
}

.item-title {
	flex: 1;
	font-size: 26rpx;
	color: #333;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.msg-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12rpx;
}

.msg-users {
	display: flex;
	align-items: center;
	flex-wrap: wrap;
	gap: 8rpx;
	font-size: 26rpx;
	min-width: 0;
}

.from-user {
	color: $-color-theme;
	font-weight: 600;
}

.arrow {
	color: #bbb;
}

.to-user {
	color: #333;
	font-weight: 500;
}

.mine-tag {
	font-size: 20rpx;
	padding: 2rpx 10rpx;
	border-radius: 8rpx;
	background: #f2f3f5;
	color: #888;
}

.msg-time {
	font-size: 22rpx;
	color: #999;
	flex-shrink: 0;
}

.msg-content {
	margin-top: 14rpx;
	font-size: 28rpx;
	color: #333;
	line-height: 1.7;
	white-space: pre-wrap;
	word-break: break-word;
}

.msg-footer {
	display: flex;
	justify-content: flex-end;
	margin-top: 12rpx;
}

.reply-link {
	font-size: 26rpx;
	color: $-color-theme;
	font-weight: 500;
}

.reply-box {
	margin-top: 16rpx;
	padding-top: 16rpx;
	border-top: 1rpx dashed #e5e5e5;
}

.reply-input {
	width: 100%;
	min-height: 140rpx;
	box-sizing: border-box;
	padding: 16rpx;
	border-radius: 12rpx;
	background: #f7f8fa;
	font-size: 28rpx;
	line-height: 1.6;
}

.reply-actions {
	display: flex;
	justify-content: flex-end;
	gap: 16rpx;
	margin-top: 16rpx;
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
