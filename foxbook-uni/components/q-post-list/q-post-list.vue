<template>
	<view>
		<navigator :url="`/pages/post/detail?id=${post.id}`" v-for="post in postList" :key="post.id" class="post-item" hover-class="none">
			<!-- 用户信息 -->
			<view class="user-info" :class="{ 'user-info--without-author': !showAuthor }">
				<view v-if="showAuthor" class="avatar-action" @click.stop="onAvatar(post)">
					<t-avatar
						class="avatar"
						size="72rpx"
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
			<view class="post-content">
				<view v-if="post.title" class="title">
					<text>{{ post.title }}</text>
				</view>
				<view v-if="post.content" class="summary">{{ getPreviewText(post) }}</view>
				<view v-if="post.discuss && post.discuss.id && post.discuss.title" class="topic-link" @click.stop="onDiscuss(post.discuss)">
					<text class="topic-link__text"># {{ post.discuss.title }}</text>
					<t-icon name="chevron-right" size="28rpx" />
				</view>
				<view v-if="post.media && post.media.length" class="media-grid"
					:class="{ 'is-single': post.media.length === 1, 'is-pair': post.media.length === 2 || post.media.length === 4 }">
					<view v-for="(media, index) in post.media" :key="index" class="media-cell" @click.stop="previewMedia(post, index)">
						<image :src="utils.imgPath(media)" mode="aspectFill" class="media-image" />
						<QImageTags :tags="getImageTags(post.media_tags, media)" :small="post.media.length > 1" :limit="1" />
					</view>
				</view>
				<q-poll-card v-if="post.poll_preview" :poll="post.poll_preview" compact />
				<!-- footer -->
				<view class="footer">
					<view class="count-item">
						<t-icon name="browse" size="32rpx" />
						<view class="number">{{ post.view_count || 0 }} 次浏览</view>
					</view>
					<view class="count-item">
						<t-icon name="chat" size="32rpx" />
						<view class="number">{{ post.comment_count || 0 }}</view>
					</view>
					<view class="count-item">
						<t-icon :name="post.is_liked ? 'heart-filled' : 'heart'" :color="post.is_liked ? '#ff4757' : '#73817e'" size="32rpx" />
						<view class="number">{{ post.like_count || 0 }}</view>
					</view>
				</view>
			</view>
		</navigator>

		<!-- 加载状态 -->
		<q-loadmore :list="postList" :status="loadStatus" />
	</view>
</template>

<script setup>
import { getPreviewText } from '@/utils/postPreview.js';
import { ref } from 'vue';
import { formatRelativeTime } from '@/utils/timeFormat.js';
import utils from '@/utils/utils.js';
import { getImageTags } from '@/utils/imageTags.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';
import QPollCard from '@/components/q-poll-card/q-poll-card.vue';
import QModerationStatus from '@/components/q-moderation-status/q-moderation-status.vue';
import { useUserStore } from '@/store/user.js';
import { usePostMetricsSync } from '@/utils/postMetricsSync.js';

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
usePostMetricsSync(() => props.postList);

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

function previewMedia(post, index) {
	// 预览工具会改写数组，保留原始 key 供定位标签匹配。
	utils.previewImage([...post.media], index);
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
</script>

<style lang="scss" scoped>
.post-item {
	display: block;
	background: #fff;
	padding: 26rpx 26rpx 0;
	margin-bottom: 18rpx;
	border-radius: 26rpx;
	box-shadow: 0 4rpx 16rpx rgba(25, 64, 54, .04);
}
.user-info, .nickname-row, .footer, .count-item {
	display: flex;
	align-items: center;
}
.user-info { gap: 16rpx; margin-bottom: 20rpx; }
.user-info--without-author { margin-bottom: 12rpx; }
.avatar-action { flex: none; line-height: 0; }
.user-details { flex: 1; min-width: 0; }
.nickname-row { gap: 10rpx; }
.nickname, .topic-link__text {
	min-width: 0;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}
.nickname { color: #21332f; font-size: 28rpx; font-weight: 600; }
.time { display: block; font-size: 23rpx; color: #84918f; margin-top: 4rpx; }
.top-badge {
	flex: none;
	padding: 2rpx 10rpx;
	border-radius: 8rpx;
	background: #fff2e3;
	color: #ae581d;
	font-size: 20rpx;
	font-weight: 600;
}
.post-content { word-break: break-all; }
.title { color: #152722; font-size: 34rpx; line-height: 1.45; font-weight: 700; margin-bottom: 10rpx; }
.summary {
	display: -webkit-box;
	-webkit-box-orient: vertical;
	-webkit-line-clamp: 3;
	overflow: hidden;
	font-size: 29rpx;
	line-height: 1.65;
	color: #485651;
}
.topic-link {
	display: inline-flex;
	align-items: center;
	box-sizing: border-box;
	max-width: 100%;
	margin-top: 16rpx;
	padding: 6rpx 12rpx;
	border-radius: 10rpx;
	background: #eaf8f2;
	color: #087756;
	font-size: 24rpx;
}
.media-grid {
	display: grid;
	grid-template-columns: repeat(3, minmax(0, 1fr));
	gap: 8rpx;
	margin-top: 20rpx;
	&.is-single { grid-template-columns: 1fr; }
	&.is-pair { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
.media-cell {
	position: relative;
	overflow: hidden;
	border-radius: 16rpx;
	background: #eef3f1;
	height: 202rpx;
}
.is-single .media-cell { height: 390rpx; }
.is-pair .media-cell { height: 264rpx; }
.media-image { display: block; width: 100%; height: 100%; }
.footer { gap: 44rpx; min-height: 84rpx; color: #73817e; font-size: 24rpx; }
.count-item { gap: 8rpx; }
.count-item:first-child { margin-right: auto; }
</style>
