<template>
	<view>
		<navigator :url="`/pages/post/detail?id=${post.id}`" v-for="post in postList" :key="post.id" class="post-item" hover-class="none">
			<!-- 用户信息 -->
			<view class="user-info" :class="{ 'user-info--without-author': !showAuthor }">
				<view v-if="showAuthor" class="avatar-action" @click.stop="onAvatar(post)">
					<t-avatar
						class="avatar"
						size="80rpx"
						shape="circle"
						custom-style="--td-avatar-bg-color: #f2f3f5; --td-avatar-content-color: #8c8c8c; border: 1rpx solid #f0f0f0;"
						:image="getPostAvatarImage(post)"
						@error="handleAvatarError(post)"
					>
						U
					</t-avatar>
				</view>
					<view class="user-details">
					<view v-if="showAuthor || post.is_top === 1" class="nickname-row">
						<text v-if="showAuthor" class="nickname" :style="{ color: utils.getUserAuthColor(post.user) }">{{ post.user.nickname }}</text>
						<t-icon
							v-if="showAuthor && utils.getUserAuthColor(post.user)"
							:name="utils.userAuthIconName"
							:color="utils.getUserAuthColor(post.user)"
							size="28rpx"
						/>
						<text v-if="post.is_top === 1" class="top-badge">置顶</text>
					</view>
						<text class="time">{{ formatRelativeTime(post.created_at) }}</text>
						<QModerationStatus v-if="!showAuthor && String(post.user_id) === String(userStore.userInfo?.id)" :status="post.moderation_status" :reason="post.moderation_reason" type="post" :id="post.id" @updated="onModerationUpdated(post, $event)" />
					</view>
			</view>
			<!-- 帖子内容 -->
			<view class="post-content" :class="{ 'post-content--without-author': !showAuthor }">
				<view class="title">
					<text>{{ post.title }}</text>
				</view>
				<t-text :content="getPreviewText(post)" :ellipsis="{ row: 3 }" custom-style="font-size:32rpx;color:#000;line-height:1.7;" />
				<view v-if="post.discuss && post.discuss.id && post.discuss.title" class="topic-link" @click.stop="onDiscuss(post.discuss)">
					<text class="topic-link__text"># {{ post.discuss.title }}</text>
					<t-icon name="chevron-right" size="28rpx" />
				</view>
				<!-- 媒体内容 -->
				<view v-if="post.media && post.media.length > 0" class="media-container">
					<!-- 1张图片：大图显示 -->
					<view v-if="post.media.length === 1" class="media-single">
						<image :src="utils.imgPath(post.media[0])" @click.stop="utils.previewImage(post.media)"
							class="media-single-image" mode="aspectFill"></image>
						<QImageTags :tags="getImageTags(post.media_tags, post.media[0])" :limit="1" />
					</view>
					<!-- 2张图片：并排显示 -->
					<view v-else-if="post.media.length === 2" class="media-double">
						<view v-for="(media, index) in post.media" :key="index" class="media-cell media-double-cell">
							<image @click.stop="utils.previewImage(post.media, index)" :src="utils.imgPath(media)"
								class="media-double-image" mode="aspectFill"></image>
							<QImageTags :tags="getImageTags(post.media_tags, media)" :limit="1" />
						</view>
					</view>
					<!-- 3张及以上：网格布局 -->
					<view v-else class="media-grid">
						<view v-for="(media, index) in post.media" :key="index" class="media-cell media-grid-cell">
							<image @click.stop="utils.previewImage(post.media, index)" :src="utils.imgPath(media)"
								class="media-grid-image" mode="aspectFill"></image>
							<QImageTags :tags="getImageTags(post.media_tags, media)" :limit="1" />
						</view>
					</view>
				</view>
				<q-poll-card v-if="post.poll_preview" :poll="post.poll_preview" compact />
				<!-- footer -->
				<view class="footer">
					<view class="count-item">
						<t-icon name="browse" size="32rpx" />
						<view class="number">{{ post.view_count }}</view>
					</view>
					<view class="count-item">
						<t-icon name="chat" size="32rpx" />
						<view class="number">{{ post.comment_count }}</view>
					</view>
					<view class="count-item">
						<t-icon name="heart" size="32rpx" />
						<view class="number">{{ post.like_count }}</view>
					</view>
				</view>
			</view>
		</navigator>

		<!-- 加载状态 -->
		<q-loadmore :list="postList" :status="loadStatus" />
	</view>
</template>

<script setup>
import { ref } from 'vue';
import { formatRelativeTime } from '@/utils/timeFormat.js';
import utils from '@/utils/utils.js';
import { getImageTags } from '@/utils/imageTags.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';
import QPollCard from '@/components/q-poll-card/q-poll-card.vue';
import QModerationStatus from '@/components/q-moderation-status/q-moderation-status.vue';
import { useUserStore } from '@/store/user.js';

const userStore = useUserStore();
const failedAvatarImages = ref({});

// 定义props
const props = defineProps({
	postList: {
		type: Array,
		default: () => []
	},
	loadStatus: {
		type: String,
		default: 'loading'
	},
	showAuthor: {
		type: Boolean,
		default: true
	}
});

function getAvatarStateKey(post) {
	return String(post?.user?.id || post?.id || '');
}

function onModerationUpdated(post, updated) {
	if (updated && typeof updated === 'object') Object.assign(post, updated);
}

function getPostAvatarImage(post) {
	const avatarImage = utils.getAvatarPath(post?.user?.avatar);
	const stateKey = getAvatarStateKey(post);

	return stateKey && failedAvatarImages.value[stateKey] === avatarImage ? '' : avatarImage;
}

function handleAvatarError(post) {
	const stateKey = getAvatarStateKey(post);
	if (!stateKey) return;

	// 记录本次失败的头像地址；用户更新头像后会自动重新尝试加载。
	failedAvatarImages.value = {
		...failedAvatarImages.value,
		[stateKey]: utils.getAvatarPath(post?.user?.avatar)
	};
}

function onAvatar(post) {
	uni.navigateTo({
		url: `/pages/user/profile?id=${post.user.id}`
	});
}

function onDiscuss(discuss) {
	uni.navigateTo({
		url: `/pages/discuss/detail?id=${encodeURIComponent(discuss.id)}`
	});
}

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

.user-info {
	display: flex;
	align-items: center;
	margin-bottom: 20rpx;
}

.user-info--without-author {
	margin-bottom: 12rpx;

	.time {
		font-size: 30rpx;
		font-weight: 600;
		color: #616161;
	}
}

.avatar-action {
	flex-shrink: 0;
	margin-right: 20rpx;
}

.user-details {
	display: flex;
	flex-direction: column;
	flex: 1;
}

.nickname {
	font-size: 28rpx;
	font-weight: 600;
	color: #333;
}

.nickname-row {
	display: flex;
	align-items: center;
	gap: 10rpx;
	margin-bottom: 8rpx;
}

.top-badge {
	padding: 4rpx 12rpx;
	border-radius: 999rpx;
	background: $-color-theme;
	color: #fff;
	font-size: 20rpx;
}


.time {
	font-size: 24rpx;
	color: #999;
}

.post-content {
	margin-left: 100rpx;

	.title {
		color: #000;
		margin-bottom: 10rpx;
		font-weight: bold;
	}
}

.post-content--without-author {
	margin-left: 40rpx;
}

.topic-link {
	display: inline-flex;
	align-items: center;
	max-width: 100%;
	margin-top: 12rpx;
	margin-bottom: 12rpx;
	padding: 8rpx 16rpx;
	border-radius: 999rpx;
	background: rgba($-color-theme, 0.08);
	color: $-color-theme;
	font-size: 24rpx;
}

.topic-link__text {
	flex: 1;
	min-width: 0;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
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
	background-color: #000;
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

.reply-data-wrap {
	position: fixed;
	bottom: 0;
	left: 0;
	right: 0;
	display: flex;
	padding: 20rpx;
	border-top: 1px solid #eee;
	background-color: #fff;

	padding-bottom: env(safe-area-inset-bottom); // 兼容iOS 11.2+
	// padding-bottom: constant(safe-area-inset-bottom); // 兼容iOS 11.0-11.1

	.tips-wrap {
		display: flex;
		align-items: center;
		background-color: #eee;
		color: #999;
		padding: 20rpx 40rpx;
		border-radius: 100rpx;
		font-size: 28rpx;
		flex: 1;

		.txt {
			margin-left: 10rpx;
		}
	}

	.icon-item {
		display: flex;
		align-items: center;
		margin-left: 40rpx;

		.num {
			margin-left: 10rpx;
		}
	}
}

.reply-input-wrap {
	position: fixed;
	bottom: 0;
	left: 0;
	right: 0;
	display: flex;
	padding: 20rpx;
	border-top: 1px solid #eee;
	background-color: #fff;
	display: flex;
	flex-direction: column;

	padding-bottom: env(safe-area-inset-bottom); // 兼容iOS 11.2+
	// padding-bottom: constant(safe-area-inset-bottom); // 兼容iOS 11.0-11.1

	.textarea {
		width: 100%;
		border-radius: 10rpx;
		background-color: #eee;
	}

	.reply-tool-wrap {
		margin-top: 20rpx;
		display: flex;
		justify-content: flex-end;

		.tool-item {
			margin-left: 20rpx;
		}
	}
}

.footer {
	display: flex;
	margin-top: 20rpx;

	.count-item {
		display: flex;
		align-items: center;
		margin: auto;
		font-size: 28rpx;
		color: #999;

		.number {
			margin-left: 10rpx;
		}
	}
}
</style>
