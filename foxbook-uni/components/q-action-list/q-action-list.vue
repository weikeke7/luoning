<template>
	<view>
		<navigator :url="`/pages/post/detail?id=${item.post.id}`" v-for="item in list" :key="item.id"
			class="post-item">
			<!-- 头部：操作时间 -->
			<view class="action-info">
				<text class="time">{{ formatRelativeTime(item.post.created_at) }}</text>
				<text class="action-type" v-if="actionType">{{ actionType }}</text>
			</view>

			<!-- 帖子内容 -->
			<view class="post-content">
				<view class="title" v-if="item.post.title">{{ item.post.title }}</view>
				<t-text v-if="item.post.content" :content="getPreviewText(item.post)" :ellipsis="{ row: 3 }"
					custom-style="font-size:32rpx;color:#000;line-height:1.7;" />
				
				<!-- 媒体内容 -->
				<view v-if="item.post.media && item.post.media.length > 0" class="media-container">
					<!-- 1张图片：大图显示 -->
					<view v-if="item.post.media.length === 1" class="media-single">
						<image :src="utils.imgPath(item.post.media[0])" @click.stop="utils.previewImage(item.post.media)"
							class="media-single-image" mode="aspectFill"></image>
						<QImageTags :tags="getImageTags(item.post.media_tags, item.post.media[0])" :limit="1" />
					</view>
					<!-- 2张图片：并排显示 -->
					<view v-else-if="item.post.media.length === 2" class="media-double">
						<view v-for="(media, index) in item.post.media" :key="index" class="media-cell media-double-cell">
							<image @click.stop="utils.previewImage(item.post.media, index)" :src="utils.imgPath(media)"
								class="media-double-image" mode="aspectFill"></image>
							<QImageTags :tags="getImageTags(item.post.media_tags, media)" :limit="1" />
						</view>
					</view>
					<!-- 3张及以上：网格布局 -->
					<view v-else class="media-grid">
						<view v-for="(media, index) in item.post.media" :key="index" class="media-cell media-grid-cell">
							<image @click.stop="utils.previewImage(item.post.media, index)" :src="utils.imgPath(media)"
								class="media-grid-image" mode="aspectFill"></image>
							<QImageTags :tags="getImageTags(item.post.media_tags, media)" :limit="1" />
						</view>
					</view>
				</view>

				<!-- footer -->
				<view class="footer">
					<view class="count-item">
						<t-icon name="browse" size="32rpx" />
						<view class="number">{{ item.post.view_count || 0 }}</view>
					</view>
					<view class="count-item">
						<t-icon name="chat" size="32rpx" />
						<view class="number">{{ item.post.comment_count || 0 }}</view>
					</view>
					<view class="count-item">
						<t-icon :name="item.post.is_liked ? 'heart-filled' : 'heart'"
							:color="item.post.is_liked ? '#ff4757' : '#999'" size="32rpx" />
						<view class="number">{{ item.post.like_count || 0 }}</view>
					</view>
				</view>
			</view>
		</navigator>

		<!-- 加载状态 -->
		<q-loadmore :list="list" :status="loadStatus" />
	</view>
</template>

<script setup>
import { formatRelativeTime } from '@/utils/timeFormat.js';
import utils from '@/utils/utils.js';
import { getImageTags } from '@/utils/imageTags.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';
import { usePostMetricsSync } from '@/utils/postMetricsSync.js';

const props = defineProps({
	list: {
		type: Array,
		default: () => []
	},
	loadStatus: {
		type: String,
		default: 'loading'
	},
	// 可选：传入操作类型文本，如 "收藏于"
	actionType: {
		type: String,
		default: ''
	}
});
usePostMetricsSync(() => props.list.map(item => item.post));

function getPreviewText(post) {
	const content = post?.content || '';
	if (!looksLikeMarkdown(content)) {
		return content;
	}

	return content
		.replace(/```[\s\S]*?```/g, ' ')
		.replace(/^#{1,6}\s+/gm, '')
		.replace(/^>\s?/gm, '')
		.replace(/^([-*+]|\d+\.)\s+/gm, '')
		.replace(/!\[(.*?)\]\((.*?)\)/g, '$1')
		.replace(/\[(.*?)\]\((.*?)\)/g, '$1')
		.replace(/[*_`>#-]/g, ' ')
		.replace(/\s+/g, ' ')
		.trim();
}

function looksLikeMarkdown(content) {
	return /```[\s\S]*?```/.test(content)
		|| /^#{1,6}\s+/m.test(content)
		|| /^>\s?/m.test(content)
		|| /^([-*+]|\d+\.)\s+/m.test(content)
		|| /!\[[^\]]*\]\(([^)]+)\)/.test(content)
		|| /\[[^\]]+\]\(([^)]+)\)/.test(content)
		|| /`[^`\n]+`/.test(content)
		|| /(\*\*|__)\S[\s\S]*?\1/.test(content);
}
</script>

<style lang="scss" scoped>
.post-item {
	background: #fff;
	padding: $base-spacing;
	margin-bottom: 20rpx;
	border-bottom: 1px solid #f5f5f5;
}

.action-info {
	display: flex;
	align-items: center;
	margin-bottom: 16rpx;
	font-size: 24rpx;
	color: #999;
	
	.time {
		margin-right: 10rpx;
	}
}

.post-content {
	// margin-left: 0; // Removed left margin since we removed avatar
	
	.title {
		color: #000;
		margin-bottom: 10rpx;
		font-weight: bold;
		font-size: 30rpx;
	}
}

.media-container {
	margin-top: 16rpx;
}

/* 1张图片：大图显示 */
.media-single {
	width: 60%;
	position: relative;
	overflow: hidden;
	border-radius: 10rpx;
}

.media-single-image {
	width: 100%;
	height: 400rpx;
	border-radius: 10rpx;
	object-fit: cover;
	background-color: #f5f5f5;
}

/* 2张图片：并排显示 */
.media-double {
	display: flex;
	gap: 10rpx;
}

.media-double-image {
	flex: 1;
	height: 240rpx;
	border-radius: 10rpx;
	object-fit: cover;
}

.media-cell {
	position: relative;
	overflow: hidden;
	border-radius: 10rpx;
}

.media-double-cell {
	flex: 1;
	min-width: 0;
	height: 240rpx;
}

.media-double-cell .media-double-image {
	display: block;
	width: 100%;
	height: 100%;
}

/* 3张及以上：网格布局 */
.media-grid {
	display: grid;
	grid-template-columns: repeat(3, 1fr);
	gap: 10rpx;
}

.media-grid-image {
	width: 100%;
	height: 180rpx;
	border-radius: 10rpx;
}

.media-grid-cell {
	width: 100%;
	height: 180rpx;
}

.media-grid-cell .media-grid-image {
	display: block;
	width: 100%;
	height: 100%;
}

.footer {
	display: flex;
	margin-top: 20rpx;
	justify-content: flex-start;

	.count-item {
		display: flex;
		align-items: center;
		margin-right: 40rpx;
		font-size: 24rpx;
		color: #999;

		.number {
			margin-left: 6rpx;
		}
	}
}
</style>
