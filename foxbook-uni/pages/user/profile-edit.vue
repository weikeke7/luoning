<template>
	<view class="page-container">
		<!-- 个人信息列表 -->
		<view class="info-list">
			<!-- 头像 -->
			<view class="info-item">
				<text class="item-label">头像</text>
				<view class="item-right">
					<button class="reset-button avatar-wrapper" :open-type="nativeChooseAvatar ? 'chooseAvatar' : ''" @chooseavatar="onChooseAvatar" @click="onAvatarButtonClick">
						<image
							v-if="avatarSrc"
							class="avatar-img"
							:src="avatarSrc"
							mode="aspectFill"
							@error="onAvatarError"
						/>
					</button>
					<t-icon name="chevron-right" size="16px" color="#c8c9cc" />
				</view>
			</view>

			<view class="info-item">
				<text class="item-label">用户ID</text>
				<view class="item-right">
					<text class="item-value">{{ userInfo.sn || '未设置' }}</text>
				</view>
			</view>

			<view class="info-item" @click="editField('nickname', '昵称', userInfo.nickname, 'text')">
				<text class="item-label">昵称</text>
				<view class="item-right">
					<text class="item-value">{{ userInfo.nickname || '未设置' }}</text>
					<t-icon name="chevron-right" size="16px" color="#c8c9cc" />
				</view>
			</view>


			<view class="info-item" @click="showGender = true">
				<text class="item-label">性别</text>
				<view class="item-right">
					<text class="item-value">{{ genderText }}</text>
					<t-icon name="chevron-right" size="16px" color="#c8c9cc" />
				</view>
			</view>

			<view class="info-item" @click="openBirthdayPicker">
				<text class="item-label">生日</text>
				<view class="item-right">
					<text class="item-value">{{ formatBirthdayDisplay() }}</text>
					<t-icon name="chevron-right" size="16px" color="#c8c9cc" />
				</view>
			</view>

			<view class="info-item" @click="showRegion = true">
				<text class="item-label">地区</text>
				<view class="item-right">
					<text class="item-value">{{ userInfo.region || '未设置' }}</text>
					<t-icon name="chevron-right" size="16px" color="#c8c9cc" />
				</view>
			</view>

			<view class="info-item" @click="editField('introduction', '个人简介', userInfo.introduction, 'textarea')">
				<text class="item-label">个人简介</text>
				<view class="item-right">
					<text class="item-value">{{ userInfo.introduction || '未设置' }}</text>
					<t-icon name="chevron-right" size="16px" color="#c8c9cc" />
				</view>
			</view>
		</view>

		<view class="logout-section">
			<t-button theme="danger" variant="outline" block @click="handleLogout">退出登录</t-button>
		</view>

		<!-- 性别选择器 -->
		<t-picker
			v-model:visible="showGender"
			:value="[Number(userInfo.gender || 0)]"
			title="性别"
			@confirm="onGenderConfirm"
		>
			<t-picker-item :options="genderOptions" />
		</t-picker>

		<!-- 日期选择器 -->
		<t-date-time-picker
			v-model:value="dateValue"
			v-model:visible="showDate"
			:start="birthdayMin"
			:end="birthdayMax"
			mode="date"
			format="YYYY-MM-DD"
			title="生日"
			auto-close
			@confirm="onDateConfirm"
		/>


		<q-region-cascader
			v-model:visible="showRegion"
			:model-value="userInfo.region || ''"
			:level="3"
			@change="onRegionChange"
		/>

		<!-- 编辑弹窗 -->
		<t-popup v-model:visible="showEditPopup" placement="bottom" :close-on-overlay-click="false">
			<view class="edit-popup">
				<view class="drag-indicator"></view>
				<view class="popup-header">
					<view class="close-btn" @click="cancelEdit">
						<text>✕</text>
					</view>
				</view>
				<view class="popup-content">
					<view class="input-container">
						<text class="input-label">{{ editTitle }}</text>
						<!-- 昵称 -->
						<t-input
							v-if="editField_ == 'nickname'"
							type="nickname"
							v-model:value="editValue"
							:placeholder="editPlaceholder"
							:maxlength="getMaxLength()"
							clearable
							:status="inputError ? 'error' : 'default'"
							:tips="inputError ? errorMessage : ''"
							@change="validateInput"
						/>
						<t-input
							v-else-if="editType !== 'textarea'"
							v-model:value="editValue"
							:placeholder="editPlaceholder"
							:maxlength="getMaxLength()"
							clearable
							:status="inputError ? 'error' : 'default'"
							:tips="inputError ? errorMessage : ''"
							@change="validateInput"
						/>
						<t-textarea
							v-else
							v-model:value="editValue"
							:placeholder="editPlaceholder"
							:maxlength="getMaxLength()"
							indicator
							autosize
							bordered
						/>
					</view>
				</view>
				<view class="popup-footer">
					<view class="btn-group">
						<view class="cancel-btn" @click="cancelEdit">
							<text>取消</text>
						</view>
						<view class="confirm-btn" :class="{ disabled: !canConfirm }" @click="confirmEdit">
							<text>确定</text>
						</view>
					</view>
				</view>
			</view>
		</t-popup>
	</view>
</template>

<script setup>
import { onLoad, onShow } from '@dcloudio/uni-app';
import { ref, computed, watch } from 'vue';
import { baseAPI } from '@/api/index.js';
import { uploadImage, canUseWechatChooseAvatar, chooseAvatarImage } from '@/utils/upload.js';
import { useUserStore } from '@/store/user';
import utils from '@/utils/utils.js';

//页面公共变量
const userStore = useUserStore();
const nativeChooseAvatar = canUseWechatChooseAvatar();
const birthdayMin = new Date(1900, 0, 1).getTime();
const birthdayMax = Date.now();
const userInfo = ref({});
const avatarLoadError = ref(false);
const showGender = ref(false);
const showDate = ref(false);
const showRegion = ref(false);
const showEditPopup = ref(false);
const editField_ = ref('');
const editTitle = ref('');
const editValue = ref('');
const editType = ref('input');
const dateValue = ref('');
const inputError = ref(false);
const errorMessage = ref('');
const editPlaceholder = ref('');

const genderOptions = [
	{ label: '未知', value: 0 },
	{ label: '男', value: 1 },
	{ label: '女', value: 2 }
];

const genderText = computed(() => {
	return genderOptions.find((item) => item.value === Number(userInfo.value.gender || 0))?.label || '未知';
});

const avatarSrc = computed(() => {
	return avatarLoadError.value ? '' : utils.getAvatarPath(userInfo.value.avatar);
});

watch(
	() => userInfo.value.avatar,
	() => {
		avatarLoadError.value = false;
	}
);

// 计算属性
const canConfirm = computed(() => {
	const value = editValue.value;
	const field = editField_.value;

	// 如果有验证错误，不能确认
	if (inputError.value) {
		return false;
	}

	// 根据不同字段进行验证
	switch (field) {
		case 'nickname':
			// 昵称必须有值且不为空
			return value && value.trim().length > 0;
		case 'introduction':
			// 个人简介允许清空，后端会保存为 NULL。
			return true;
		default:
			// 其他字段必须有值
			return value && value.trim().length > 0;
	}
});

// 获取最大长度限制
function getMaxLength() {
	switch (editField_.value) {
		case 'nickname':
			return 24;
		case 'introduction':
			return 100;
		default:
			return 50;
	}
}

// 页面生命周期
onLoad(() => {
	getUserInfo();
});

onShow(() => {});

// 页面函数
function getUserInfo() {
	baseAPI.get('user/getInfo').then((res) => {
		if (res.code === 200) {
			userInfo.value = res.result;
			// 设置生日默认值为13位数字时间戳
			if (userInfo.value.birthday) {
				dateValue.value = new Date(userInfo.value.birthday + 'T00:00:00').getTime();
			}
		}
	});
}

function formatBirthdayDisplay() {
	return userInfo.value.birthday || '未设置';
}

function openBirthdayPicker() {
	dateValue.value = userInfo.value.birthday
		? new Date(userInfo.value.birthday + 'T00:00:00').getTime()
		: Date.now();
	showDate.value = true;
}

function editField(field, title, value, type = 'input') {
	editField_.value = field;
	editTitle.value = title;
	editValue.value = value || '';
	editType.value = type;
	inputError.value = false;
	errorMessage.value = '';

	// 设置占位符文本
	switch (field) {
		case 'nickname':
			editPlaceholder.value = '请输入昵称（2-24个字符）';
			break;
		case 'introduction':
			editPlaceholder.value = '请输入个人简介';
			break;
		default:
			editPlaceholder.value = '请输入内容';
			break;
	}

	showEditPopup.value = true;
}

function cancelEdit() {
	showEditPopup.value = false;
	editValue.value = '';
	inputError.value = false;
	errorMessage.value = '';
	editPlaceholder.value = '';
}

function validateInput() {
	inputError.value = false;
	errorMessage.value = '';

	const value = editValue.value;
	const field = editField_.value;

	switch (field) {
		case 'nickname':
			if (!value || value.trim().length === 0) {
				inputError.value = true;
				errorMessage.value = '昵称不能为空';
			} else if (value.length < 2) {
				inputError.value = true;
				errorMessage.value = '昵称长度不能少于2个字符';
			} else if (value.length > 24) {
				inputError.value = true;
				errorMessage.value = '昵称长度不能超过24个字符';
			}
			break;
	}
}

function confirmEdit() {
	validateInput();

	if (inputError.value) {
		return;
	}

	if (!canConfirm.value) {
		return;
	}

	updateProfile(editField_.value, editValue.value);
}

function onGenderConfirm({ value }) {
	showGender.value = false;
	updateProfile('gender', Number(value[0]));
}

function onDateConfirm({ value }) {
	showDate.value = false;

	// 将时间戳转换为日期字符串格式 YYYY-MM-DD
	const date = new Date(value);
	const year = date.getFullYear();
	const month = String(date.getMonth() + 1).padStart(2, '0');
	const day = String(date.getDate()).padStart(2, '0');
	const dateStr = `${year}-${month}-${day}`;

	// 提交更新
	updateProfile('birthday', dateStr);
}

function onRegionChange({ value, code }) {
	showRegion.value = false;
	updateProfile('region', value, {
		region_code: code
	});
}

async function uploadAvatarFile(url) {
	if (!url) {
		return;
	}
	try {
		const avatar = await uploadImage({ url });
		updateProfile('avatar', avatar);
	} catch (error) {
		// uploadImage 已提示上传失败，这里避免未处理的 Promise 异常
	}
}

async function onChooseAvatar(e) {
	await uploadAvatarFile(e?.detail?.avatarUrl);
}

async function chooseAvatarFromImage() {
	let url = '';
	try {
		url = await chooseAvatarImage();
	} catch (error) {
		if (!/cancel/i.test(error?.errMsg || '')) {
			uni.showToast({
				title: '选择图片失败',
				icon: 'none'
			});
		}
		return;
	}
	await uploadAvatarFile(url);
}

function onAvatarButtonClick() {
	if (!nativeChooseAvatar) {
		chooseAvatarFromImage();
	}
}

function onAvatarError() {
	avatarLoadError.value = true;
}

function handleLogout() {
	uni.showModal({
		title: '退出登录',
		content: '确定要退出当前账号吗？',
		confirmText: '退出',
		confirmColor: '#d54941',
		success: ({ confirm }) => {
			if (!confirm) {
				return;
			}

			userStore.logout();
			uni.switchTab({
				url: '/pages/my/index'
			});
		}
	});
}

function updateProfile(field, value, extra = {}) {
	const loadingTitle = field === 'avatar' ? '保存中...' : '更新中...';

	uni.showLoading({
		title: loadingTitle,
		mask: true
	});

	baseAPI
		.post('user/updateProfile', {
			field,
			value,
			...extra
		})
		.then((res) => {
			if (res.code !== 200) {
				uni.showToast({
					title: res.message || '更新失败',
					icon: 'none'
				});
				return;
			}

			userInfo.value = res.result;
			userStore.setUserInfo(res.result);

			uni.showToast({
				title: '更新成功',
				icon: 'none'
			});

			if (showEditPopup.value) {
				showEditPopup.value = false;
				editValue.value = '';
				inputError.value = false;
				errorMessage.value = '';
			}
		})
		.catch(() => {
			uni.showToast({
				title: '更新失败，请稍后重试',
				icon: 'none'
			});
		})
		.finally(() => {
			uni.hideLoading();
		});
}
</script>

<style lang="scss" scoped>
.page-container {
	min-height: 100vh;
	background: #f5f5f5;
	padding: 20rpx;
}

.info-list {
	background: #fff;
	border-radius: 16rpx;
	overflow: hidden;
}

.logout-section {
	margin-top: 40rpx;
}

.info-item {
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 32rpx;
	border-bottom: 1rpx solid #f5f5f5;

	&:last-child {
		border-bottom: none;
	}

	&:active {
		background: #f8f8f8;
	}
}

.item-label {
	font-size: 32rpx;
	color: #333;
	font-weight: 500;
}

.item-right {
	display: flex;
	align-items: center;
	gap: 16rpx;
	flex: 1;
	justify-content: flex-end;
}

.item-value {
	font-size: 30rpx;
	color: #666;
	max-width: 400rpx;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	text-align: right;
}

.avatar-wrapper {
	position: relative;
	width: 80rpx;
	height: 80rpx;
	border-radius: 50%;
	overflow: hidden;
	background: #e5e7eb;
}

.avatar-img {
	width: 100%;
	height: 100%;
	display: block;
}

.upload-mask {
	position: absolute;
	top: 0;
	left: 0;
	right: 0;
	bottom: 0;
	background: rgba(255, 255, 255, 0.8);
	display: flex;
	align-items: center;
	justify-content: center;
	border-radius: 50%;
}

// 编辑弹窗 - 全新现代化设计
.edit-popup {
	background: #fff;
	border-radius: 32rpx 32rpx 0 0;
	overflow: hidden;
	max-height: 85vh;
	position: relative;
}

.drag-indicator {
	position: absolute;
	top: 16rpx;
	left: 50%;
	transform: translateX(-50%);
	width: 60rpx;
	height: 6rpx;
	background: #e0e0e0;
	border-radius: 3rpx;
	z-index: 1;
}

.popup-header {
	display: flex;
	align-items: flex-start;
	justify-content: flex-end;
	padding: 48rpx 32rpx 24rpx;
	border-bottom: 1rpx solid #f8f8f8;
}

.close-btn {
	width: 56rpx;
	height: 56rpx;
	background: #f5f5f5;
	border-radius: 50%;
	display: flex;
	align-items: center;
	justify-content: center;
	transition: all 0.2s ease;

	&:active {
		background: #e8e8e8;
		transform: scale(0.9);
	}
}

.popup-content {
	padding: 32rpx;
}

.input-container {
	.input-label {
		font-size: 30rpx;
		font-weight: 600;
		color: #333;
		margin-bottom: 16rpx;
		display: block;
	}
}

.popup-footer {
	padding: 24rpx 32rpx 40rpx;
	background: #fff;
}

.btn-group {
	display: flex;
	gap: 20rpx;

	.cancel-btn,
	.confirm-btn {
		flex: 1;
		height: 88rpx;
		border-radius: 22rpx;
		display: flex;
		align-items: center;
		justify-content: center;
		font-size: 32rpx;
		font-weight: 600;
		transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
		position: relative;
		overflow: hidden;

		&::before {
			content: '';
			position: absolute;
			top: 0;
			left: 0;
			right: 0;
			bottom: 0;
			background: currentColor;
			opacity: 0;
			transition: opacity 0.2s ease;
		}

		&:active::before {
			opacity: 0.1;
		}

		text {
			position: relative;
			z-index: 1;
		}
	}

	.cancel-btn {
		background: #f8f9fa;
		color: #6c757d;
		border: 2rpx solid #e9ecef;

		&:active {
			background: #e9ecef;
			transform: translateY(2rpx);
		}
	}

	.confirm-btn {
		background: $-color-theme;
		box-shadow: 0 8rpx 24rpx rgba(15, 220, 120, 0.3);

		&:active {
			transform: translateY(2rpx);
			box-shadow: 0 4rpx 12rpx rgba(15, 220, 120, 0.4);
		}

		&.disabled {
			background: #e5e7eb;
			color: #9ca3af;
			box-shadow: none;

			&:active {
				transform: none;
			}

			&::before {
				display: none;
			}
		}
	}
}
</style>
