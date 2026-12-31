<template>
	<view class="page">
		<view v-if="!isLoggedIn" class="login-wrap">
			<t-icon name="user-circle" size="80rpx" color="#bbb" />
			<text class="login-tip">登录后才能发布顺风车信息</text>
			<t-button theme="primary" @click="handleLogin">去登录</t-button>
		</view>

		<view v-else class="form-body">
			<view class="form-card">
				<view class="form-item">
					<text class="form-label">出行类型 <text class="required">*</text></text>
					<picker mode="selector" :range="typeLabels" :value="typeIndex" @change="onTypeChange">
						<view class="picker-value">
							{{ typeLabels[typeIndex] }}
							<t-icon name="arrow-right" size="28rpx" color="#bbb" />
						</view>
					</picker>
				</view>

				<view class="form-item">
					<text class="form-label">标题 <text class="required">*</text></text>
					<input v-model="form.title" class="input" maxlength="30" placeholder="例如：周末回洛阳，可带两人（2-30字）" />
				</view>

				<view class="form-item">
					<view class="two-col">
						<view class="col-item">
							<text class="form-label">出发地 <text class="required">*</text></text>
							<input v-model="form.depart" class="input" maxlength="30" placeholder="例如：郑州东站" />
						</view>
						<view class="col-item">
							<text class="form-label">目的地 <text class="required">*</text></text>
							<input v-model="form.destination" class="input" maxlength="30" placeholder="例如：洛阳市区" />
						</view>
					</view>
				</view>

				<view class="form-item">
					<text class="form-label">出发时间 <text class="required">*</text></text>
					<view class="two-col">
						<picker class="col-item" mode="date" :value="form.departDate" @change="onDateChange">
							<view class="picker-value">{{ form.departDate || '选择日期' }}</view>
						</picker>
						<picker class="col-item" mode="time" :value="form.departClock" @change="onTimeChange">
							<view class="picker-value">{{ form.departClock || '选择时间' }}</view>
						</picker>
					</view>
				</view>

				<view class="form-item">
					<view class="two-col">
						<view class="col-item">
							<text class="form-label">{{ typeIndex === 0 ? '可带座位数' : '乘车人数' }} <text class="required">*</text></text>
							<picker mode="selector" :range="seatLabels" :value="seatIndex" @change="onSeatChange">
								<view class="picker-value">{{ seatLabels[seatIndex] }}座</view>
							</picker>
						</view>
						<view class="col-item">
							<text class="form-label">费用（元）</text>
							<input v-model="form.fee" class="input" type="digit" placeholder="0 表示免费/面议" />
						</view>
					</view>
				</view>

				<view class="form-item">
					<text class="form-label">补充说明 <text class="required">*</text></text>
					<textarea v-model="form.content" class="textarea" maxlength="1000" placeholder="说明行程安排、是否可带货、注意事项等（5-1000字）" />
					<view class="word-count">{{ form.content.length }}/1000</view>
				</view>

				<view class="form-item">
					<text class="form-label">图片（可选，最多9张，可给图片加标签）</text>
					<QImageUpload v-model="imageList" :max="9" :presets="imageTagPresets" />
				</view>

				<view class="form-item">
					<text class="form-label">联系方式 <text class="required">*</text></text>
					<input v-model="form.contact" class="input" maxlength="60" placeholder="手机号 / 微信号等，仅登录用户可见" />
				</view>
			</view>

			<view class="tips-card">
				<view class="tips-title">发布提示</view>
				<view class="tips-line">· 本功能仅提供顺风车信息展示与撮合，不提供在线支付、担保交易或承运服务，请自行核实同行人员与车辆信息。</view>
				<view class="tips-line">· 发布后需经管理员审核，审核通过后才会在顺风车列表展示。</view>
				<view class="tips-line">· 禁止发布违法违规或虚假信息，系统会对文字和图片进行安全检测。</view>
			</view>

			<view class="submit-wrap">
				<t-button theme="primary" block :loading="publishing" :disabled="publishing" @click="onPublish">
					发布顺风车
				</t-button>
			</view>
		</view>
	</view>
</template>

<script setup>
import { computed, reactive, ref } from 'vue';
import { onLoad, onUnload } from '@dcloudio/uni-app';
import { baseAPI } from '@/api/index.js';
import { useUserStore } from '@/store/user';
import { abortUploads, uploadImage } from '@/utils/upload.js';
import utils from '@/utils/utils.js';
import { IMAGE_TAG_PRESETS, normalizeImageTags } from '@/utils/imageTags.js';
import QImageUpload from '@/components/q-image-upload/q-image-upload.vue';

const userStore = useUserStore();
const isLoggedIn = computed(() => !!userStore.token);

const typeOptions = [
	{ label: '车找人', value: 1 },
	{ label: '人找车', value: 2 }
];
const typeLabels = typeOptions.map((item) => item.label);
const typeIndex = ref(0);
const seatLabels = ['1', '2', '3', '4', '5', '6'];
const seatIndex = ref(1);
const imageList = ref([]);
const publishing = ref(false);
const imageTagPresets = IMAGE_TAG_PRESETS.ride;

const now = new Date();
const pad = (n) => String(n).padStart(2, '0');
const defaultDate = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
const defaultClock = `${pad(now.getHours())}:${pad(Math.min(59, now.getMinutes() + 30))}`;

const form = reactive({
	title: '',
	depart: '',
	destination: '',
	departDate: defaultDate,
	departClock: defaultClock,
	content: '',
	fee: '',
	contact: ''
});

onLoad(() => {
	if (isLoggedIn.value && !form.contact) {
		form.contact = '';
	}
});

onUnload(() => {
	abortUploads();
});

function handleLogin() {
	utils.doLogin();
}

function onTypeChange(event) {
	typeIndex.value = Number(event.detail.value);
}

function onSeatChange(event) {
	seatIndex.value = Number(event.detail.value);
}

function onDateChange(event) {
	form.departDate = event.detail.value;
}

function onTimeChange(event) {
	form.departClock = event.detail.value;
}

function validateForm() {
	const title = form.title.trim();
	if (title.length < 2 || title.length > 30) return '标题需为2-30个字';
	const depart = form.depart.trim();
	const destination = form.destination.trim();
	if (depart.length < 2 || depart.length > 30) return '出发地需为2-30个字';
	if (destination.length < 2 || destination.length > 30) return '目的地需为2-30个字';
	if (!form.departDate || !form.departClock) return '请选择出发日期和时间';
	const departTimestamp = new Date(`${form.departDate.replace(/-/g, '/')} ${form.departClock}:00`).getTime();
	if (!departTimestamp || departTimestamp <= Date.now()) return '出发时间必须晚于当前时间';
	const content = form.content.trim();
	if (content.length < 5 || content.length > 1000) return '补充说明需为5-1000个字';
	let fee = 0;
	if (String(form.fee).trim() !== '') {
		const feeNumber = Number(form.fee);
		if (Number.isNaN(feeNumber) || feeNumber < 0 || feeNumber > 999999.99) return '请输入正确的费用';
		fee = Math.round(feeNumber * 100);
		if (fee < 0 || fee > 99999999) return '请输入正确的费用';
	}
	const contact = form.contact.trim();
	if (contact.length < 2 || contact.length > 60) return '联系方式需为2-60个字';
	return { title, depart, destination, content, contact, fee, departTime: `${form.departDate} ${form.departClock}` };
}

async function onPublish() {
	if (publishing.value) return;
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
			if (tags.length) imageTags[key] = tags;
		}
		const payload = {
			type: typeOptions[typeIndex.value].value,
			title: validated.title,
			content: validated.content,
			depart: validated.depart,
			destination: validated.destination,
			depart_time: validated.departTime,
			seats: seatIndex.value + 1,
			fee: validated.fee,
			images,
			image_tags: imageTags,
			contact: validated.contact
		};
		const res = await baseAPI.post('ride/publish', payload);
		if (res.code === 200) {
			const item = res.result?.item || res.result || {};
			const status = Number(item.moderation_status);
			const messages = { 1: '发布成功', 0: '已提交，微信审核中', 2: '已提交，待人工复核', 3: '未通过审核', 4: '检测异常，未公开' };
			uni.showToast({ title: messages[status] || '已提交审核', icon: status === 1 ? 'success' : 'none' });
			setTimeout(() => {
				uni.redirectTo({ url: '/pages/ride/my' });
			}, 1200);
		} else if (res.code !== 400) {
			uni.showToast({ title: res.message || '发布失败，请稍后重试', icon: 'none' });
		}
	} catch (error) {
		console.error('发布顺风车失败', error);
		uni.showToast({ title: error?.message || '发布失败，请稍后重试', icon: 'none' });
	} finally {
		uni.hideLoading();
		publishing.value = false;
	}
}

</script>

<style lang="scss" scoped>
.page { min-height: 100vh; background: #f5f6f8; padding-bottom: 60rpx; }
.login-wrap { display: flex; flex-direction: column; align-items: center; gap: 24rpx; padding-top: 220rpx; }
.login-tip { font-size: 28rpx; color: #888; }
.form-body { padding: 20rpx 24rpx; }
.form-card { background: #fff; border-radius: 20rpx; padding: 8rpx 24rpx; }
.form-item { padding: 22rpx 0; border-bottom: 1rpx solid #f2f3f5; }
.form-item:last-child { border-bottom: none; }
.form-label { display: block; font-size: 28rpx; font-weight: 600; color: #222; margin-bottom: 14rpx; }
.required { color: #f5222d; }
.input { height: 80rpx; padding: 0 20rpx; border-radius: 12rpx; background: #f7f8fa; font-size: 28rpx; color: #333; box-sizing: border-box; width: 100%; }
.picker-value { display: flex; align-items: center; justify-content: space-between; height: 80rpx; padding: 0 20rpx; border-radius: 12rpx; background: #f7f8fa; font-size: 28rpx; color: #333; box-sizing: border-box; }
.two-col { display: flex; gap: 20rpx; }
.col-item { flex: 1; min-width: 0; }
.col-item .form-label { margin-top: 0; }
.textarea { width: 100%; min-height: 240rpx; box-sizing: border-box; padding: 20rpx; border-radius: 12rpx; background: #f7f8fa; font-size: 28rpx; line-height: 1.6; }
.word-count { margin-top: 8rpx; text-align: right; font-size: 22rpx; color: #999; }
.tips-card { margin-top: 20rpx; padding: 24rpx; background: #fff7ef; border-radius: 20rpx; }
.tips-title { font-size: 26rpx; font-weight: 600; color: #b35b1c; margin-bottom: 10rpx; }
.tips-line { font-size: 23rpx; line-height: 1.7; color: #a0785a; }
.submit-wrap { margin-top: 32rpx; }
</style>
