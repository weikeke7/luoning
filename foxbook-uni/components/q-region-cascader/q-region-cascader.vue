<template>
	<t-cascader
		:visible="visible"
		:value="selectedCode"
		:options="options"
		:title="title"
		:placeholder="placeholder"
		@pick="handlePick"
		@change="handleChange"
		@close="handleClose"
	/>
</template>

<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { baseAPI } from '@/api/index.js';

const props = defineProps({
	modelValue: {
		type: String,
		default: ''
	},
	visible: {
		type: Boolean,
		default: false
	},
	level: {
		type: [Number, String],
		default: 3,
		validator: (value) => [1, 2, 3, 4, 5].includes(Number(value))
	},
	title: {
		type: String,
		default: '选择地区'
	},
	placeholder: {
		type: String,
		default: '请选择'
	}
});

const emit = defineEmits(['update:modelValue', 'update:visible', 'change', 'error']);
const options = ref([]);
const selectedCode = ref('');
const loadingParents = new Set();
let requestVersion = 0;
let loadingCount = 0;

const selectedLevel = computed(() => Math.min(5, Math.max(1, Number(props.level) || 3)));

watch(
	() => props.visible,
	(visible) => {
		if (!visible) {
			requestVersion += 1;
			return;
		}

		selectedCode.value = '';
		options.value = [];
		loadRootOptions();
	},
	{ immediate: true }
);

function beginLoading() {
	loadingCount += 1;
	if (loadingCount === 1) {
		uni.showLoading({
			title: '加载中...',
			mask: true
		});
	}
}

function endLoading() {
	loadingCount = Math.max(0, loadingCount - 1);
	if (loadingCount === 0) {
		uni.hideLoading();
	}
}

function mapOption(item) {
	const canContinue = Number(item.level) < selectedLevel.value && Boolean(item.has_children);

	return {
		value: String(item.value),
		label: String(item.label),
		level: Number(item.level),
		hasChildren: Boolean(item.has_children),
		...(canContinue ? { children: [] } : {})
	};
}

async function fetchChildren(parentCode) {
	const response = await baseAPI.get('region/getChildren', {
		parent_code: parentCode
	});

	if (response.code !== 200) {
		throw new Error(response.message || '地区加载失败');
	}

	return (response.result || []).map(mapOption);
}

async function loadRootOptions() {
	const version = ++requestVersion;
	beginLoading();

	try {
		const items = await fetchChildren('0');
		if (version === requestVersion && props.visible) {
			options.value = items;
		}
	} catch (error) {
		handleLoadError(error);
	} finally {
		endLoading();
	}
}

function findOption(items, value) {
	for (const item of items) {
		if (item.value === String(value)) {
			return item;
		}
		if (Array.isArray(item.children)) {
			const child = findOption(item.children, value);
			if (child) {
				return child;
			}
		}
	}

	return null;
}

async function handlePick({ value }) {
	const version = requestVersion;
	const option = findOption(options.value, value);
	if (
		!option ||
		option.level >= selectedLevel.value ||
		!option.hasChildren ||
		!Array.isArray(option.children) ||
		option.children.length > 0 ||
		loadingParents.has(option.value)
	) {
		return;
	}

	loadingParents.add(option.value);
	beginLoading();

	try {
		const children = await fetchChildren(option.value);
		if (version !== requestVersion || !props.visible) {
			return;
		}
		option.children.splice(0, option.children.length, ...children);
		// 替换根数组以确保各小程序端都能触发 Cascader 的深度监听。
		options.value = [...options.value];
	} catch (error) {
		handleLoadError(error);
	} finally {
		loadingParents.delete(option.value);
		endLoading();
	}
}

function handleChange({ value, selectedOptions = [] }) {
	const regionText = selectedOptions.map((item) => item.label).join('');
	const detail = {
		value: regionText,
		code: String(value),
		level: selectedOptions.length,
		selectedOptions
	};

	selectedCode.value = String(value);
	emit('update:modelValue', regionText);
	emit('change', detail);
}

function handleClose() {
	emit('update:visible', false);
}

function handleLoadError(error) {
	const message = error?.message || '地区加载失败，请稍后重试';
	uni.showToast({
		title: message,
		icon: 'none'
	});
	emit('error', error);
}

onUnmounted(() => {
	requestVersion += 1;
	loadingParents.clear();
	if (loadingCount > 0) {
		loadingCount = 0;
		uni.hideLoading();
	}
});
</script>
