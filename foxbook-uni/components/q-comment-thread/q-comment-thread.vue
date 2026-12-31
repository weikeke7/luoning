<template>
    <view class="comment-wrap">
        <view class="comment-item">
            <view class="avatar-link" @click.stop="openUserProfile(commentItem)">
                <t-avatar
                    class="avatar"
                    size="64rpx"
                    shape="circle"
                    custom-style="--td-avatar-bg-color: #f2f3f5; --td-avatar-content-color: #8c8c8c;"
                    :image="getCommentAvatarImage(commentItem)"
                    @error="handleAvatarError(commentItem)"
                >
                    U
                </t-avatar>
            </view>
            <view class="comment-main">
                <view class="comment-head">
                    <view class="nickname">{{ commentItem?.user?.nickname }}</view>
                    <text v-if="authorId && commentItem.user?.id === authorId" class="author-label">作者</text>
                </view>
                <view class="content-text">{{ commentItem.content }}</view>
                <view class="comment-meta">
                    <view class="time">{{ formatRelativeTime(commentItem.created_at) }}</view>
                    <view class="action-item" :class="{ active: commentItem.is_liked }" @click.stop="emit('like-root', commentItem, index)">
                        <t-icon :name="commentItem.is_liked ? 'heart-filled' : 'heart'" size="28rpx" /> {{ commentItem.like_count || '赞' }}
                    </view>
                    <view class="action-item" @click.stop="emit('reply-root', commentItem, index)">回复</view>
                </view>
            </view>
        </view>

        <view v-if="commentItem.child && commentItem.child.length" class="child-wrap">
            <view
                v-for="childItem in commentItem.child"
                :key="childItem.id"
                class="child-item"
            >
                <view class="avatar-link" @click.stop="openUserProfile(childItem)">
                    <t-avatar
                        class="avatar avatar-child"
                        size="52rpx"
                        shape="circle"
                        custom-style="--td-avatar-bg-color: #f2f3f5; --td-avatar-content-color: #8c8c8c;"
                        :image="getCommentAvatarImage(childItem)"
                        @error="handleAvatarError(childItem)"
                    >
                        U
                    </t-avatar>
                </view>
                <view class="comment-main comment-main-child">
                    <view class="comment-head">
                        <view class="nickname nickname-child">{{ childItem?.user?.nickname }}</view>
                        <text v-if="authorId && childItem.user?.id === authorId" class="author-label">作者</text>
                        <view v-if="childItem?.to_user?.nickname" class="reply-target">回复 {{ childItem.to_user.nickname }}</view>
                    </view>
                    <view class="content-text content-text-child">{{ childItem.content }}</view>
                    <view class="comment-meta">
                        <view class="time">{{ formatRelativeTime(childItem.created_at) }}</view>
                        <view class="action-item" :class="{ active: childItem.is_liked }" @click.stop="emit('like-item', childItem, commentItem, index)">
                            <t-icon :name="childItem.is_liked ? 'heart-filled' : 'heart'" size="28rpx" /> {{ childItem.like_count || '赞' }}
                        </view>
                        <view class="action-item" @click.stop="emit('reply-item', childItem, commentItem, index)">回复</view>
                    </view>
                </view>
            </view>
        </view>

        <view
            v-if="commentItem.reply_count > 0 && (!commentItem.child || !commentItem.child.length)"
            class="more-child"
            @click.stop="emit('load-more', commentItem, index)"
        >
            展开{{ commentItem.reply_count }}条回复
        </view>
        <view
            v-else-if="commentItem.loadStatus === 'more'"
            class="more-child"
            @click.stop="emit('load-more', commentItem, index)"
        >
            展开更多回复
        </view>
        <view v-else-if="commentItem.loadStatus === 'loading'" class="more-child">加载中...</view>
    </view>
</template>

<script setup>
import { ref } from 'vue';
import utils from '@/utils/utils.js';
import { formatRelativeTime } from '@/utils/timeFormat.js';

const failedAvatarImages = ref({});

defineProps({
    authorId: [String, Number],
    commentItem: {
        type: Object,
        required: true
    },
    index: {
        type: Number,
        required: true
    }
});

const emit = defineEmits(['reply-root', 'reply-item', 'like-root', 'like-item', 'load-more']);

function openUserProfile(commentItem) {
    const userId = commentItem?.user?.id;
    if (!userId) {
        return;
    }
    // 回复头像对应实际发表回复的用户，而不是被回复的用户。
    uni.navigateTo({
        url: `/pages/user/profile?id=${encodeURIComponent(userId)}`
    });
}

function getAvatarStateKey(commentItem) {
    return String(commentItem?.user?.id || commentItem?.id || '');
}

function getCommentAvatarImage(commentItem) {
    const avatarImage = utils.getAvatarPath(commentItem?.user?.avatar);
    const stateKey = getAvatarStateKey(commentItem);

    return stateKey && failedAvatarImages.value[stateKey] === avatarImage ? '' : avatarImage;
}

function handleAvatarError(commentItem) {
    const stateKey = getAvatarStateKey(commentItem);
    if (!stateKey) {
        return;
    }

    // 记录失败的头像地址；地址更新后会自动重新尝试加载。
    failedAvatarImages.value = {
        ...failedAvatarImages.value,
        [stateKey]: utils.getAvatarPath(commentItem?.user?.avatar)
    };
}
</script>

<style lang="scss" scoped>
.comment-wrap {
    padding: 24rpx 32rpx;
    border-bottom: 1rpx solid #f5f5f6;
}

.comment-item,
.child-item {
    display: flex;
    align-items: flex-start;
    gap: 20rpx;
}

.avatar {
    flex-shrink: 0;
}

.avatar-link {
    flex-shrink: 0;
}

.comment-main {
    flex: 1;
    min-width: 0;
}

.comment-main-child {
    padding-top: 2rpx;
}

.comment-head {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12rpx;
}

.author-label {
    border-radius: 6rpx;
    background: #fff0f3;
    color: #e43555;
    font-size: 20rpx;
    padding: 2rpx 8rpx;
}

.nickname {
    max-width: 280rpx;
    font-size: 28rpx;
    color: #73737c;
    font-weight: 500;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.nickname-child {
    max-width: 220rpx;
    font-size: 24rpx;
}

.reply-target {
    font-size: 22rpx;
    color: #44638b;
}

.content-text {
    margin-top: 6rpx;
    font-size: 30rpx;
    line-height: 1.65;
    color: #1f2329;
    white-space: pre-wrap;
    word-break: break-word;
}

.content-text-child {
    font-size: 26rpx;
    margin-top: 10rpx;
}

.comment-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 24rpx;
    margin-top: 6rpx;
}

.time { margin-right: auto; }

.time,
.action-item {
    font-size: 24rpx;
    color: #86909c;
}

.action-item {
    display: flex;
    align-items: center;
    gap: 6rpx;
    min-height: 56rpx;
    color: #73737c;
    font-weight: 500;

    &.active {
        color: #ed5369;
    }
}

.child-wrap {
    display: grid;
    gap: 20rpx;
    margin-top: 20rpx;
    margin-left: 84rpx;
    padding: 20rpx 24rpx;
    border-radius: 24rpx;
    background: #f8f8fa;
}

.more-child {
    margin-top: 18rpx;
    margin-left: 84rpx;
    font-size: 24rpx;
    color: #44638b;
}
</style>
