<template>
	<view class="page">
		<view class="header">
			<view>
				<view class="header-title">{{ itemId ? '报名管理' : '我的报名' }}</view>
				<view class="header-sub">{{ itemId ? '我发布的招聘收到的报名' : '我提交的岗位报名' }}</view>
			</view>
		</view>

		<view v-if="!isLoggedIn" class="login-wrap">
			<t-icon name="chat" size="76rpx" color="#bbb" />
			<text class="login-tip">登录后查看报名</text>
			<t-button theme="primary" @click="handleLogin">去登录</t-button>
		</view>

		<view v-else>
			<view class="list-wrap">
				<view v-for="record in list" :key="record.id" class="message-card">
					<view class="message-head">
						<view class="head-left">
							<text class="sender">{{ record.name || record.user?.nickname || '求职者' }}</text>
							<text v-if="record.can_handle" class="tag mine">收到报名</text>
							<text v-else-if="record.is_mine" class="tag mine">我的报名</text>
							<text v-else class="tag">报名</text>
						</view>
						<text class="time">{{ formatTime(record.created_at) }}</text>
					</view>
					<view class="item-line" @click="goDetail(record.job_id)">
						<text class="item-title">{{ record.job?.title || '（招聘信息已删除）' }}</text>
						<text class="arrow">›</text>
					</view>
					<view v-if="record.job" class="job-line">{{ record.job.company || '' }} · {{ record.job.location || '' }}</view>
					<view class="contact-row">
						<text>联系电话：{{ record.phone || '—' }}</text>
						<text class="copy-btn" @click="copyPhone(record.phone)">复制</text>
					</view>
					<view v-if="record.intro" class="message-content">自我介绍：{{ record.intro }}</view>
					<view class="status-row">
						<text class="status-label">处理状态：</text>
						<text class="status-tag" :class="'st' + record.status">{{ record.status_text }}</text>
					</view>
					<view v-if="record.can_handle && record.status === 0" class="reply-row">
						<t-button size="small" theme="primary" :loading="handlingId === record.id" :disabled="!!handlingId" @click="handleApplication(record, 1)">合适</t-button>
						<t-button size="small" theme="light" :loading="handlingId === record.id" :disabled="!!handlingId" @click="handleApplication(record, 2)">不合适</t-button>
					</view>
				</view>

				<view v-if="loaded && !list.length && !loading" class="empty">
					<view class="empty-icon">📝</view>
					<text>{{ itemId ? '暂时还没有收到报名' : '暂时还没有报名记录' }}</text>
					<t-button v-if="!itemId" theme="primary" size="small" @click="goJob">去看看岗位</t-button>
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

const userStore = useUserStore();
const isLoggedIn = computed(() => !!userStore.token);
const itemId = ref('');
const list = ref([]);
const page = ref(1);
const pageSize = 10;
const hasMore = ref(true);
const loading = ref(false);
const loaded = ref(false);
const handlingId = ref('');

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
	baseAPI.get('job/getApplications', {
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

function goDetail(jobId) {
	if (!jobId) return;
	uni.navigateTo({ url: `/pages/job/detail?id=${jobId}` });
}

function goJob() {
	uni.navigateTo({ url: '/pages/job/index' });
}

function formatTime(timestamp) {
	if (!timestamp) return '';
	const date = new Date(timestamp * 1000);
	const pad = (n) => String(n).padStart(2, '0');
	return `${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function copyPhone(phone) {
	if (!phone) return;
	uni.setClipboardData({
		data: String(phone),
		success: () => uni.showToast({ title: '联系电话已复制', icon: 'none' })
	});
}

function handleApplication(record, status) {
	if (handlingId.value) return;
	uni.showModal({
		title: status === 1 ? '标记为合适' : '标记为不合适',
		content: status === 1 ? '确认将这位求职者标记为合适？对方会收到系统通知。' : '确认将这位求职者标记为不合适？对方会收到系统通知。',
		success: (res) => {
			if (!res.confirm) return;
			handlingId.value = record.id;
			baseAPI.post('job/handleApplication', { application_id: record.id, status })
				.then((result) => {
					if (result.code === 200) {
						uni.showToast({ title: '处理成功', icon: 'success' });
						loadList(true);
					} else if (result.code !== 400) {
						uni.showToast({ title: result.message || '处理失败', icon: 'none' });
					}
				})
				.catch((error) => {
					uni.showToast({ title: error?.message || '处理失败', icon: 'none' });
				})
				.finally(() => {
					handlingId.value = '';
				});
		}
	});
}
</script>

<style lang="scss" scoped>
.page { min-height: 100vh; background: #f5f6f8; padding-bottom: 60rpx; }
.header { padding: 36rpx 24rpx 26rpx; background: linear-gradient(135deg, #fff1e6 0%, #ffe1cc 100%); border-radius: 0 0 32rpx 32rpx; }
.header-title { font-size: 40rpx; font-weight: 700; color: #7a3b12; }
.header-sub { margin-top: 6rpx; font-size: 22rpx; color: #b67445; }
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
<style lang="scss" scoped>
.job-line { margin-top: 8rpx; font-size: 24rpx; color: #888; }
.status-row { display: flex; align-items: center; gap: 8rpx; margin-top: 14rpx; }
.status-label { font-size: 24rpx; color: #666; }
.status-tag { padding: 2rpx 14rpx; border-radius: 8rpx; font-size: 22rpx; background: #f0f2f5; color: #666; }
.status-tag.st0 { background: #fff4e5; color: #c0641c; }
.status-tag.st1 { background: #e8f8ef; color: #1d8a4f; }
.status-tag.st2 { background: #fdecec; color: #c43d3d; }
</style>