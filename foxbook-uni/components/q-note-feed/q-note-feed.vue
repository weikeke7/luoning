<template>
	<view class="feed">
		<view v-for="(column, index) in columns" :key="index" class="column">
			<navigator v-for="note in column" :key="note.post.id" class="note" hover-class="pressed" :url="`/pages/post/detail?id=${note.post.id}`">
				<view v-if="note.cover" class="cover" :style="{ height: note.height + 'rpx' }">
					<image class="photo" :src="utils.imgPath(note.cover)" mode="aspectFill" lazy-load />
					<QImageTags v-if="note.tags.length" :tags="note.tags" :limit="1" small />
					<view class="preview" @click.stop="preview(note.post)" aria-label="预览图片">
						<view class="stack" />{{ note.post.media.length }}
					</view>
				</view>
				<view class="copy" :class="{ paper: !note.cover }">
					<view class="headline"><text v-if="note.post.is_top === 1" class="pin">置顶</text>{{ note.title }}</view>
					<view v-if="!note.cover && note.post.title && note.summary" class="excerpt">{{ note.summary }}</view>
					<view v-if="note.post.poll_preview" class="poll">
						<text>投票 · {{ note.post.poll_preview.participant_count || 0 }} 人参与</text>
						<view>{{ note.post.poll_preview.question }}</view>
					</view>
					<view v-if="!hideTopic && note.post.discuss?.id" class="topic" @click.stop="openTopic(note.post.discuss.id)"># {{ note.post.discuss.title }}</view>
					<q-moderation-status v-if="profile && userStore.userInfo?.id && String(note.post.user_id) === String(userStore.userInfo.id)"
						:status="note.post.moderation_status" :reason="note.post.moderation_reason" type="post" :id="note.post.id"
						@updated="updateStatus(note.post, $event)" />
				</view>
				<view class="byline">
					<text v-if="profile" class="author">{{ formatRelativeTime(note.post.created_at) }}</text>
					<view v-else class="author" @click.stop="openAuthor(note.post.user)">
						<t-avatar size="38rpx" shape="circle" :image="utils.getAvatarPath(note.post.user?.avatar)">U</t-avatar>
						<text class="name" :style="{ color: utils.getUserAuthColor(note.post.user) }">{{ note.post.user?.nickname || '社区用户' }}</text>
						<t-icon v-if="utils.getUserAuthColor(note.post.user)" :name="utils.userAuthIconName" :color="utils.getUserAuthColor(note.post.user)" size="22rpx" />
					</view>
					<view class="likes"><t-icon :name="note.post.is_liked ? 'heart-filled' : 'heart'" :color="note.post.is_liked ? '#ff3657' : '#616168'" size="30rpx" />{{ note.post.like_count || 0 }}</view>
				</view>
				<view class="stats">
					<text v-if="!profile">{{ formatRelativeTime(note.post.created_at) }}</text>
					<t-icon name="browse" size="24rpx" />{{ note.post.view_count || 0 }}
					<t-icon name="chat" size="22rpx" />{{ note.post.comment_count || 0 }}
				</view>
			</navigator>
		</view>
	</view>
	<view v-if="status === 'error'" class="retry" @click="emit('retry')">加载失败，点击重试</view>
	<q-loadmore v-else :list="posts" :status="status" />
</template>

<script setup>
import { computed } from 'vue';
import utils from '@/utils/utils.js';
import { formatRelativeTime } from '@/utils/timeFormat.js';
import { getImageTags } from '@/utils/imageTags.js';
import { getPreviewText } from '@/utils/postPreview.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';
import { usePostMetricsSync } from '@/utils/postMetricsSync.js';
import { useUserStore } from '@/store/user.js';

const userStore = useUserStore();
const props = defineProps({ posts: { type: Array, required: true }, status: String, profile: Boolean, hideTopic: Boolean });
const emit = defineEmits(['retry']);
usePostMetricsSync(() => props.posts);

function updateStatus(post, updated) {
	if (updated && typeof updated === 'object') Object.assign(post, updated);
}

// 按预留的封面和文案高度分流，不依赖图片下载顺序；追加分页不会重排前面的卡片。
const columns = computed(() => {
	const result = [[], []];
	const heights = [0, 0];
	props.posts.forEach((post, index) => {
		const cover = post.media?.[0];
		const tags = getImageTags(post.media_tags, cover);
		const aspect = tags.find(tag => tag.aspect)?.aspect;
		const height = !cover ? 0 : aspect ? Math.round(Math.min(474, Math.max(268, 357 / aspect))) : [424, 336, 374, 454][index % 4];
		const summary = !cover || !post.title ? getPreviewText(post) : '';
		const title = post.title || summary || post.poll_preview?.question || '';
		const side = heights[0] <= heights[1] ? 0 : 1;
		result[side].push({ post, cover, tags, height, summary, title });
		heights[side] += height + 142 + Math.min(2, Math.ceil(title.length / 11)) * 39
			+ (cover ? 0 : 130) + (!props.hideTopic && post.discuss?.id ? 40 : 0) + (post.poll_preview ? 110 : 0);
	});
	return result;
});

function preview(post) {
	utils.previewImage([...post.media], 0);
}
function openTopic(id) {
	uni.navigateTo({ url: `/pages/discuss/detail?id=${encodeURIComponent(id)}` });
}
function openAuthor(user) {
	if (user?.id) uni.navigateTo({ url: `/pages/user/profile?id=${user.id}` });
}
</script>

<style scoped lang="scss">
.feed, .byline, .author, .likes, .stats, .preview { display: flex; align-items: center; }
.feed { align-items: flex-start; gap: 12rpx; }
.column { flex: 1; min-width: 0; }
.note { margin-bottom: 14rpx; background: #fff; border-radius: 20rpx; overflow: hidden; box-shadow: 0 2rpx 8rpx rgba(25,25,35,.035); }
.pressed { opacity: .82; }
.cover { position: relative; background: #ececef; overflow: hidden; }
.photo { display: block; width: 100%; height: 100%; }
.preview { position: absolute; right: 12rpx; top: 12rpx; z-index: 3; padding: 0 14rpx; height: 46rpx; gap: 10rpx; color: white; border-radius: 30rpx; font-size: 21rpx; background: rgba(0,0,0,.42); }
.stack { width: 16rpx; height: 16rpx; border: 2rpx solid white; border-radius: 4rpx; box-shadow: -4rpx 4rpx 0 -2rpx rgba(255,255,255,.8); }
.copy { padding: 14rpx 16rpx 0; word-break: break-all; }
.headline, .excerpt, .poll view { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; }
.headline { font-size: 28rpx; color: #222226; font-weight: 600; line-height: 1.4; }
.pin { display: inline-block; background: var(--fox-color-brand); color: var(--fox-color-on-brand); border-radius: 6rpx; font-size: 20rpx; padding: 1rpx 7rpx; margin-right: 8rpx; vertical-align: 3rpx; }
.paper { background: linear-gradient(145deg,#ecf4f7,#fafcfc); padding: 30rpx 20rpx; }
.column:last-child .paper { background: linear-gradient(145deg,#e1f5ef,#f6fbfa); }
.paper .headline { font-size: 33rpx; -webkit-line-clamp: 5; }
.excerpt { margin-top: 14rpx; font-size: 26rpx; color: #515159; line-height: 1.6; -webkit-line-clamp: 4; }
.topic, .name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.topic { margin-top: 8rpx; font-size: 23rpx; color: var(--fox-color-brand-text); }
.poll { padding: 12rpx; margin-top: 12rpx; border-radius: 10rpx; font-size: 24rpx; background: #f5f6fa; color: #353541; }
.poll text { color: var(--fox-color-brand-text); font-size: 21rpx; }
.byline { padding: 16rpx 16rpx 0; gap: 12rpx; font-size: 23rpx; color: #616168; }
.author { flex: 1; min-width: 0; gap: 7rpx; }
.name { min-width: 0; }
.likes { gap: 5rpx; }
.stats { padding: 10rpx 16rpx 16rpx; color: #85858e; font-size: 20rpx; gap: 6rpx; }
.stats text { margin-right: auto; }
.retry { text-align: center; color: #65656a; font-size: 26rpx; padding: 30rpx; }
</style>
