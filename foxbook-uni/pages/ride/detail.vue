<template>
	<view class="page">
		<view v-if="loading && !detail" class="state-tip">加载中...</view>
		<view v-else-if="errorMessage && !detail" class="state-tip">
			<text>{{ errorMessage }}</text>
			<t-button theme="light" size="small" @click="goBack">返回</t-button>
		</view>

		<view v-else-if="detail">
			<view class="gallery">
				<swiper v-if="images.length" class="swiper" circular indicator-dots :current="currentImage" @change="onSwiperChange">
					<swiper-item v-for="(image, index) in images" :key="index">
						<view class="swiper-item-wrap" @click="preview(index)">
							<image class="swiper-image" :src="image" mode="aspectFit" />
							<QImageTags class="gallery-tags" :tags="getImageTags(detail.item.image_tags, imagesKeys[index])" :limit="3" />
						</view>
					</swiper-item>
				</swiper>
				<view v-else class="no-image">图片由发布者决定，本趟暂无图</view>
				<view v-if="images.length > 1" class="image-counter">{{ currentImage + 1 }}/{{ images.length }}</view>
			</view>

			<view class="card head-card">
				<view class="tag-row">
					<text class="type-tag" :class="detail.item.type === 1 ? 'driver' : 'passenger'">{{ detail.item.type_text }}</text>
					<text v-if="detail.item.status !== 20" class="status-tag">{{ detail.item.status_text }}</text>
				</view>
				<view class="title">{{ detail.item.title }}</view>
				<view class="route">
					<view class="route-point">{{ detail.item.depart }}</view>
					<view class="route-arrow">↓</view>
					<view class="route-point">{{ detail.item.destination }}</view>
				</view>
				<view class="info-grid">
					<view class="info-item"><text class="info-label">出发时间</text><text class="info-value">{{ formatTime(detail.item.depart_time) }}</text></view>
					<view class="info-item"><text class="info-label">{{ detail.item.type === 1 ? '可带座位' : '乘车人数' }}</text><text class="info-value">{{ detail.item.seats }} 座</text></view>
					<view class="info-item"><text class="info-label">费用</text><text class="info-value fee">{{ detail.item.fee > 0 ? '¥' + detail.item.fee_yuan : '免费/面议' }}</text></view>
					<view class="info-item"><text class="info-label">发布者</text><text class="info-value">{{ detail.item.user?.nickname || '用户' }}</text></view>
				</view>
			</view>

			<view class="card">
				<view class="section-title">补充说明</view>
				<view class="content">{{ detail.item.content }}</view>
				<view class="tips">信息撮合仅提供展示，不提供支付、担保或承运服务，请自行核实同行人员与车辆信息。</view>
			</view>


			<view v-if="detail.is_owner && detail.item.status === 10" class="owner-banner">该信息正在审核中（或已下架需重新审核），仅你自己可见。</view>
			<view v-if="detail.is_owner && detail.item.status === 60 && detail.item.reject_reason" class="reject-banner">驳回原因：{{ detail.item.reject_reason }}</view>
			<view v-if="detail.is_owner && detail.item.status === 50 && !detail.item.reject_reason" class="owner-banner">该信息已下架，可在“我的顺风车”重新提交审核。</view>


			<view v-if="detail.is_owner && detail.item.contact" class="card">
				<view class="section-title">我的联系方式</view>
				<text class="contact-text" user-select>{{ detail.item.contact }}</text>
			</view>

			<view class="bottom-bar">
				<view v-if="detail.is_owner" class="bottom-left">
					<t-button v-if="[20, 40].includes(detail.item.status)" size="small" theme="primary" @click="goMessages">本次行程留言</t-button>
				</view>
				<view v-else class="bottom-left">
					<view class="action-btn" @click="toggleFavorite">
						<t-icon :name="detail.is_favorited ? 'star-filled' : 'star'" size="38rpx" color="#00a873" />
						<text class="action-label">{{ detail.is_favorited ? '已收藏' : '收藏' }}</text>
					</view>
					<view class="action-btn" @click="goMyMessages">
						<text style="font-size:38rpx;line-height:1">💬</text>
						<text class="action-label">历史留言</text>
					</view>
				</view>
				<view class="bottom-right">
					<t-button v-if="detail.is_owner" theme="light" size="small" @click="openManage">更多管理</t-button>
					<t-button v-if="!detail.is_owner && detail.item.status === 20" theme="primary" size="small" @click="handleLoginOrMessage">联系发布者</t-button>
				</view>
			</view>
			<view v-if="sheetVisible" class="sheet-mask" @click="closeSheet">
				<view class="sheet" @click.stop>
					<view class="sheet-title">{{ sheetMode === 'manage' ? '管理顺风车' : '联系发布者' }}</view>
					<view v-if="sheetMode === 'contact'" class="sheet-contact">
						<view v-if="detail.item.contact" class="contact-row"><text class="contact-text">{{ detail.item.contact }}</text><text class="copy-btn" @click="copyContact">复制</text></view>
						<text v-else class="sheet-muted">联系方式暂不可查看，可先发送留言咨询。</text>
						<textarea v-if="!detail.is_owner && detail.item.status === 20" v-model="messageContent" class="message-input" maxlength="200" placeholder="想问问能否带行李、具体上车地点？" />
						<t-button v-if="!detail.is_owner && detail.item.status === 20" theme="primary" block :loading="sending" @click="sendMessage">发送留言</t-button>
					</view>
					<view v-else class="manage-actions">
						<t-button v-if="detail.item.status === 20" theme="light" block @click="runSheetAction('ride/finishRide','结束顺风车','结束后将标记为已结束，不再在列表展示，确认继续？','已结束')">结束顺风车</t-button>
						<t-button v-if="[10,20].includes(detail.item.status)" theme="light" block @click="runSheetAction('ride/offShelf','下架确认','下架后其他用户将看不到这条信息。','已下架')">下架</t-button>
						<t-button v-if="[50,60].includes(detail.item.status)" theme="light" block @click="runSheetAction('ride/resubmit','重新提交审核','重新提交后需要管理员再次审核通过才会展示。','已提交审核')">重新提交审核</t-button>
						<t-button v-if="[10,40,50,60].includes(detail.item.status)" theme="danger" block @click="closeSheet(); ownerDelete()">删除顺风车</t-button>
					</view>
					<text class="sheet-cancel" @click="closeSheet">取消</text>
				</view>
			</view>
		</view>
	</view>
</template>

<script setup>
import { computed, ref } from 'vue';
import { onLoad, onPullDownRefresh, onShow } from '@dcloudio/uni-app';
import { baseAPI } from '@/api/index.js';
import { useUserStore } from '@/store/user';
import utils from '@/utils/utils.js';
import { getImageTags } from '@/utils/imageTags.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';

const userStore = useUserStore();
const isLoggedIn = computed(() => !!userStore.token);
const itemId = ref('');
const detail = ref(null);
const loading = ref(false);
const errorMessage = ref('');
const messageContent = ref('');
const sending = ref(false);
const currentImage = ref(0);
const sheetVisible = ref(false);
const sheetMode = ref('contact');

const images = computed(() => ((detail.value?.item?.images) || []).map((key) => utils.imgPath(key, false)));
const imagesKeys = computed(() => (detail.value?.item?.images) || []);

onLoad((options) => {
	itemId.value = options?.id || '';
	if (!itemId.value) {
		errorMessage.value = '缺少顺风车ID';
		return;
	}
	loadDetail();
});

onShow(() => {
	if (detail.value && itemId.value) {
		loadDetail(true);
	}
});

onPullDownRefresh(() => {
	loadDetail(false, true);
});

function loadDetail(silent = false, fromPull = false) {
	if (!itemId.value) return;
	if (!silent) loading.value = true;
	baseAPI.get('ride/getDetail', { id: itemId.value })
		.then((res) => {
			if (res.code === 200 && res.result) {
				detail.value = res.result;
				errorMessage.value = '';
				currentImage.value = Math.min(currentImage.value, Math.max(0, images.value.length - 1));
			} else {
				if (!detail.value) {
					errorMessage.value = res.message || '加载失败，请稍后重试';
				} else if (res.code !== 400 && !silent) {
					uni.showToast({ title: res.message || '加载失败', icon: 'none' });
				}
			}
		})
		.catch((error) => {
			if (!detail.value) errorMessage.value = error?.message || '加载失败，请稍后重试';
			else if (!silent) uni.showToast({ title: error?.message || '加载失败', icon: 'none' });
		})
		.finally(() => {
			loading.value = false;
			if (fromPull) uni.stopPullDownRefresh();
		});
}

function onSwiperChange(event) {
	currentImage.value = Number(event.detail.current || 0);
}

function preview(index) {
	const urls = images.value.slice();
	utils.previewImage(urls, index);
}

function handleLogin() {
	utils.doLogin();
}

function goBack() {
	uni.navigateBack();
}

function formatTime(timestamp) {
	if (!timestamp) return '时间待定';
	const date = new Date(timestamp * 1000);
	const pad = (n) => String(n).padStart(2, '0');
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function copyContact() {
	if (!detail.value?.item?.contact) return;
	uni.setClipboardData({
		data: String(detail.value.item.contact),
		success: () => uni.showToast({ title: '联系方式已复制', icon: 'none' })
	});
}

function goMessages() {
	if (!detail.value) return;
	uni.navigateTo({ url: `/pages/ride/messages?item_id=${detail.value.item.id}` });
}

function goMyMessages() {
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	uni.navigateTo({ url: '/pages/ride/messages' });
}

function handleLoginOrMessage() {
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	openContact();
}

function openContact() { sheetMode.value = 'contact'; sheetVisible.value = true; }
function openManage() { sheetMode.value = 'manage'; sheetVisible.value = true; }
function closeSheet() { sheetVisible.value = false; }
function runSheetAction(url, title, content, successText) { closeSheet(); ownerAction(url, title, content, successText); }

function toggleFavorite() {
	if (!detail.value) return;
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	baseAPI.post('ride/toggleFavorite', { id: detail.value.item.id })
		.then((res) => {
			if (res.code === 200) {
				detail.value.is_favorited = !!res.result.is_favorited;
				detail.value.item.favorite_count = res.result.favorite_count;
				uni.showToast({ title: detail.value.is_favorited ? '已收藏' : '已取消收藏', icon: 'none' });
			} else if (res.code !== 400) {
				uni.showToast({ title: res.message || '操作失败', icon: 'none' });
			}
		})
		.catch((error) => {
			uni.showToast({ title: error?.message || '操作失败', icon: 'none' });
		});
}

function sendMessage() {
	const content = messageContent.value.trim();
	if (!content) {
		uni.showToast({ title: '请填写留言内容', icon: 'none' });
		return;
	}
	if (content.length > 200) {
		uni.showToast({ title: '留言不能超过200字', icon: 'none' });
		return;
	}
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	sending.value = true;
	baseAPI.post('ride/sendMessage', { item_id: detail.value.item.id, content })
		.then((res) => {
			if (res.code === 200) {
				const item = res.result?.item || res.result || {};
				const status = Number(item.moderation_status);
				closeSheet();
				const messages = { 0: '留言已提交，微信审核中', 1: '留言成功', 2: '留言已提交，待人工复核', 3: '留言未通过审核', 4: '留言检测异常，未公开' };
				messageContent.value = '';
				uni.showToast({ title: messages[status] || '留言已提交，等待审核', icon: status === 1 ? 'success' : 'none' });
			} else if (res.code !== 400) {
				uni.showToast({ title: res.message || '留言失败', icon: 'none' });
			}
		})
		.catch((error) => {
			uni.showToast({ title: error?.message || '留言失败', icon: 'none' });
		})
		.finally(() => {
			sending.value = false;
		});
}

function handleBusinessError(res, fallback) {
	if (res.code !== 200) {
		if (res.code !== 400) uni.showToast({ title: res.message || fallback, icon: 'none' });
		return false;
	}
	return true;
}

function ownerAction(url, title, content, successText) {
	uni.showModal({
		title,
		content,
		success: (res) => {
			if (!res.confirm) return;
			baseAPI.post(url, { id: detail.value.item.id })
				.then((result) => {
					if (!handleBusinessError(result, '操作失败')) return;
					uni.showToast({ title: successText, icon: 'success' });
					loadDetail(true);
				})
				.catch((error) => {
					uni.showToast({ title: error?.message || '操作失败', icon: 'none' });
				});
		}
	});
}

function ownerDelete() {
	uni.showModal({
		title: '删除顺风车',
		content: '删除后关联的收藏和留言会一并删除，且不可恢复。',
		success: (res) => {
			if (!res.confirm) return;
			baseAPI.post('ride/deleteItem', { id: detail.value.item.id })
				.then((result) => {
					if (!handleBusinessError(result, '删除失败')) return;
					uni.showToast({ title: '删除成功', icon: 'success' });
					setTimeout(() => {
						uni.redirectTo({ url: '/pages/ride/my' });
					}, 900);
				})
				.catch((error) => {
					uni.showToast({ title: error?.message || '删除失败', icon: 'none' });
				});
		}
	});
}
</script>

<style lang="scss" scoped>
.page { min-height: 100vh; background: #f6f7f8; padding-bottom: 160rpx; }
.state-tip { padding-top: 220rpx; display: flex; flex-direction: column; align-items: center; gap: 24rpx; color: #888; font-size: 28rpx; }
.gallery { position: relative; background: #111; }
.swiper { height: 560rpx; }
.swiper-item-wrap { position: relative; width: 100%; height: 100%; }
.swiper-image { width: 100%; height: 100%; display: block; }
.gallery-tags { position: absolute; left: 0; bottom: 0; right: 0; pointer-events: none; }
.no-image { height: 360rpx; display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #ffe7d6, #ffc9a8); color: #b05c22; font-size: 28rpx; }
.image-counter { position: absolute; right: 24rpx; bottom: 20rpx; padding: 4rpx 16rpx; border-radius: 999rpx; background: rgba(0, 0, 0, .45); color: #fff; font-size: 22rpx; }
.card { margin: 20rpx 24rpx 0; background: #fff; border-radius: 24rpx; padding: 26rpx 24rpx; }
.tag-row { display: flex; align-items: center; gap: 14rpx; }
.type-tag { padding: 4rpx 16rpx; border-radius: 10rpx; font-size: 22rpx; color: #fff; font-weight: 600; }
.type-tag.driver { background: #00a873; }
.type-tag.passenger { background: #087756; }
.status-tag { padding: 4rpx 16rpx; border-radius: 10rpx; font-size: 22rpx; color: #888; background: #f0f1f3; }
.title { margin-top: 16rpx; font-size: 36rpx; font-weight: 700; color: #1f2329; line-height: 1.4; }
.route { margin-top: 22rpx; padding: 22rpx 24rpx; border-radius: 16rpx; background: #e8faf3; }
.route-point { font-size: 30rpx; font-weight: 600; color: #087756; }
.route-arrow { margin: 8rpx 0 8rpx 8rpx; font-size: 24rpx; color: #00a873; }
.info-grid { margin-top: 22rpx; display: flex; flex-wrap: wrap; row-gap: 18rpx; }
.info-item { width: 50%; display: flex; flex-direction: column; gap: 6rpx; }
.info-label { font-size: 23rpx; color: #999; }
.info-value { font-size: 28rpx; color: #333; font-weight: 500; }
.info-value.fee { color: #ff5722; font-weight: 700; }
.section-title { font-size: 30rpx; font-weight: 600; color: #222; margin-bottom: 14rpx; }
.content { font-size: 29rpx; line-height: 1.7; color: #444; white-space: pre-wrap; word-break: break-word; }
.contact-row { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; padding: 18rpx 20rpx; border-radius: 14rpx; background: #f7f8fa; }
.contact-text { font-size: 30rpx; font-weight: 600; color: #1f2329; word-break: break-all; }
.copy-btn { padding: 8rpx 22rpx; border-radius: 999rpx; background: #00a873; color: #fff; font-size: 24rpx; flex-shrink: 0; }
.contact-login { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; font-size: 26rpx; color: #888; }
.tips { margin-top: 16rpx; font-size: 22rpx; line-height: 1.6; color: #b08968; }
.owner-banner { margin: 20rpx 24rpx 0; padding: 16rpx 22rpx; border-radius: 16rpx; background: #fff7e6; color: #a15c00; font-size: 24rpx; }
.reject-banner { margin: 20rpx 24rpx 0; padding: 16rpx 22rpx; border-radius: 16rpx; background: #fff1f0; color: #cf1322; font-size: 24rpx; }
.message-input { width: 100%; min-height: 160rpx; box-sizing: border-box; padding: 18rpx; border-radius: 14rpx; background: #f7f8fa; font-size: 27rpx; }
.message-actions { margin-top: 14rpx; display: flex; align-items: center; justify-content: space-between; }
.word-count { font-size: 22rpx; color: #999; }
.bottom-bar { position: fixed; left: 0; right: 0; bottom: 0; display: flex; align-items: center; justify-content: space-between; gap: 16rpx; padding: 18rpx 24rpx calc(18rpx + env(safe-area-inset-bottom)); background: #fff; box-shadow: 0 -4rpx 16rpx rgba(0, 0, 0, .05); }
.bottom-left { display: flex; gap: 24rpx; }
.action-btn { display: flex; flex-direction: column; align-items: center; gap: 2rpx; min-width: 80rpx; }
.action-icon { font-size: 38rpx; color: #ff6a1f; line-height: 1.1; }
.action-label { font-size: 20rpx; color: #666; }
.bottom-right { display: flex; align-items: center; gap: 10rpx; flex-wrap: wrap; justify-content: flex-end; }
.sheet-mask { position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 30; display: flex; align-items: flex-end; background: rgba(0,0,0,.42); }
.sheet { width: 100%; box-sizing: border-box; padding: 30rpx 28rpx calc(24rpx + env(safe-area-inset-bottom)); background: #fff; border-radius: 28rpx 28rpx 0 0; }
.sheet-title { text-align: center; font-size: 32rpx; font-weight: 700; color: #1f2329; margin-bottom: 24rpx; }
.sheet-contact { display: flex; flex-direction: column; gap: 18rpx; }
.sheet-muted { color: #888; font-size: 25rpx; }
.manage-actions { display: flex; flex-direction: column; gap: 14rpx; }
.sheet-cancel { display: block; margin-top: 20rpx; padding: 20rpx; text-align: center; color: #666; font-size: 28rpx; }
</style>
