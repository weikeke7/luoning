<template>
	<view class="page">
		<view v-if="loading && !detail" class="loading-wrap">
			<text>加载中...</text>
		</view>

		<view v-else-if="detail" class="detail-body">
			<!-- 状态提示 -->
			<view v-if="!isPublicStatus" class="status-banner">
				<text class="status-title">{{ detail.item.status_text }}</text>
				<text v-if="detail.item.status === 60 && detail.item.reject_reason" class="status-reason">
					驳回原因：{{ detail.item.reject_reason }}
				</text>
				<text v-if="detail.item.status === 10" class="status-tip">等待管理员审核，通过后会展示在闲置列表。</text>
				<text v-if="detail.item.status === 50" class="status-tip">该闲置已下架，重新上架需再次经过审核。</text>
			</view>

			<!-- 图片 -->
			<view class="swiper-wrap">
				<swiper
					class="swiper"
					:circular="images.length > 1"
					:indicator-dots="images.length > 1"
					autoplay
				>
					<swiper-item v-for="(image, index) in images" :key="index">
						<view class="swiper-item-wrap">
							<image class="swiper-image" :src="image.url" mode="aspectFill" @click="preview(index)" />
							<QImageTags :tags="image.tags" :limit="3" />
						</view>
					</swiper-item>
				</swiper>
				<view v-if="detail.item.status !== 20" class="sold-mask">
					<text>{{ detail.item.status_text }}</text>
				</view>
			</view>

			<!-- 基本信息 -->
			<view class="card info-card">
				<view class="price-line">
					<text class="price">¥{{ detail.item.price_yuan }}</text>
					<text class="status-text" :class="`status-${detail.item.status}`">{{ detail.item.status_text }}</text>
				</view>
				<view class="title">{{ detail.item.title }}</view>
				<view class="tags">
					<text class="tag">{{ detail.item.condition_text }}</text>
					<text class="tag">{{ detail.item.trade_mode_text }}</text>
					<text class="tag">{{ detail.item.region_text }}</text>
				</view>
				<view class="meta-row">
					<text>{{ relativeTime(detail.item.created_at) }}发布</text>
					<text>浏览 {{ detail.item.view_count || 0 }} · 收藏 {{ detail.item.favorite_count || 0 }} · 留言 {{ detail.item.message_count || 0 }}</text>
				</view>
			</view>

			<!-- 描述 -->
			<view class="card">
				<view class="section-title">物品描述</view>
				<text class="content" user-select>{{ detail.item.content }}</text>
			</view>

			<!-- 卖家 -->
			<view class="card seller-card">
				<image class="avatar" :src="utils.getAvatarPath(detail.item.user?.avatar)" mode="aspectFill" />
				<view class="seller-info">
					<view class="seller-name">{{ detail.item.user?.nickname || '匿名用户' }}</view>
					<view class="seller-sn">ID: {{ detail.item.user?.sn || '-' }}</view>
				</view>
				<text class="seller-tip">闲置发布者</text>
			</view>

			<!-- 联系方式 -->
			<view class="card contact-card">
				<view class="section-title">联系方式</view>
				<text v-if="showContact" class="contact-text" user-select>{{ detail.item.contact }}</text>
				<view v-else-if="detail.item.status === 20" class="contact-login">
					<text class="contact-tip">登录后可查看卖家联系方式</text>
					<t-button size="small" theme="primary" variant="outline" @click="handleLogin">登录查看</t-button>
				</view>
				<text v-else class="contact-tip">该闲置{{ detail.item.status_text }}，联系方式已隐藏。</text>
			</view>

			<!-- 操作区 -->
			<view class="card action-card">
				<template v-if="detail.is_owner">
					<view class="owner-actions">
						<t-button
							v-if="detail.item.status === 10 || detail.item.status === 20"
							size="small"
							variant="outline"
							@click="ownerOffShelf"
						>
							下架
						</t-button>
						<t-button
							v-if="detail.item.status === 50 || detail.item.status === 60"
							size="small"
							theme="primary"
							@click="ownerResubmit"
						>
							重新上架
						</t-button>
						<t-button
							v-if="detail.item.status === 20"
							size="small"
							variant="outline"
							@click="ownerMarkSold"
						>
							标记已售
						</t-button>
						<t-button
							v-if="[10, 40, 50, 60].includes(detail.item.status)"
							size="small"
							variant="outline"
							theme="danger"
							@click="ownerDelete"
						>
							删除
						</t-button>
						<t-button size="small" theme="primary" variant="outline" @click="goMessages">
							查看留言（{{ detail.item.message_count || 0 }}）
						</t-button>
					</view>
				</template>
				<template v-else>
					<view class="visitor-actions" v-if="detail.item.status === 20">
						<t-button
							size="small"
							:theme="detail.is_favorited ? 'primary' : 'default'"
							:variant="detail.is_favorited ? 'light' : 'outline'"
							:disabled="actionLoading"
							@click="toggleFavorite"
						>
							{{ detail.is_favorited ? '已收藏' : '收藏' }}
						</t-button>
					</view>
				</template>
			</view>

			<!-- 留言咨询 -->
			<view class="card message-card">
				<view class="section-title">留言咨询</view>
				<template v-if="!detail.is_owner">
					<template v-if="detail.item.status === 20">
						<template v-if="isLoggedIn">
							<textarea
								v-model="messageContent"
								class="message-input"
								placeholder="想了解物品的什么情况？留言问问吧（200字以内）"
								maxlength="200"
							/>
							<view class="message-submit">
								<t-button size="small" theme="primary" :loading="sending" :disabled="sending" @click="sendMessage">
									发送留言
								</t-button>
							</view>
						</template>
						<view v-else class="login-message">
							<text class="contact-tip">登录后可给卖家留言</text>
							<t-button size="small" theme="primary" variant="outline" @click="handleLogin">登录留言</t-button>
						</view>
					</template>
					<text v-else class="contact-tip">该闲置当前不可留言。</text>
					<view v-if="isLoggedIn" class="my-message-link" @click="goMyMessages">
						查看我的留言与回复 ›
					</view>
				</template>
				<template v-else>
					<text class="contact-tip">在售闲置收到的新留言会在消息中心提醒你，也可以随时回来查看并回复。</text>
				</template>
			</view>
		</view>

		<view v-else class="empty-wrap">
			<t-icon name="error-circle" size="80rpx" color="#bbb" />
			<text class="empty-text">{{ errorMessage || '闲置信息不存在或已删除' }}</text>
			<t-button size="small" theme="primary" variant="outline" @click="goBack">返回</t-button>
		</view>
	</view>
</template>

<script setup>
import { onLoad, onShow, onPullDownRefresh } from '@dcloudio/uni-app';
import { computed, ref } from 'vue';
import { baseAPI } from '@/api/index.js';
import { useUserStore } from '@/store/user';
import utils from '@/utils/utils.js';
import { getImageTags } from '@/utils/imageTags.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';

const userStore = useUserStore();
const itemId = ref('');
const detail = ref(null);
const loading = ref(false);
const errorMessage = ref('');
const actionLoading = ref(false);
const messageContent = ref('');
const sending = ref(false);
let firstLoaded = false;

const isLoggedIn = computed(() => !!userStore.token);
const isPublicStatus = computed(() => !!detail.value && [20, 40].includes(detail.value.item.status));
const images = computed(() =>
	(detail.value?.item?.images || []).map((key) => ({
		url: utils.imgPath(key, false),
		tags: getImageTags(detail.value?.item?.image_tags, key)
	}))
);
const showContact = computed(() => {
	if (!detail.value) return false;
	if (detail.value.is_owner) return !!detail.value.item.contact;
	return isLoggedIn.value && detail.value.item.status === 20 && !!detail.value.item.contact;
});

onLoad((options) => {
	itemId.value = options?.id || '';
});

onShow(() => {
	if (!itemId.value) {
		errorMessage.value = '缺少闲置信息ID';
		return;
	}
	if (firstLoaded) {
		loadDetail(true);
		return;
	}
	firstLoaded = true;
	loadDetail(false);
});

onPullDownRefresh(() => {
	loadDetail(true, true);
});

function loadDetail(silent = false, fromPull = false) {
	if (!silent) {
		loading.value = true;
	}
	baseAPI.get('secondhand/getDetail', { id: itemId.value })
		.then((res) => {
			if (res.code === 200 && res.result) {
				detail.value = res.result;
				errorMessage.value = '';
			} else if (res.code !== 200) {
				if (!detail.value) {
					errorMessage.value = res.message || '加载失败，请稍后重试';
				} else if (res.code !== 400) {
					uni.showToast({ title: res.message || '加载失败', icon: 'none' });
				}
			}
		})
		.catch((error) => {
			if (!detail.value) {
				errorMessage.value = error?.message || '加载失败，请稍后重试';
			} else {
				uni.showToast({ title: error?.message || '加载失败', icon: 'none' });
			}
		})
		.finally(() => {
			loading.value = false;
			if (fromPull) {
				uni.stopPullDownRefresh();
			}
		});
}

function preview(index) {
	utils.previewImage(images.value.map((image) => image.url), index);
}

function handleLogin() {
	utils.doLogin();
}

function goBack() {
	utils.navigateBack();
}

function toggleFavorite() {
	if (actionLoading.value) return;
	actionLoading.value = true;
	baseAPI.post('secondhand/toggleFavorite', { id: detail.value.item.id })
		.then((res) => {
			if (res.code === 200) {
				detail.value.is_favorited = !!res.result.is_favorited;
				detail.value.item.favorite_count = res.result.favorite_count;
				uni.showToast({ title: detail.value.is_favorited ? '已收藏' : '已取消收藏', icon: 'none' });
			}
		})
		.catch((error) => {
			uni.showToast({ title: error?.message || '操作失败', icon: 'none' });
		})
		.finally(() => {
			actionLoading.value = false;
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
	if (sending.value) return;
	sending.value = true;
	baseAPI.post('secondhand/sendMessage', { item_id: detail.value.item.id, content })
		.then((res) => {
			if (res.code === 200) {
				const item = res.result?.item || res.result || {};
				const status = Number(item.moderation_status);
				const messages = { 0: '留言已提交，微信审核中', 1: '留言成功', 2: '留言已提交，待人工复核', 3: '留言未通过审核', 4: '留言检测异常，未公开' };
				messageContent.value = '';
				uni.showToast({ title: messages[status] || '留言已提交，等待审核', icon: status === 1 ? 'success' : 'none' });
				loadDetail(true);
			}
		})
		.catch((error) => {
			uni.showToast({ title: error?.message || '留言失败', icon: 'none' });
		})
		.finally(() => {
			sending.value = false;
		});
}

function goMessages() {
	uni.navigateTo({ url: `/pages/secondhand/messages?item_id=${detail.value.item.id}` });
}

function goMyMessages() {
	uni.navigateTo({ url: '/pages/secondhand/messages' });
}

function confirmAction(title, content, onConfirm) {
	uni.showModal({
		title,
		content,
		success: (res) => {
			if (res.confirm) {
				onConfirm();
			}
		}
	});
}

function ownerOffShelf() {
	confirmAction('下架闲置', '下架后其他用户将看不到这条闲置信息。', () => {
		baseAPI.post('secondhand/offShelf', { id: detail.value.item.id })
			.then((res) => {
				if (res.code !== 200) {
					if (res.code !== 400) {
						uni.showToast({ title: res.message || '操作失败', icon: 'none' });
					}
					return;
				}
				uni.showToast({ title: '已下架', icon: 'success' });
				loadDetail(true);
			})
			.catch((error) => {
				uni.showToast({ title: error?.message || '操作失败', icon: 'none' });
			});
	});
}

function ownerResubmit() {
	confirmAction('重新上架', '重新上架后需要管理员再次审核通过才会展示。', () => {
		baseAPI.post('secondhand/resubmit', { id: detail.value.item.id })
			.then((res) => {
				if (res.code !== 200) {
					if (res.code !== 400) {
						uni.showToast({ title: res.message || '操作失败', icon: 'none' });
					}
					return;
				}
				uni.showToast({ title: '已提交审核', icon: 'success' });
				loadDetail(true);
			})
			.catch((error) => {
				uni.showToast({ title: error?.message || '操作失败', icon: 'none' });
			});
	});
}

function ownerMarkSold() {
	confirmAction('标记已售', '标记为已售后将无法继续留言，也不会出现在闲置列表。', () => {
		baseAPI.post('secondhand/markSold', { id: detail.value.item.id })
			.then((res) => {
				if (res.code !== 200) {
					if (res.code !== 400) {
						uni.showToast({ title: res.message || '操作失败', icon: 'none' });
					}
					return;
				}
				uni.showToast({ title: '已标记为已售出', icon: 'success' });
				loadDetail(true);
			})
			.catch((error) => {
				uni.showToast({ title: error?.message || '操作失败', icon: 'none' });
			});
	});
}

function ownerDelete() {
	confirmAction('删除闲置', '删除后关联的收藏和留言会一并删除，且不可恢复。', () => {
		baseAPI.post('secondhand/deleteItem', { id: detail.value.item.id })
			.then((res) => {
				if (res.code !== 200) {
					if (res.code !== 400) {
						uni.showToast({ title: res.message || '删除失败', icon: 'none' });
					}
					return;
				}
				uni.showToast({ title: '删除成功', icon: 'success' });
				setTimeout(() => {
					utils.navigateBack();
				}, 800);
			})
			.catch((error) => {
				uni.showToast({ title: error?.message || '删除失败', icon: 'none' });
			});
	});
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
	return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}
</script>

<style lang="scss" scoped>
.page {
	min-height: 100vh;
	background: #f5f6f8;
	padding-bottom: 60rpx;
}

.loading-wrap,
.empty-wrap {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 24rpx;
	padding-top: 200rpx;
	color: #999;
	font-size: 26rpx;
}

.status-banner {
	display: flex;
	flex-direction: column;
	gap: 8rpx;
	padding: 20rpx 24rpx;
	background: #fff7e6;
	color: #ad6800;
	font-size: 26rpx;
}

.status-title {
	font-weight: 600;
}

.status-reason {
	color: #cf1322;
}

.status-tip {
	color: #ad6800;
	font-size: 24rpx;
}

.swiper-wrap {
	position: relative;
	background: #000;
}

.swiper {
	width: 100%;
	height: 620rpx;
}

.swiper-item-wrap {
	position: relative;
	width: 100%;
	height: 100%;
}

.swiper-image {
	display: block;
	width: 100%;
	height: 100%;
}

.sold-mask {
	position: absolute;
	right: 24rpx;
	bottom: 24rpx;
	padding: 8rpx 24rpx;
	border-radius: 28rpx;
	background: rgba(0, 0, 0, 0.6);
	color: #fff;
	font-size: 26rpx;
}

.card {
	background: #fff;
	margin: 20rpx 24rpx 0;
	padding: 24rpx;
	border-radius: 20rpx;
}

.info-card {
	margin-top: 20rpx;
}

.price-line {
	display: flex;
	align-items: center;
	justify-content: space-between;
}

.price {
	color: #f5222d;
	font-size: 48rpx;
	font-weight: 700;
}

.status-text {
	font-size: 24rpx;
	padding: 4rpx 16rpx;
	border-radius: 20rpx;
	background: #f2f3f5;
	color: #666;
}

.status-text.status-20 {
	background: #e8f8f0;
	color: #0b8f5c;
}

.status-text.status-60 {
	background: #fff1f0;
	color: #cf1322;
}

.status-text.status-10 {
	background: #fff7e6;
	color: #ad6800;
}

.status-text.status-40 {
	background: #f0f5ff;
	color: #1d39c4;
}

.title {
	margin-top: 12rpx;
	font-size: 34rpx;
	font-weight: 600;
	color: #222;
	line-height: 1.45;
	word-break: break-word;
}

.tags {
	display: flex;
	flex-wrap: wrap;
	gap: 12rpx;
	margin-top: 16rpx;
}

.tag {
	font-size: 24rpx;
	padding: 6rpx 14rpx;
	border-radius: 8rpx;
	color: #555;
	background: #f2f3f5;
}

.meta-row {
	display: flex;
	justify-content: space-between;
	gap: 12rpx;
	margin-top: 18rpx;
	font-size: 22rpx;
	color: #999;
}

.section-title {
	font-size: 30rpx;
	font-weight: 600;
	color: #222;
	margin-bottom: 16rpx;
}

.content {
	font-size: 28rpx;
	color: #333;
	line-height: 1.75;
	white-space: pre-wrap;
	word-break: break-word;
}

.seller-card {
	display: flex;
	align-items: center;
	gap: 16rpx;
}

.avatar {
	width: 88rpx;
	height: 88rpx;
	border-radius: 50%;
	background: #f2f3f5;
	flex-shrink: 0;
}

.seller-info {
	flex: 1;
	min-width: 0;
}

.seller-name {
	font-size: 28rpx;
	font-weight: 600;
	color: #222;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.seller-sn {
	margin-top: 6rpx;
	font-size: 22rpx;
	color: #999;
}

.seller-tip {
	font-size: 22rpx;
	color: #999;
	flex-shrink: 0;
}

.contact-text {
	font-size: 32rpx;
	font-weight: 600;
	color: $-color-theme;
	word-break: break-all;
	user-select: text;
}

.contact-tip {
	font-size: 26rpx;
	color: #888;
}

.contact-login,
.login-message {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 16rpx;
}

.action-card {
	padding: 20rpx 24rpx;
}

.owner-actions,
.visitor-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 16rpx;
}

.message-input {
	width: 100%;
	min-height: 160rpx;
	box-sizing: border-box;
	padding: 16rpx;
	border-radius: 12rpx;
	background: #f7f8fa;
	font-size: 28rpx;
	line-height: 1.6;
}

.message-submit {
	display: flex;
	justify-content: flex-end;
	margin-top: 16rpx;
}

.my-message-link {
	margin-top: 20rpx;
	font-size: 26rpx;
	color: $-color-theme;
	text-align: right;
}
</style>
