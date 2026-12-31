<template>
	<view v-if="visible" class="moderation-status" :class="`status-${status}`">
		<text>{{ label }}</text>
		<text v-if="reason" class="reason">：{{ reason }}</text>
		<t-button v-if="canRetry" size="extra-small" variant="outline" class="retry-button" :loading="retrying" :disabled="retrying" @click.stop="retry">重新检测</t-button>
	</view>
</template>

<script setup>
import { computed, ref } from 'vue';
import { baseAPI } from '@/api/index.js';

const props = defineProps({
	status: { type: [Number, String], default: null },
	reason: { type: String, default: '' },
	type: { type: String, default: '' },
	id: { type: [Number, String], default: '' }
});
const emit = defineEmits(['updated']);

const labels = {
	0: '微信审核中',
	1: '审核通过',
	2: '待人工复核',
	3: '审核未通过',
	4: '检测异常，未公开'
};
const status = computed(() => (props.status === null || props.status === undefined || props.status === '' ? null : Number(props.status)));
const visible = computed(() => status.value !== null && Object.prototype.hasOwnProperty.call(labels, status.value));
const label = computed(() => labels[status.value] || '');
const canRetry = computed(() => status.value === 4 && !!props.type && !!props.id);
const retrying = ref(false);

async function retry() {
	if (!canRetry.value || retrying.value) return;
	retrying.value = true;
	try {
		const res = await baseAPI.post('contentModeration/retry', { type: props.type, id: props.id });
		if (res.code !== 200) {
			uni.showToast({ title: res.message || '重新检测失败', icon: 'none' });
			return;
		}
		const item = res.result?.item || res.result || {};
		emit('updated', item);
		const nextStatus = Number(item.moderation_status);
		const messages = { 0: '已重新提交，微信审核中', 1: '审核通过', 2: '待人工复核', 3: '未通过审核', 4: '检测异常，未公开' };
		uni.showToast({ title: messages[nextStatus] || '已重新提交检测', icon: nextStatus === 1 ? 'success' : 'none' });
	} catch (error) {
		uni.showToast({ title: error?.message || '重新检测失败', icon: 'none' });
	} finally {
		retrying.value = false;
	}
}
</script>

<style lang="scss" scoped>
.moderation-status { margin-top: 8rpx; font-size: 22rpx; color: #8a9696; }
.status-1 { color: #1b9a72; }
.status-2, .status-0 { color: #b7791f; }
.status-3, .status-4 { color: #d34b4b; }
.reason { word-break: break-all; }
.retry-button { margin-left: 12rpx; vertical-align: middle; }
</style>
