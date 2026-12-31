<template>
	<view class="page">
		<view v-if="!isLoggedIn" class="login-wrap">
			<t-icon name="user-circle" size="80rpx" color="#bbb" />
			<text class="login-tip">登录后才能发布招聘信息</text>
			<t-button theme="primary" @click="handleLogin">去登录</t-button>
		</view>

		<view v-else class="form-body">
			<view class="form-card">
				<view class="form-item">
					<text class="form-label">工作类型 <text class="required">*</text></text>
					<picker mode="selector" :range="typeLabels" :value="typeIndex" @change="onTypeChange">
						<view class="picker-value">
							{{ typeLabels[typeIndex] }}
							<t-icon name="arrow-right" size="28rpx" color="#bbb" />
						</view>
					</picker>
				</view>

				<view class="form-item">
					<text class="form-label">岗位类别 <text class="required">*</text></text>
					<picker mode="selector" :range="categoryLabels" :value="categoryIndex" @change="onCategoryChange">
						<view class="picker-value">
							{{ categoryLabels[categoryIndex] }}
							<t-icon name="arrow-right" size="28rpx" color="#bbb" />
						</view>
					</picker>
				</view>

				<view class="form-item">
					<text class="form-label">招聘标题 <text class="required">*</text></text>
					<input v-model="form.title" class="input" maxlength="30" placeholder="例如：招周末餐厅兼职服务员（2-30字）" />
				</view>

				<view class="form-item">
					<view class="two-col">
						<view class="col-item">
							<text class="form-label">招聘单位 <text class="required">*</text></text>
							<input v-model="form.company" class="input" maxlength="40" placeholder="例如：老街餐厅" />
						</view>
						<view class="col-item">
							<text class="form-label">工作地点 <text class="required">*</text></text>
							<input v-model="form.location" class="input" maxlength="40" placeholder="例如：县城中心广场附近" />
						</view>
					</view>
				</view>

				<view class="form-item">
					<view class="two-col">
						<view class="col-item">
							<text class="form-label">薪资方式 <text class="required">*</text></text>
							<picker mode="selector" :range="salaryUnitLabels" :value="salaryUnitIndex" @change="onSalaryUnitChange">
								<view class="picker-value">{{ salaryUnitLabels[salaryUnitIndex] }}</view>
							</picker>
						</view>
						<view class="col-item">
							<text class="form-label">薪资（元）{{ salaryUnitIndex === 3 ? '' : '*' }}</text>
							<input v-if="salaryUnitIndex !== 3" v-model="form.salary" class="input" type="digit" placeholder="例如：15" />
							<view v-else class="picker-value">薪资面议</view>
						</view>
					</view>
				</view>

				<view class="form-item">
					<view class="two-col">
						<view class="col-item">
							<text class="form-label">招聘人数 <text class="required">*</text></text>
							<picker mode="selector" :range="headcountLabels" :value="headcountIndex" @change="onHeadcountChange">
								<view class="picker-value">{{ headcountLabels[headcountIndex] }}</view>
							</picker>
						</view>
						<view class="col-item">
							<text class="form-label">工作时间</text>
							<input v-model="form.work_time" class="input" maxlength="60" placeholder="例如：周末 9:00-18:00" />
						</view>
					</view>
				</view>

				<view class="form-item">
					<text class="form-label">岗位说明 <text class="required">*</text></text>
					<textarea v-model="form.content" class="textarea" maxlength="2000" placeholder="岗位职责、任职要求、薪资结算方式、福利待遇等（10-2000字）" />
					<view class="word-count">{{ form.content.length }}/2000</view>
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
				<view class="tips-line">· 本功能仅提供本地招聘信息展示与撮合，不提供线上签约、工资代发或担保服务，请自行核实招聘单位与岗位信息。</view>
				<view class="tips-line">· 发布后需经管理员审核，审核通过后才会在招聘列表展示。</view>
				<view class="tips-line">· 禁止发布虚假招聘、传销、刷单或要求先交押金、培训费等信息，系统会对文字和图片进行安全检测。</view>
			</view>

			<view class="submit-wrap">
				<t-button theme="primary" block :loading="publishing" :disabled="publishing" @click="onPublish">
					发布招聘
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
	{ label: '兼职', value: 1 },
	{ label: '全职', value: 2 },
	{ label: '临时工', value: 3 }
];
const categoryOptions = [
	{ label: '餐饮服务', value: 1 },
	{ label: '零售促销', value: 2 },
	{ label: '教师家教', value: 3 },
	{ label: '司机物流', value: 4 },
	{ label: '文员客服', value: 5 },
	{ label: '技工普工', value: 6 },
	{ label: '其他', value: 7 }
];
const salaryUnitOptions = [
	{ label: '月薪', value: 1 },
	{ label: '日薪', value: 2 },
	{ label: '时薪', value: 3 },
	{ label: '面议', value: 4 }
];
const typeLabels = typeOptions.map((item) => item.label);
const categoryLabels = categoryOptions.map((item) => item.label);
const salaryUnitLabels = salaryUnitOptions.map((item) => item.label);
const typeIndex = ref(0);
const categoryIndex = ref(0);
const salaryUnitIndex = ref(0);
const headcountLabels = Array.from({ length: 20 }, (_, i) => `${i + 1}人`);
const headcountIndex = ref(0);
const imageList = ref([]);
const publishing = ref(false);
const imageTagPresets = IMAGE_TAG_PRESETS.job;

const form = reactive({
	title: '',
	company: '',
	location: '',
	salary: '',
	work_time: '',
	content: '',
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

function onCategoryChange(event) {
	categoryIndex.value = Number(event.detail.value);
}

function onSalaryUnitChange(event) {
	salaryUnitIndex.value = Number(event.detail.value);
	if (salaryUnitIndex.value === 3) {
		form.salary = '';
	}
}

function onHeadcountChange(event) {
	headcountIndex.value = Number(event.detail.value);
}

function validateForm() {
	const title = form.title.trim();
	if (title.length < 2 || title.length > 30) return '标题需为2-30个字';
	const company = form.company.trim();
	if (company.length < 2 || company.length > 40) return '招聘单位需为2-40个字';
	const location = form.location.trim();
	if (location.length < 2 || location.length > 40) return '工作地点需为2-40个字';
	const salaryUnit = salaryUnitOptions[salaryUnitIndex.value].value;
	let salary = 0;
	if (salaryUnit !== 4) {
		if (String(form.salary).trim() === '') return '请输入薪资';
		const salaryNumber = Number(form.salary);
		if (Number.isNaN(salaryNumber) || salaryNumber <= 0 || salaryNumber > 999999.99) return '请输入正确的薪资';
		salary = Math.round(salaryNumber * 100);
		if (salary < 1 || salary > 99999999) return '请输入正确的薪资';
	}
	const workTime = form.work_time.trim();
	if (workTime.length > 60) return '工作时间不能超过60个字';
	const content = form.content.trim();
	if (content.length < 10 || content.length > 2000) return '岗位说明需为10-2000个字';
	const contact = form.contact.trim();
	if (contact.length < 2 || contact.length > 60) return '联系方式需为2-60个字';
	return { title, company, location, content, contact, salary, salaryUnit, workTime };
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
			category: categoryOptions[categoryIndex.value].value,
			title: validated.title,
			company: validated.company,
			location: validated.location,
			salary: validated.salary,
			salary_unit: validated.salaryUnit,
			headcount: headcountIndex.value + 1,
			work_time: validated.workTime,
			content: validated.content,
			images,
			image_tags: imageTags,
			contact: validated.contact
		};
		const res = await baseAPI.post('job/publish', payload);
		if (res.code === 200) {
			const item = res.result?.item || res.result || {};
			const status = Number(item.moderation_status);
			const messages = { 1: '发布成功', 0: '已提交，微信审核中', 2: '已提交，待人工复核', 3: '未通过审核', 4: '检测异常，未公开' };
			uni.showToast({ title: messages[status] || '已提交审核', icon: status === 1 ? 'success' : 'none' });
			setTimeout(() => {
				uni.redirectTo({ url: '/pages/job/my' });
			}, 1200);
		} else if (res.code !== 400) {
			uni.showToast({ title: res.message || '发布失败，请稍后重试', icon: 'none' });
		}
	} catch (error) {
		console.error('发布招聘失败', error);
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
.tips-card { margin-top: 20rpx; padding: 24rpx; background: #f1f6ff; border-radius: 20rpx; }
.tips-title { font-size: 26rpx; font-weight: 600; color: #2c5fc9; margin-bottom: 10rpx; }
.tips-line { font-size: 23rpx; line-height: 1.7; color: #6d83a8; }
.submit-wrap { margin-top: 32rpx; }
</style>
