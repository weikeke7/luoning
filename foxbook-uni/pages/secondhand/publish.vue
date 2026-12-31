<template>
	<view class="page">
		<view v-if="!isLoggedIn" class="login-wrap">
			<t-icon name="user-circle" size="80rpx" color="#bbb" />
			<text class="login-tip">登录后才能发布闲置物品</text>
			<t-button theme="primary" @click="handleLogin">去登录</t-button>
		</view>

		<view v-else class="form-body">
			<view class="form-card">
				<view class="form-item">
					<text class="form-label">标题 <text class="required">*</text></text>
					<input
						v-model="form.title"
						class="input"
						maxlength="30"
						placeholder="例如：九成新山地自行车（2-30字）"
					/>
				</view>

				<view class="form-item">
					<text class="form-label">分类 <text class="required">*</text></text>
					<picker
						mode="selector"
						:range="categories"
						range-key="name"
						:value="categoryIndex"
						@change="onCategoryChange"
					>
						<view class="picker-value" :class="{ placeholder: !form.category_id }">
							{{ selectedCategoryName || '请选择分类' }}
							<t-icon name="arrow-right" size="28rpx" color="#bbb" />
						</view>
					</picker>
				</view>

				<view class="form-item">
					<text class="form-label">价格（元） <text class="required">*</text></text>
					<view class="price-input-wrap">
						<text class="price-symbol">¥</text>
						<input
							v-model="form.price"
							class="input price-input"
							type="digit"
							placeholder="请输入价格，例如 99.5"
						/>
					</view>
				</view>

				<view class="form-item">
					<text class="form-label">成色 <text class="required">*</text></text>
					<picker
						mode="selector"
						:range="conditionLabels"
						:value="conditionIndex"
						@change="onConditionChange"
					>
						<view class="picker-value">
							{{ conditionLabels[conditionIndex] }}
							<t-icon name="arrow-right" size="28rpx" color="#bbb" />
						</view>
					</picker>
				</view>

				<view class="form-item">
					<text class="form-label">交易方式 <text class="required">*</text></text>
					<picker
						mode="selector"
						:range="tradeModeLabels"
						:value="tradeIndex"
						@change="onTradeModeChange"
					>
						<view class="picker-value">
							{{ tradeModeLabels[tradeIndex] }}
							<t-icon name="arrow-right" size="28rpx" color="#bbb" />
						</view>
					</picker>
				</view>

				<view class="form-item">
					<text class="form-label">所在地区 <text class="required">*</text></text>
					<view class="picker-value" :class="{ placeholder: !form.region_code }" @click="showRegion = true">
						{{ regionText || '请选择省 / 市 / 区县' }}
						<t-icon name="arrow-right" size="28rpx" color="#bbb" />
					</view>
				</view>

				<view class="form-item">
					<text class="form-label">物品描述 <text class="required">*</text></text>
					<textarea
						v-model="form.content"
						class="textarea"
						maxlength="1000"
						placeholder="描述一下物品的新旧程度、使用情况、配件等（5-1000字）"
					/>
					<view class="word-count">{{ form.content.length }}/1000</view>
				</view>

				<view class="form-item">
					<text class="form-label">物品图片 <text class="required">*</text>（最多9张）</text>
					<QImageUpload v-model="imageList" :max="9" :presets="imageTagPresets" />
				</view>

				<view class="form-item">
					<text class="form-label">联系方式 <text class="required">*</text></text>
					<input
						v-model="form.contact"
						class="input"
						maxlength="60"
						placeholder="手机号 / 微信号等，仅登录用户可见"
					/>
				</view>
			</view>

			<view class="tips-card">
				<view class="tips-title">发布提示</view>
				<view class="tips-line">· 本模式仅提供闲置信息展示与撮合，不提供支付、担保或订单服务，请自行核实交易风险。</view>
				<view class="tips-line">· 发布后需经管理员审核，审核通过后才会在闲置列表展示。</view>
				<view class="tips-line">· 禁止发布违法违规商品与虚假信息，系统会对文字和图片进行安全检测。</view>
			</view>

			<view class="submit-wrap">
				<t-button theme="primary" block :loading="publishing" :disabled="publishing" @click="onPublish">
					发布闲置
				</t-button>
			</view>
		</view>

		<q-region-cascader
			v-model:visible="showRegion"
			:model-value="regionText"
			:level="3"
			@change="onRegionChange"
		/>
	</view>
</template>

<script setup>
import { onLoad, onShow, onUnload } from '@dcloudio/uni-app';
import { computed, reactive, ref } from 'vue';
import { baseAPI } from '@/api/index.js';
import { useUserStore } from '@/store/user';
import { abortUploads, uploadImage } from '@/utils/upload.js';
import utils from '@/utils/utils.js';
import { IMAGE_TAG_PRESETS, normalizeImageTags } from '@/utils/imageTags.js';
import QImageUpload from '@/components/q-image-upload/q-image-upload.vue';

const userStore = useUserStore();
const isLoggedIn = computed(() => !!userStore.token);

const categories = ref([]);
const categoryIndex = ref(0);
const conditionOptions = [
	{ label: '全新', value: 1 },
	{ label: '几乎全新', value: 2 },
	{ label: '轻微使用', value: 3 },
	{ label: '明显使用', value: 4 }
];
const tradeModeOptions = [
	{ label: '面交', value: 1 },
	{ label: '邮寄', value: 2 },
	{ label: '面交/邮寄', value: 3 }
];
const conditionLabels = conditionOptions.map((item) => item.label);
const tradeModeLabels = tradeModeOptions.map((item) => item.label);
const conditionIndex = ref(1);
const tradeIndex = ref(0);

const form = reactive({
	category_id: '',
	title: '',
	price: '',
	content: '',
	region_code: '',
	contact: ''
});
const regionText = ref('');
const showRegion = ref(false);
const imageList = ref([]);
const publishing = ref(false);
const imageTagPresets = IMAGE_TAG_PRESETS.secondhand;

const selectedCategoryName = computed(() => {
	const category = categories.value.find((item) => item.id === form.category_id);
	return category ? category.name : '';
});

onLoad(() => {
	if (isLoggedIn.value) {
		getCategories();
	}
});

onShow(() => {
	if (isLoggedIn.value && categories.value.length === 0) {
		getCategories();
	}
});

onUnload(() => {
	abortUploads();
});

function getCategories() {
	baseAPI.get('secondhand/getCategories')
		.then((res) => {
			if (res.code === 200) {
				categories.value = res.result || [];
			}
		})
		.catch(() => {});
}

function onCategoryChange(event) {
	const index = Number(event.detail.value);
	categoryIndex.value = index;
	form.category_id = categories.value[index]?.id || '';
}

function onConditionChange(event) {
	conditionIndex.value = Number(event.detail.value);
}

function onTradeModeChange(event) {
	tradeIndex.value = Number(event.detail.value);
}

function onRegionChange({ value, code }) {
	regionText.value = value || '';
	form.region_code = code || '';
	showRegion.value = false;
}

function handleLogin() {
	utils.doLogin();
}

function validateForm() {
	const title = form.title.trim();
	if (title.length < 2 || title.length > 30) {
		return '标题需为2-30个字';
	}
	if (!form.category_id) {
		return '请选择分类';
	}
	const priceNumber = Number(form.price);
	if (!form.price || Number.isNaN(priceNumber) || priceNumber <= 0 || priceNumber > 999999.99) {
		return '请输入正确的价格';
	}
	const priceCents = Math.round(priceNumber * 100);
	if (priceCents < 1 || priceCents > 99999999) {
		return '请输入正确的价格';
	}
	const content = form.content.trim();
	if (content.length < 5 || content.length > 1000) {
		return '物品描述需为5-1000个字';
	}
	if (imageList.value.length < 1 || imageList.value.length > 9) {
		return '请上传1-9张物品图片';
	}
	if (!form.region_code) {
		return '请选择所在地区';
	}
	const contact = form.contact.trim();
	if (contact.length < 2 || contact.length > 60) {
		return '联系方式需为2-60个字';
	}
	return { title, content, contact, priceCents };
}

async function onPublish() {
	if (publishing.value) {
		return;
	}
	const validated = validateForm();
	if (typeof validated === 'string') {
		uni.showToast({ title: validated, icon: 'none' });
		return;
	}

	publishing.value = true;
	uni.showLoading({ title: '发布中' });
	try {
		const images = [];
		const imageTags = {};
		for (const file of imageList.value) {
			const key = file.uploadedKey || await uploadImage(file);
			file.uploadedKey = key;
			images.push(key);
			const tags = normalizeImageTags(file.tags);
			if (tags.length) {
				imageTags[key] = tags;
			}
		}
		const payload = {
			category_id: form.category_id,
			title: validated.title,
			content: validated.content,
			price: validated.priceCents,
			condition_level: conditionOptions[conditionIndex.value].value,
			trade_mode: tradeModeOptions[tradeIndex.value].value,
			images,
			image_tags: imageTags,
			region_code: form.region_code,
			contact: validated.contact
		};
		const res = await baseAPI.post('secondhand/publish', payload);
		if (res.code === 200) {
			const item = res.result?.item || res.result || {};
			const status = Number(item.moderation_status);
			const messages = { 1: '发布成功', 0: '已提交，微信审核中', 2: '已提交，待人工复核', 3: '未通过审核', 4: '检测异常，未公开' };
			uni.showToast({ title: messages[status] || '已提交审核', icon: status === 1 ? 'success' : 'none' });
			setTimeout(() => {
				uni.redirectTo({ url: '/pages/secondhand/my' });
			}, 1200);
		} else if (res.code !== 400) {
			uni.showToast({ title: res.message || '发布失败，请稍后重试', icon: 'none' });
		}
	} catch (error) {
		console.error('发布闲置失败', error);
		uni.showToast({ title: error?.message || '发布失败，请稍后重试', icon: 'none' });
	} finally {
		uni.hideLoading();
		publishing.value = false;
	}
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
	padding-top: 220rpx;
}

.login-tip {
	font-size: 28rpx;
	color: #888;
}

.form-body {
	padding: 20rpx 24rpx;
}

.form-card {
	background: #fff;
	border-radius: 20rpx;
	padding: 8rpx 24rpx;
}

.form-item {
	padding: 22rpx 0;
	border-bottom: 1rpx solid #f2f3f5;
}

.form-item:last-child {
	border-bottom: none;
}

.form-label {
	display: block;
	font-size: 28rpx;
	font-weight: 600;
	color: #222;
	margin-bottom: 14rpx;
}

.required {
	color: #f5222d;
}

.input {
	height: 80rpx;
	padding: 0 20rpx;
	border-radius: 12rpx;
	background: #f7f8fa;
	font-size: 28rpx;
	color: #333;
	box-sizing: border-box;
}

.price-input-wrap {
	display: flex;
	align-items: center;
	background: #f7f8fa;
	border-radius: 12rpx;
	padding-left: 20rpx;
}

.price-symbol {
	font-size: 30rpx;
	color: #f5222d;
	font-weight: 600;
}

.price-input {
	flex: 1;
	background: transparent;
}

.picker-value {
	display: flex;
	align-items: center;
	justify-content: space-between;
	height: 80rpx;
	padding: 0 20rpx;
	border-radius: 12rpx;
	background: #f7f8fa;
	font-size: 28rpx;
	color: #333;
}

.picker-value.placeholder {
	color: #999;
}

.textarea {
	width: 100%;
	min-height: 240rpx;
	box-sizing: border-box;
	padding: 20rpx;
	border-radius: 12rpx;
	background: #f7f8fa;
	font-size: 28rpx;
	line-height: 1.6;
}

.word-count {
	margin-top: 8rpx;
	text-align: right;
	font-size: 22rpx;
	color: #999;
}

.tips-card {
	margin-top: 20rpx;
	padding: 24rpx;
	background: #fffbe6;
	border-radius: 20rpx;
}

.tips-title {
	font-size: 26rpx;
	font-weight: 600;
	color: #ad6800;
	margin-bottom: 10rpx;
}

.tips-line {
	font-size: 24rpx;
	color: #8c6b2f;
	line-height: 1.7;
}

.submit-wrap {
	margin-top: 28rpx;
}
</style>
