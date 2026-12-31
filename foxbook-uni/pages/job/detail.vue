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
				<view v-else class="no-image">图片由发布者决定，本岗位暂无图</view>
				<view v-if="images.length > 1" class="image-counter">{{ currentImage + 1 }}/{{ images.length }}</view>
			</view>

			<view class="card head-card">
				<view class="tag-row">
					<text class="type-tag" :class="detail.item.type === 1 ? 'driver' : 'passenger'">{{ detail.item.type_text }}</text>
					<text class="type-tag passenger">{{ detail.item.category_text }}</text>
					<text v-if="detail.item.status !== 20" class="status-tag">{{ detail.item.status_text }}</text>
				</view>
				<view class="title">{{ detail.item.title }}</view>
				<view class="route">
					<view class="route-point">{{ detail.item.company }}</view>
					<view class="route-arrow">·</view>
					<view class="route-point">{{ detail.item.location }}</view>
				</view>
				<view class="info-grid">
					<view class="info-item"><text class="info-label">薪资待遇</text><text class="info-value fee">{{ detail.item.salary_text }}</text></view>
					<view class="info-item"><text class="info-label">招聘人数</text><text class="info-value">{{ detail.item.headcount }} 人</text></view>
					<view class="info-item"><text class="info-label">工作时间</text><text class="info-value">{{ detail.item.work_time || '面议' }}</text></view>
					<view class="info-item"><text class="info-label">发布者</text><text class="info-value">{{ detail.item.user?.nickname || '用户' }}</text></view>
				</view>
			</view>

			<view class="card">
				<view class="section-title">岗位说明</view>
				<view class="content">{{ detail.item.content }}</view>
			</view>

			<view class="card">
				<view class="section-title">联系方式</view>
				<view v-if="detail.item.contact" class="contact-row">
					<text class="contact-text">{{ detail.item.contact }}</text>
					<text class="copy-btn" @click="copyContact">复制</text>
				</view>
				<view v-else class="contact-login">
					<text>{{ isLoggedIn ? '该招聘当前不可查看联系方式。' : '登录后查看发布者联系方式' }}</text>
					<t-button v-if="!isLoggedIn" size="small" theme="primary" @click="handleLogin">去登录</t-button>
				</view>
				<view class="tips">信息撮合仅提供展示，不提供线上签约、工资代发或担保服务，请自行核实招聘单位与岗位信息，谨防要求先交押金、培训费等诈骗行为。</view>
			</view>

			<view v-if="!detail.is_owner && detail.item.status === 20" class="card">
				<view class="section-title">报名应聘</view>
				<view v-if="applicationSubmitted" class="owner-banner">报名信息已提交，请等待招聘方处理，可在“我的报名”查看进度。</view>
				<view v-else>
					<input v-model="applyForm.name" class="message-input" maxlength="30" placeholder="您的姓名（2-30字）" />
					<input v-model="applyForm.phone" class="message-input" type="number" maxlength="20" placeholder="联系电话（用于招聘方联系）" />
					<textarea v-model="applyForm.intro" class="message-input" maxlength="300" placeholder="简单介绍一下自己：经验、可上班时间等（选填，300字以内）" />
					<view class="message-actions">
						<text class="word-count">{{ applyForm.intro.length }}/300</text>
						<t-button size="small" theme="primary" :loading="applying" :disabled="applying" @click="sendApplication">提交报名</t-button>
					</view>
				</view>
			</view>

			<view v-if="!detail.is_owner && detail.item.status === 20" class="card">
				<view class="section-title">留言咨询</view>
				<textarea v-model="messageContent" class="message-input" maxlength="200" placeholder="想问问岗位要求、上班时间？" />
				<view class="message-actions">
					<text class="word-count">{{ messageContent.length }}/200</text>
					<t-button size="small" theme="primary" :loading="sending" :disabled="sending" @click="sendMessage">发送留言</t-button>
				</view>
			</view>

			<view v-if="detail.is_owner && [20, 40].includes(detail.item.status)" class="card">
				<view class="section-title">报名与留言管理</view>
				<view class="message-actions">
					<t-button size="small" theme="primary" @click="goApplications(detail.item.id)">查看报名（{{ detail.item.apply_count || 0 }}）</t-button>
					<t-button size="small" theme="light" @click="goMessages">查看我的留言</t-button>
				</view>
			</view>

			<view v-if="detail.is_owner && detail.item.status === 10" class="owner-banner">该信息正在审核中（或已下架需重新审核），仅你自己可见。</view>
			<view v-if="detail.is_owner && detail.item.status === 60 && detail.item.reject_reason" class="reject-banner">驳回原因：{{ detail.item.reject_reason }}</view>
			<view v-if="detail.is_owner && detail.item.status === 50 && !detail.item.reject_reason" class="owner-banner">该信息已下架，可在“我的招聘”重新提交审核。</view>

			<view class="bottom-bar">
				<view class="bottom-left">
					<view class="action-btn" @click="toggleFavorite">
						<text class="action-icon">{{ detail.is_favorited ? '★' : '☆' }}</text>
						<text class="action-label">{{ detail.is_favorited ? '已收藏' : '收藏' }}</text>
					</view>
					<view class="action-btn" @click="goMyMessages">
						<text class="action-icon">💬</text>
						<text class="action-label">留言</text>
					</view>
					<view class="action-btn" @click="goMyApplications">
						<text class="action-icon">📝</text>
						<text class="action-label">我的报名</text>
					</view>
				</view>
				<view class="bottom-right">
					<t-button v-if="detail.is_owner && detail.item.status === 20" theme="light" size="small" @click="ownerAction('job/finishJob', '结束招聘', '结束后将标记为已结束，不再在列表展示，确认继续？', '已结束')">结束</t-button>
					<t-button v-if="detail.is_owner && [10, 20].includes(detail.item.status)" theme="light" size="small" @click="ownerAction('job/offShelf', '下架确认', '下架后其他用户将看不到这条信息。', '已下架')">下架</t-button>
					<t-button v-if="detail.is_owner && [50, 60].includes(detail.item.status)" theme="light" size="small" @click="ownerAction('job/resubmit', '重新提交审核', '重新提交后需要管理员再次审核通过才会展示。', '已提交审核')">重新提交</t-button>
					<t-button v-if="detail.is_owner && [10, 40, 50, 60].includes(detail.item.status)" theme="danger" size="small" @click="ownerDelete">删除</t-button>
					<t-button v-if="!detail.is_owner && detail.item.status === 20" theme="primary" size="small" @click="handleLoginOrFocus">联系招聘方</t-button>
				</view>
			</view>
		</view>
	</view>
</template>

<script setup>
import { computed, reactive, ref } from 'vue';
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
const applying = ref(false);
const applicationSubmitted = ref(false);
const applyForm = reactive({ name: '', phone: '', intro: '' });

const images = computed(() => ((detail.value?.item?.images) || []).map((key) => utils.imgPath(key, false)));
const imagesKeys = computed(() => (detail.value?.item?.images) || []);

onLoad((options) => {
	itemId.value = options?.id || '';
	if (!itemId.value) {
		errorMessage.value = '缺少招聘ID';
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
	baseAPI.get('job/getDetail', { id: itemId.value })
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

function copyContact() {
	if (!detail.value?.item?.contact) return;
	uni.setClipboardData({
		data: String(detail.value.item.contact),
		success: () => uni.showToast({ title: '联系方式已复制', icon: 'none' })
	});
}

function goMessages() {
	if (!detail.value) return;
	uni.navigateTo({ url: `/pages/job/messages?item_id=${detail.value.item.id}` });
}

function goApplications(itemId) {
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	const query = itemId ? `?item_id=${itemId}` : '';
	uni.navigateTo({ url: `/pages/job/applications${query}` });
}

function goMyMessages() {
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	uni.navigateTo({ url: '/pages/job/messages' });
}

function goMyApplications() {
	goApplications('');
}

function handleLoginOrFocus() {
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	uni.pageScrollTo({ scrollTop: 260, duration: 300 });
}

function toggleFavorite() {
	if (!detail.value) return;
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	baseAPI.post('job/toggleFavorite', { id: detail.value.item.id })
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

function sendApplication() {
	if (applying.value) return;
	if (!isLoggedIn.value) {
		utils.doLogin();
		return;
	}
	const name = applyForm.name.trim();
	const phone = applyForm.phone.trim();
	const intro = applyForm.intro.trim();
	if (name.length < 2 || name.length > 30) {
		uni.showToast({ title: '姓名需为2-30个字', icon: 'none' });
		return;
	}
	if (!/^[0-9+\-]{6,20}$/.test(phone)) {
		uni.showToast({ title: '请输入正确的联系电话', icon: 'none' });
		return;
	}
	if (intro.length > 300) {
		uni.showToast({ title: '自我介绍不能超过300字', icon: 'none' });
		return;
	}
	applying.value = true;
	baseAPI.post('job/apply', { item_id: detail.value.item.id, name, phone, intro })
		.then((res) => {
			if (res.code === 200) {
				applicationSubmitted.value = true;
				uni.showToast({ title: '报名成功，等待招聘方处理', icon: 'success' });
				loadDetail(true);
			} else if (res.code !== 400) {
				uni.showToast({ title: res.message || '报名失败', icon: 'none' });
				if (String(res.message || '').includes('已报名')) applicationSubmitted.value = true;
			}
		})
		.catch((error) => {
			uni.showToast({ title: error?.message || '报名失败', icon: 'none' });
		})
		.finally(() => {
			applying.value = false;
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
	baseAPI.post('job/sendMessage', { item_id: detail.value.item.id, content })
		.then((res) => {
			if (res.code === 200) {
				const item = res.result?.item || res.result || {};
				const status = Number(item.moderation_status);
				const messages = { 0: '留言已提交，微信审核中', 1: '留言成功', 2: '留言已提交，待人工复核', 3: '留言未通过审核', 4: '留言检测异常，未公开' };
				messageContent.value = '';
				uni.showToast({ title: messages[status] || '留言已提交，等待审核', icon: status === 1 ? 'success' : 'none' });
				loadDetail(true);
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
		title: '删除招聘',
		content: '删除后关联的收藏、留言和报名会一并删除，且不可恢复。',
		success: (res) => {
			if (!res.confirm) return;
			baseAPI.post('job/deleteItem', { id: detail.value.item.id })
				.then((result) => {
					if (!handleBusinessError(result, '删除失败')) return;
					uni.showToast({ title: '删除成功', icon: 'success' });
					setTimeout(() => {
						uni.redirectTo({ url: '/pages/job/my' });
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
.page { min-height: 100vh; background: #f5f6f8; padding-bottom: 160rpx; }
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
.type-tag.driver { background: #ff6a1f; }
.type-tag.passenger { background: #2a9d8f; }
.status-tag { padding: 4rpx 16rpx; border-radius: 10rpx; font-size: 22rpx; color: #888; background: #f0f1f3; }
.title { margin-top: 16rpx; font-size: 36rpx; font-weight: 700; color: #1f2329; line-height: 1.4; }
.route { margin-top: 22rpx; padding: 22rpx 24rpx; border-radius: 16rpx; background: #fff7ef; }
.route-point { font-size: 30rpx; font-weight: 600; color: #6d3b1b; }
.route-arrow { margin: 8rpx 0 8rpx 8rpx; font-size: 24rpx; color: #ff6a1f; }
.info-grid { margin-top: 22rpx; display: flex; flex-wrap: wrap; row-gap: 18rpx; }
.info-item { width: 50%; display: flex; flex-direction: column; gap: 6rpx; }
.info-label { font-size: 23rpx; color: #999; }
.info-value { font-size: 28rpx; color: #333; font-weight: 500; }
.info-value.fee { color: #ff4d1a; font-weight: 700; }
.section-title { font-size: 30rpx; font-weight: 600; color: #222; margin-bottom: 14rpx; }
.content { font-size: 29rpx; line-height: 1.7; color: #444; white-space: pre-wrap; word-break: break-word; }
.contact-row { display: flex; align-items: center; justify-content: space-between; gap: 16rpx; padding: 18rpx 20rpx; border-radius: 14rpx; background: #f7f8fa; }
.contact-text { font-size: 30rpx; font-weight: 600; color: #1f2329; word-break: break-all; }
.copy-btn { padding: 8rpx 22rpx; border-radius: 999rpx; background: #ff6a1f; color: #fff; font-size: 24rpx; flex-shrink: 0; }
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
</style>
