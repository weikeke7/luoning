<template>
	<view class="container agreement-page">
		<view v-if="loading" class="agreement-state">加载中...</view>
		<rich-text v-else-if="agreementData" :nodes="agreementData"></rich-text>
		<view v-else class="agreement-state">{{ errorMessage || '暂未配置相关内容' }}</view>
	</view>
</template>

<script setup>
import { onLoad, onShow } from '@dcloudio/uni-app';
import { ref } from 'vue';
import { baseAPI } from '@/api/index.js';

//页面公共变量
const agreementId = ref(null);
const agreementData = ref();
const loading = ref(true);
const errorMessage = ref('');
// 页面生命周期
onLoad((options) => {
	agreementId.value = String(options?.id || '1');
	setNavigationTitle(agreementId.value === '2' ? '隐私政策' : '用户协议');
	loadAgreement();
});
onShow(() => {});

// 页面函数
function loadAgreement() {
	loading.value = true;
	errorMessage.value = '';
	baseAPI
		.get('agreement/getAgreement', {
			id: agreementId.value
		})
		.then((res) => {
			if (!res || res.code !== 200 || !res.result) {
				errorMessage.value = res?.message || '暂未配置相关内容';
				return;
			}
			agreementData.value = res.result.content || '';
			if (res.result.title) {
				setNavigationTitle(res.result.title);
			}
		})
		.catch(() => {
			errorMessage.value = '内容加载失败，请稍后重试';
		})
		.finally(() => {
			loading.value = false;
		});
}

function setNavigationTitle(title) {
	uni.setNavigationBarTitle({ title });
}
</script>

<style lang="scss" scoped>
.agreement-page {
	box-sizing: border-box;
	padding: 24rpx 30rpx 40rpx;
}

.agreement-state {
	padding: 120rpx 0;
	color: #999;
	font-size: 28rpx;
	text-align: center;
}
</style>
