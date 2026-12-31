<template>
	<view class="container">
		<!-- 话题标题 -->
		<view class="title-wrap">
			<view class="title-label">话题标题</view>
			<t-input v-model:value="formData.title" :maxlength="30" placeholder="请输入话题标题" clearable />
		</view>

		<!-- 话题内容 -->
		<textarea class="textarea" v-model="formData.content" placeholder="分享你的经历，或提个问题..." />

		<!-- 图片上传 -->
		<view style="margin: 20rpx 0">
			<QImageUpload v-model="imageList" :max="9" :presets="imageTagPresets" />
		</view>

		<!-- 发布按钮 -->
		<t-button theme="primary" block @click="onPublish">发布话题</t-button>
	</view>
</template>

<script setup>
import { onLoad, onShow } from '@dcloudio/uni-app';
import { ref, reactive } from 'vue';
import { uploadImage } from '@/utils/upload.js';
import { baseAPI } from '@/api/index.js';
import { IMAGE_TAG_PRESETS, normalizeImageTags } from '@/utils/imageTags.js';
import QImageUpload from '@/components/q-image-upload/q-image-upload.vue';

//页面公共变量
const imageList = ref([]);
const imageTagPresets = IMAGE_TAG_PRESETS.discuss;

const formData = reactive({
	title: '',
	content: '',
	media: []
});

// 页面生命周期
onLoad(() => { });
onShow(() => { });

async function onPublish() {
	if (!formData.title.trim()) {
		uni.showToast({
			title: '请输入话题标题',
			icon: 'none'
		});
		return;
	}

	if (!formData.content.trim()) {
		uni.showToast({
			title: '请输入话题内容',
			icon: 'none'
		});
		return;
	}

	uni.showLoading({
		title: '发布中'
	});

	try {
		// 上传图片并记录每张图片的标签映射
		const media = [];
		const mediaTags = {};
		for (const file of imageList.value) {
			const imgKey = file.uploadedKey || await uploadImage(file);
			file.uploadedKey = imgKey;
			media.push(imgKey);
			const tags = normalizeImageTags(file.tags);
			if (tags.length) {
				mediaTags[imgKey] = tags;
			}
		}
		formData.media = media;
		const res = await baseAPI.post('discuss/publish', {
			title: formData.title,
			content: formData.content,
			media,
			media_tags: mediaTags
		});
		if (res.code === 200) {
			const item = res.result?.item || res.result || {};
			const status = Number(item.moderation_status);
			const messages = { 1: '发布成功', 0: '已提交，微信审核中', 2: '已提交，待人工复核', 3: '未通过审核', 4: '检测异常，未公开' };
			uni.showToast({ title: messages[status] || '已提交审核', icon: status === 1 ? 'success' : 'none' });

			setTimeout(() => {
				if (status === 1) uni.switchTab({ url: '/pages/discuss/index' });
				else uni.navigateBack();
			}, 1500);
		} else if (res.code !== 400) {
			uni.showToast({ title: res.message || '发布失败，请稍后重试', icon: 'none' });
		}
	} catch (error) {
		console.error('发布话题失败', error);
		uni.showToast({ title: error?.message || '发布失败，请稍后重试', icon: 'none' });
	} finally {
		uni.hideLoading();
	}
}
</script>

<style lang="scss" scoped>
.container {
	padding: 20rpx;
}

.title-wrap {
	margin-bottom: 30rpx;

	.title-label {
		font-size: 28rpx;
		color: #333;
		margin-bottom: 20rpx;
		font-weight: 500;
	}

	.title-input {
		width: 100%;
		padding: 20rpx;
		background-color: #f7f8fa;
		border-radius: 12rpx;
		font-size: 30rpx;
		border: none;
	}
}

.textarea {
	width: 100%;
	min-height: 300rpx;
	padding: 20rpx;
	background-color: #f7f8fa;
	border-radius: 12rpx;
	font-size: 28rpx;
	border: none;
	margin-bottom: 30rpx;
}
</style>
