<template>
    <view class="author-bar">
        <t-avatar
            class="avatar"
            size="80rpx"
            shape="circle"
            custom-style="--td-avatar-bg-color: #f2f3f5; --td-avatar-content-color: #8c8c8c;"
            :image="avatarLoadFailed ? '' : avatarImage"
            @error="handleAvatarError"
            @click.stop="handleUserClick(postDetail.user.id)"
        >
            U
        </t-avatar>
        <view class="author-meta">
            <view class="nickname-row">
                <view class="nickname" :style="{ color: utils.getUserAuthColor(postDetail.user) }">{{ postDetail.user.nickname }}</view>
                <t-icon
                    v-if="utils.getUserAuthColor(postDetail.user)"
                    :name="utils.userAuthIconName"
                    :color="utils.getUserAuthColor(postDetail.user)"
                    size="28rpx"
                />
            </view>
        </view>
        <view class="follow-btn" :class="{ followed: isFollowing || isMutualFollowing }" @click="onFollowToggle">
            {{ getMutualFollowText() }}
        </view>
    </view>

    <view v-if="swiperList.length > 0" class="card-swiper">
        <swiper class="post-swiper" :current="currentMediaIndex" @change="onMediaChange">
            <swiper-item v-for="(item, index) in swiperList" :key="index">
                <view class="post-swiper-item">
                    <image class="post-swiper-image" :src="item.url" mode="aspectFill"
                        @click="previewPostMedia(index)" />
                    <QImageTags :tags="item.tags" :limit="3" />
                </view>
            </swiper-item>
        </swiper>
        <view v-if="swiperList.length > 1" class="post-swiper-fraction">{{ currentMediaIndex + 1 }}/{{ swiperList.length }}</view>
    </view>

    <view class="container">
        <rich-text class="content-rich" :nodes="postDetail.content_html || ''"></rich-text>
        <q-poll-card
            v-if="postDetail.poll"
            :poll="postDetail.poll"
            :loading="pollSubmitting"
            @submit="onVote"
        />
        <view class="time">{{ formatRelativeTime(postDetail.created_at) }}</view>
    </view>

    <q-comment-thread
        v-for="(commentItem, index) in commentList"
        :key="commentItem.id || index"
        :comment-item="commentItem"
        :index="index"
        @reply-root="onCommentItem"
        @reply-item="onReplyChild"
        @like-root="onLikeComment"
        @like-item="onLikeChild"
        @load-more="loadChildComments"
    />
    <q-loadmore :list="commentList" :status="loadStatus" />

    <view class="bottom-spacer"></view>

    <view v-if="showInput" class="reply-input-wrap" :style="{ bottom: keyboardHeight }">
        <textarea
            class="textarea"
            :placeholder="replyPlaceholder"
            v-model="formData.content"
            :adjust-position="false"
            fixed
            auto-height
            :show-confirm-bar="false"
            :focus="inputFocus"
            @keyboardheightchange="onKeyboardHeightChange"
            @blur="onBlur"
        />
        <view class="reply-tool-wrap">
            <view class="tool-item">
                <t-button theme="light" size="small" @click="onSubmitReply">发送</t-button>
            </view>
        </view>
    </view>

    <view v-else class="reply-data-wrap" @click="onReplyTool">
        <view class="tips-wrap">
            <t-icon name="edit-2" size="30rpx" />
            <text class="txt">说点什么...</text>
        </view>
        <view class="icon-item" @click.stop="onLike">
            <t-icon v-if="postDetail.is_liked" name="heart-filled" color="#ff4757" size="48rpx" />
            <t-icon v-else name="heart" size="48rpx" />
            <text class="num" v-if="postDetail.like_count">{{ postDetail.like_count }}</text>
        </view>
        <view class="icon-item" @click.stop="onFavorite">
            <t-icon v-if="postDetail.is_favorited" name="star-filled" color="#3ac2b8" size="48rpx" />
            <t-icon v-else name="star" size="48rpx" />
            <text class="num" v-if="postDetail.favorite_count">{{ postDetail.favorite_count }}</text>
        </view>
        <view class="icon-item">
            <button class="reset-button" open-type="share">
                <t-icon name="share" size="48rpx" />
            </button>
        </view>
    </view>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { baseAPI } from '@/api/index.js';
import { onLoad, onReachBottom, onShow } from '@dcloudio/uni-app';
import QCommentThread from '@/components/q-comment-thread/q-comment-thread.vue';
import QPollCard from '@/components/q-poll-card/q-poll-card.vue';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';
import utils from '@/utils/utils.js';
import { formatRelativeTime } from '@/utils/timeFormat.js';
import { getImageTags } from '@/utils/imageTags.js';

const postId = ref('');
const page = ref(1);
const postDetail = ref({
    user: {}
});
const avatarLoadFailed = ref(false);
const avatarImage = computed(() => utils.getAvatarPath(postDetail.value?.user?.avatar));

// 头像地址变化时重新尝试加载，失败后显示 TDesign 字符头像。
watch(avatarImage, () => {
    avatarLoadFailed.value = false;
});
const isFollowing = ref(false);
const isMutualFollowing = ref(false);
const loadStatus = ref('more');
const swiperList = ref([]);
const currentMediaIndex = ref(0);
const showInput = ref(false);
const inputFocus = ref(false);
const keyboardHeight = ref('0px');
const replyPlaceholder = ref('说点什么...');
const commentList = ref([]);
const currentCommentIndex = ref(null);
const pollSubmitting = ref(false);

const formData = reactive({
    parent_id: '0',
    to_user_id: '',
    post_id: '',
    content: ''
});

onLoad((options) => {
    postId.value = options.id;
    formData.post_id = options.id;
    getPostDetail();
});

onShow(() => {
    if (postDetail.value.user?.id) {
        checkFollowStatus();
    }
});

onReachBottom(() => {
    if (loadStatus.value === 'more') {
        page.value += 1;
        getParentComments();
    }
});

function handleAvatarError() {
    avatarLoadFailed.value = true;
}

function normalizeRootComment(item) {
    return {
        ...item,
        like_count: Number(item?.like_count || 0),
        reply_count: Number(item?.reply_count || item?.replies_count || 0),
        is_liked: Boolean(item?.is_liked),
        child: Array.isArray(item?.child) ? item.child.map(normalizeReplyComment) : [],
        childPage: Number(item?.childPage || 0),
        loadStatus: item?.reply_count || item?.replies_count ? 'more' : 'nomore'
    };
}

function normalizeReplyComment(item) {
    return {
        ...item,
        like_count: Number(item?.like_count || 0),
        is_liked: Boolean(item?.is_liked)
    };
}

function updateRootComment(index, updater) {
    const current = commentList.value[index];
    if (!current) {
        return;
    }

    commentList.value[index] = updater({
        ...current,
        child: Array.isArray(current.child) ? [...current.child] : []
    });
}

function onReplyChild(childItem, parentItem, index) {
    showInput.value = true;
    inputFocus.value = true;
    replyPlaceholder.value = `回复:${childItem.user.nickname}`;
    currentCommentIndex.value = index;
    formData.parent_id = childItem.id;
    formData.to_user_id = childItem.user.id;
}

function onCommentItem(row, index) {
    showInput.value = true;
    inputFocus.value = true;
    replyPlaceholder.value = `回复:${row.user.nickname}`;
    currentCommentIndex.value = index;
    formData.parent_id = row.id;
    formData.to_user_id = row.user.id;
}

function getParentComments() {
    loadStatus.value = 'loading';
    baseAPI.get('comments/getParentComments', {
        post_id: postId.value,
        page: page.value
    }).then((res) => {
        if (res.code !== 200) {
            return;
        }

        const list = (res.result.list || []).map(normalizeRootComment);
        if (page.value === 1) {
            commentList.value = list;
        } else {
            commentList.value = [...commentList.value, ...list];
        }

        loadStatus.value = res.result.hasMore ? 'more' : 'nomore';
    });
}

function loadChildComments(row, index, reset = false) {
    const current = commentList.value[index];
    if (!current || current.loadStatus === 'loading') {
        return;
    }

    const nextPage = reset ? 1 : Number(current.childPage || 0) + 1;
    updateRootComment(index, (item) => ({
        ...item,
        loadStatus: 'loading'
    }));

    baseAPI.get('comments/getChildComments', {
        parent_id: row.id,
        page: nextPage
    }).then((res) => {
        if (res.code !== 200) {
            throw new Error('load child comments failed');
        }

        const nextList = (res.result.list || []).map(normalizeReplyComment);
        updateRootComment(index, (item) => ({
            ...item,
            child: reset ? nextList : [...(item.child || []), ...nextList],
            childPage: nextPage,
            loadStatus: res.result.hasMore ? 'more' : 'nomore'
        }));
    }).catch(() => {
        updateRootComment(index, (item) => ({
            ...item,
            loadStatus: item.reply_count > 0 ? 'more' : 'nomore'
        }));
    });
}

function onSubmitReply() {
    if (!formData.content.trim()) {
        uni.showToast({
            title: '评论内容不能为空',
            icon: 'none'
        });
        return;
    }

    baseAPI.post('comments/publish', formData).then((res) => {
        if (res.code !== 200) {
            return;
        }

        const item = res.result?.item || res.result || {};
        const status = Number(item.moderation_status);
        if (status !== 1) {
            const messages = { 0: '评论已提交，微信审核中', 2: '评论已提交，待人工复核', 3: '评论未通过审核', 4: '评论检测异常，未公开' };
            uni.showToast({ title: messages[status] || '评论已提交，等待审核', icon: 'none' });
            formData.content = '';
            inputFocus.value = false;
            showInput.value = false;
            return;
        }

        uni.showToast({ title: '评论已发布', icon: 'none' });
        postDetail.value.comment_count = Number(postDetail.value.comment_count || 0) + 1;
        formData.content = '';
        inputFocus.value = false;
        showInput.value = false;

        if (currentCommentIndex.value !== null) {
            updateRootComment(currentCommentIndex.value, (item) => ({
                ...item,
                reply_count: Number(item.reply_count || 0) + 1
            }));
            loadChildComments(commentList.value[currentCommentIndex.value], currentCommentIndex.value, true);
        } else {
            commentList.value.unshift(normalizeRootComment(res.result));
        }
    });
}

function onReplyTool() {
    showInput.value = true;
    inputFocus.value = true;
    currentCommentIndex.value = null;
    replyPlaceholder.value = '说点什么...';
    formData.to_user_id = postDetail.value.user.id;
    formData.parent_id = '0';
}

function getPostDetail() {
    baseAPI.get('post/getInfo', {
        id: postId.value
    }).then((res) => {
        if (res.code !== 200) {
            return;
        }

        swiperList.value = [];
        if (res.result.media) {
            res.result.media.forEach((url) => {
                swiperList.value.push({
                    url: utils.imgPath(url),
                    tags: getImageTags(res.result.media_tags, url)
                });
            });
        }
        currentMediaIndex.value = 0;

        postDetail.value = res.result;
        checkFollowStatus();
        page.value = 1;
        getParentComments();
    });
}

function onMediaChange(event) {
    currentMediaIndex.value = Number(event?.detail?.current || 0);
}

function previewPostMedia(index) {
    utils.previewImage(swiperList.value.map((item) => item.url), index);
}

function onKeyboardHeightChange() {
    uni.onKeyboardHeightChange((res) => {
        keyboardHeight.value = res.height + 'px';
    });
}

function onBlur() {
    inputFocus.value = false;
    showInput.value = false;
}

function onLike() {
    const isLiked = postDetail.value.is_liked;
    const likeCount = Number(postDetail.value.like_count || 0);

    postDetail.value.is_liked = !isLiked;
    postDetail.value.like_count = isLiked ? Math.max(likeCount - 1, 0) : likeCount + 1;

    baseAPI.post('post/like', {
        post_id: postId.value
    }).then((res) => {
        if (res.code === 200) {
            postDetail.value.is_liked = res.result.is_liked;
            uni.showToast({
                title: res.result.is_liked ? '点赞成功' : '取消点赞',
                icon: 'none'
            });
        } else {
            postDetail.value.is_liked = isLiked;
            postDetail.value.like_count = likeCount;
        }
    }).catch(() => {
        postDetail.value.is_liked = isLiked;
        postDetail.value.like_count = likeCount;
        uni.showToast({
            title: '操作失败',
            icon: 'none'
        });
    });
}

function onLikeComment(commentItem, index) {
    toggleCommentLike(index, commentItem.id);
}

function onLikeChild(commentItem, parentItem, index) {
    const childIndex = commentList.value[index]?.child?.findIndex((item) => item.id === commentItem.id) ?? -1;
    if (childIndex < 0) {
        return;
    }

    toggleCommentLike(index, commentItem.id, childIndex);
}

function toggleCommentLike(rootIndex, commentId, childIndex = null) {
    const rootItem = commentList.value[rootIndex];
    const target = childIndex === null ? rootItem : rootItem?.child?.[childIndex];
    if (!target) {
        return;
    }

    const prevLiked = Boolean(target.is_liked);
    const prevLikeCount = Number(target.like_count || 0);
    const nextLikeCount = prevLiked ? Math.max(prevLikeCount - 1, 0) : prevLikeCount + 1;

    updateRootComment(rootIndex, (item) => {
        if (childIndex === null) {
            return {
                ...item,
                is_liked: !prevLiked,
                like_count: nextLikeCount
            };
        }

        const nextChild = [...(item.child || [])];
        nextChild[childIndex] = {
            ...nextChild[childIndex],
            is_liked: !prevLiked,
            like_count: nextLikeCount
        };

        return {
            ...item,
            child: nextChild
        };
    });

    baseAPI.post('comments/toggleLike', {
        comment_id: commentId
    }).then((res) => {
        if (res.code !== 200) {
            throw new Error('toggle like failed');
        }

        updateRootComment(rootIndex, (item) => {
            if (childIndex === null) {
                return {
                    ...item,
                    is_liked: res.result.is_liked,
                    like_count: Number(res.result.like_count || 0)
                };
            }

            const nextChild = [...(item.child || [])];
            nextChild[childIndex] = {
                ...nextChild[childIndex],
                is_liked: res.result.is_liked,
                like_count: Number(res.result.like_count || 0)
            };

            return {
                ...item,
                child: nextChild
            };
        });
    }).catch(() => {
        updateRootComment(rootIndex, (item) => {
            if (childIndex === null) {
                return {
                    ...item,
                    is_liked: prevLiked,
                    like_count: prevLikeCount
                };
            }

            const nextChild = [...(item.child || [])];
            nextChild[childIndex] = {
                ...nextChild[childIndex],
                is_liked: prevLiked,
                like_count: prevLikeCount
            };

            return {
                ...item,
                child: nextChild
            };
        });

        uni.showToast({
            title: '操作失败',
            icon: 'none'
        });
    });
}

function checkFollowStatus() {
    if (!postDetail.value.user?.id) {
        return;
    }

    baseAPI.get('user/checkFollowStatus', {
        follow_user_id: postDetail.value.user.id
    }).then((res) => {
        if (res.code === 200) {
            isFollowing.value = res.result.is_following;
            isMutualFollowing.value = res.result.is_mutual_following;
        }
    }).catch((err) => {
        console.error('检查关注状态失败', err);
    });
}

function onFollowToggle() {
    if (!postDetail.value.user?.id) {
        uni.showToast({
            title: '用户信息不完整',
            icon: 'none'
        });
        return;
    }

    const action = isFollowing.value ? 'unfollow' : 'follow';
    baseAPI.post(`user/${action}`, {
        follow_user_id: postDetail.value.user.id
    }).then((res) => {
        if (res.code === 200) {
            isFollowing.value = !isFollowing.value;
            checkFollowStatus();
            uni.showToast({
                title: isFollowing.value ? '关注成功' : '取消关注成功',
                icon: 'none'
            });
        }
    }).catch(() => {
        uni.showToast({
            title: '操作失败',
            icon: 'none'
        });
    });
}

function getMutualFollowText() {
    if (isMutualFollowing.value) {
        return '互相关注';
    }

    if (isFollowing.value) {
        return '已关注';
    }

    return '关注';
}

function onFavorite() {
    baseAPI.post('post/favorite', {
        post_id: postId.value
    }).then((res) => {
        if (res.code === 200) {
            postDetail.value.is_favorited = res.result.is_favorited;
            if (res.result.is_favorited) {
                postDetail.value.favorite_count = Number(postDetail.value.favorite_count || 0) + 1;
                uni.showToast({
                    title: '收藏成功',
                    icon: 'none'
                });
            } else {
                postDetail.value.favorite_count = Math.max(Number(postDetail.value.favorite_count || 0) - 1, 0);
                uni.showToast({
                    title: '取消收藏',
                    icon: 'none'
                });
            }
        }
    }).catch(() => {
        uni.showToast({
            title: '操作失败',
            icon: 'none'
        });
    });
}

function onVote(optionIds) {
    if (!postDetail.value.poll || pollSubmitting.value) {
        return;
    }

    pollSubmitting.value = true;
    baseAPI.post('poll/vote', {
        poll_id: postDetail.value.poll.id,
        option_ids: optionIds
    }).then((res) => {
        if (res.code !== 200) {
            return;
        }

        postDetail.value.poll = res.result;
        uni.showToast({
            title: res.message || '投票成功',
            icon: 'success'
        });
    }).catch(() => {
        uni.showToast({
            title: '投票失败，请稍后重试',
            icon: 'none'
        });
    }).finally(() => {
        pollSubmitting.value = false;
    });
}

function handleUserClick(userId) {
    uni.navigateTo({
        url: '/pages/user/profile?id=' + userId
    });
}
</script>

<style lang="scss" scoped>
.author-bar {
    display: flex;
    align-items: center;
    padding: $base-spacing;

    .avatar {
        flex-shrink: 0;
        margin-right: 20rpx;
    }
}

.author-meta {
    display: flex;
    flex-direction: column;
    gap: 8rpx;
}

.nickname-row {
    display: flex;
    align-items: center;
    gap: 10rpx;
}

.nickname {
    font-size: 28rpx;
    font-weight: 600;
    color: #333;
}

.follow-btn {
    background-color: $-color-theme;
    line-height: 1;
    padding: 15rpx 30rpx;
    font-size: 28rpx;
    border-radius: 10rpx;
    margin-left: auto;
    color: #fff;
    transition: all 0.3s ease;

    &.followed {
        background-color: #f0f0f0;
        color: #666;
    }
}

.card-swiper {
    --td-swiper-radius: 0 !important;
    position: relative;
}

.post-swiper {
    width: 100%;
    height: 800rpx;
}

.post-swiper-item {
    position: relative;
    width: 100%;
    height: 100%;
}

.post-swiper-image {
    display: block;
    width: 100%;
    height: 100%;
}

.post-swiper-fraction {
    position: absolute;
    right: 24rpx;
    bottom: 24rpx;
    z-index: 3;
    padding: 4rpx 16rpx;
    border-radius: 999rpx;
    background: rgba(0, 0, 0, 0.45);
    color: #fff;
    font-size: 24rpx;
    line-height: 1.5;
}

.container {
    padding: 0 32rpx 24rpx;
}

.content-rich {
    display: block;
    line-height: 1.8;
}

.time {
    font-size: 24rpx;
    color: #999;
    margin-top: 20rpx;
}

.bottom-spacer {
    height: 200rpx;
}

.reply-data-wrap {
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    display: flex;
    padding: 20rpx;
    border-top: 1px solid #eee;
    background-color: #fff;
    padding-bottom: env(safe-area-inset-bottom);

    .tips-wrap {
        display: flex;
        align-items: center;
        flex: 1;
        background-color: #f3f4f6;
        color: #999;
        padding: 20rpx 40rpx;
        border-radius: 100rpx;
        font-size: 28rpx;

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
    left: 0;
    right: 0;
    bottom: 0;
    display: flex;
    flex-direction: column;
    padding: 20rpx;
    border-top: 1px solid #eee;
    background-color: #fff;
    padding-bottom: env(safe-area-inset-bottom);

    .textarea {
        width: calc(100% - 40rpx);
        border-radius: 10rpx;
        background-color: #f3f4f6;
        padding: 20rpx;
    }
}

.reply-tool-wrap {
    margin-top: 20rpx;
    display: flex;
    justify-content: flex-end;

    .tool-item {
        margin-left: 20rpx;
    }
}
</style>
