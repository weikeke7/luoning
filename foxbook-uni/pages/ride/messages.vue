<template>
	<view class="page">
		<view class="header">
			<view>
				<view class="header-title">{{ itemId ? '留言管理' : '我的留言' }}</view>
				<view class="header-sub">{{ itemId ? '我发布的顺风车收到的咨询' : '我发出和收到的留言' }}</view>
			</view>
		</view>

		<view v-if="!isLoggedIn" class="login-wrap">
			<t-icon name="chat" size="76rpx" color="#bbb" />
			<text class="login-tip">登录后查看留言</text>
			<t-button theme="primary" @click="handleLogin">去登录</t-button>
		</view>

		<view v-else>
			<view class="list-wrap">
				<view v-for="record in list" :key="record.id" class="message-card">
					<view class="message-head">
						<view class="head-left">
							<text class="sender">{{ record.from_user?.nickname || '用户' }}</text>
							<text v-if="record.is_mine" class="tag mine">历史留言</text>
							<text v-else class="tag">收到留言</text>
						</view>
						<text class="time">{{ formatTime(record.created_at) }}</text>
					</view>
					<view class="item-line" @click="goDetail(record.item_id)">
						<text class="item-title">{{ record.item?.title || '（顺风车信息已删除）' }}</text>
						<text class="arrow">›</text>
					</view>
					<view class="message-content">{{ record.content }}</view>
					<QModerationStatus v-if="record.is_mine" :status="record.moderation_status" :reason="record.moderation_reason" type="ride_message" :id="record.id" @updated="updateModeration(record, $event)" />
					<view v-if="record.can_reply" class="reply-row">
						<t-button v-if="replyTargetId !== record.id" size="small" theme="light" @click="startReply(record)">回复</t-button>
						<view v-else class="reply-box">
							<textarea v-model="replyContent" class="reply-input" maxlength="200" placeholder="输入回复内容..." />
							<view class="reply-actions">
								<t-button size="small" theme="light" @click="cancelReply">取消</t-button>
								<t-button size="small" theme="primary" :loading="replying" :disabled="replying" @click="sendReply(record.id)">发送</t-button>
							</view>
						</view>
					</view>
				</view>

				<view v-if="loaded && !list.length && !loading" class="empty">
					<text style="font-size:72rpx;line-height:1">💬</text>
					<text>暂时没有留言</text>
				</view>
				<view v-if="loading" class="loading-tip">加载中...</view>
				<view v-else-if="loaded && !hasMore && list.length" class="end-tip">— 没有更多了 —</view>
			</view>
		</view>
	</view>
</template>

<script setup>
import { computed, ref } from 'vue';
import { onLoad, onReachBottom, onPullDownRefresh, onShow } from '@dcloudio/uni-app';
import { baseAPI } from '@/api/index.js';
import { useUserStore } from '@/store/user';
import utils from '@/utils/utils.js';
import QModerationStatus from '@/components/q-moderation-status/q-moderation-status.vue';

const userStore = useUserStore();
const isLoggedIn = computed(() => !!userStore.token);
const itemId = ref('');
const list = ref([]);
const page = ref(1);
const pageSize = 10;
const hasMore = ref(true);
const loading = ref(false);
const loaded = ref(false);
const replyTargetId = ref('');
const replyContent = ref('');
const replying = ref(false);

onLoad((options) => {
	itemId.value = options?.item_id || '';
});

onShow(() => {
	if (isLoggedIn.value) {
		loadList(true);
	}
});

onReachBottom(() => {
	if (hasMore.value && !loading.value && isLoggedIn.value) loadList(false);
});

onPullDownRefresh(() => {
	if (isLoggedIn.value) loadList(true, true);
	else uni.stopPullDownRefresh();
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
	baseAPI.get('ride/getMessages', {
		page: page.value,
		pageSize,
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

function handleLogin() {
	utils.doLogin();
}

function goDetail(id) {
	if (!id) return;
	uni.navigateTo({ url: `/pages/ride/detail?id=${id}` });
}

function formatTime(timestamp) {
	if (!timestamp) return '';
	const date = new Date(timestamp * 1000);
	const pad = (n) => String(n).padStart(2, '0');
	return `${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function startReply(record) {
	replyTargetId.value = record.id;
	replyContent.value = '';
}

function cancelReply() {
	replyTargetId.value = '';
	replyContent.value = '';
}

function updateModeration(record, updated) {
	if (updated && typeof updated === 'object') Object.assign(record, updated);
}

function sendReply(messageId) {
	const content = replyContent.value.trim();
	if (!content) {
		uni.showToast({ title: '请填写回复内容', icon: 'none' });
		return;
	}
	if (replying.value) return;
	replying.value = true;
	baseAPI.post('ride/replyMessage', { message_id: messageId, content })
		.then((res) => {
			if (res.code === 200) {
				const item = res.result?.item || res.result || {};
				const status = Number(item.moderation_status);
				const messages = { 0: '回复已提交，微信审核中', 1: '回复成功', 2: '回复已提交，待人工复核', 3: '回复未通过审核', 4: '回复检测异常，未公开' };
				uni.showToast({ title: messages[status] || '回复已提交，等待审核', icon: status === 1 ? 'success' : 'none' });
				cancelReply();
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
</script>

<style lang="scss" scoped>
.page { min-height: 100vh; background: #f5f6f8; padding-bottom: 60rpx; }
.header { padding: 36rpx 24rpx 26rpx; background: linear-gradient(135deg, #e9fff7, #d6f7eb); border-radius: 0 0 32rpx 32rpx; }
.header-title { font-size: 40rpx; font-weight: 700; color: #087756; }
.header-sub { margin-top: 6rpx; font-size: 22rpx; color: #4d8e78; }
.login-wrap { display: flex; flex-direction: column; align-items: center; gap: 24rpx; padding-top: 180rpx; }
.login-tip { font-size: 28rpx; color: #888; }
.list-wrap { padding: 22rpx 24rpx 0; display: flex; flex-direction: column; gap: 18rpx; }
.message-card { padding: 24rpx; background: #fff; border-radius: 22rpx; }
.message-head { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; }
.head-left { display: flex; align-items: center; gap: 12rpx; }
.sender { font-size: 28rpx; font-weight: 600; color: #222; }
.tag { font-size: 20rpx; padding: 2rpx 12rpx; border-radius: 8rpx; background: #fff3e0; color: #d46b08; }
.tag.mine { background: #e8f4ff; color: #1677ff; }
.time { font-size: 22rpx; color: #aaa; flex-shrink: 0; }
.item-line { margin-top: 14rpx; padding: 10rpx 14rpx; border-radius: 12rpx; background: #f8f8fa; display: flex; align-items: center; justify-content: space-between; gap: 12rpx; }
.item-title { flex: 1; font-size: 24rpx; color: #555; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.arrow { color: #bbb; font-size: 30rpx; }
.message-content { margin-top: 14rpx; font-size: 28rpx; color: #333; line-height: 1.6; white-space: pre-wrap; word-break: break-word; }
.reply-row { margin-top: 16rpx; }
.reply-box { padding: 16rpx; border-radius: 14rpx; background: #f7f8fa; }
.reply-input { width: 100%; height: 140rpx; font-size: 27rpx; box-sizing: border-box; }
.reply-actions { margin-top: 10rpx; display: flex; justify-content: flex-end; gap: 14rpx; }
.empty { padding: 160rpx 0 60rpx; display: flex; flex-direction: column; align-items: center; gap: 16rpx; color: #888; font-size: 27rpx; }
.empty-icon { font-size: 90rpx; }
.loading-tip, .end-tip { padding: 28rpx 0; text-align: center; font-size: 24rpx; color: #aaa; }
</style>
