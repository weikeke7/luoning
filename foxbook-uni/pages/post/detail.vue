<template>
    <t-navbar fixed placeholder safe-area-inset-top :z-index="30">
        <template #left>
            <view class="author-bar" :style="{ width: navWidth }">
                <view class="back" aria-label="返回" @click="utils.navigateBack()">
                    <t-icon name="chevron-left" size="52rpx" />
                </view>
                <t-avatar
                    class="avatar"
                    size="62rpx"
                    shape="circle"
                    custom-style="--td-avatar-bg-color: #f2f3f5; --td-avatar-content-color: #8c8c8c;"
                    :image="avatarLoadFailed ? '' : avatarImage"
                    @error="handleAvatarError"
                    @click.stop="handleUserClick(postDetail.user.id)"
                >
                    U
                </t-avatar>
                <view class="author-meta" @click="handleUserClick(postDetail.user.id)">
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
                <view v-if="postDetail.user.id && postDetail.user.id !== userStore.userInfo?.id" class="follow-btn" :class="{ followed: isFollowing || isMutualFollowing }" @click="onFollowToggle">
                    {{ getMutualFollowText() }}
                </view>
            </view>
        </template>
    </t-navbar>

    <view v-if="swiperList.length > 0" class="card-swiper">
        <swiper class="post-swiper" :style="{ height: galleryHeight }" :current="currentMediaIndex" @change="onMediaChange">
            <swiper-item v-for="(item, index) in swiperList" :key="index">
                <view class="post-swiper-item">
                    <image class="post-swiper-image" :src="item.url" mode="aspectFill" @load="onImageLoad(index, $event)"
                        @click="previewPostMedia(index)" />
                    <QImageTags v-if="item.tags.length" :key="galleryHeight" :tags="item.tags" :limit="3" />
                </view>
            </swiper-item>
        </swiper>
        <view v-if="swiperList.length > 1" class="post-swiper-fraction">{{ currentMediaIndex + 1 }}/{{ swiperList.length }}</view>
    </view>

    <view v-if="swiperList.length > 1" class="dots">
        <view v-for="(item, index) in swiperList" :key="index" class="dot" :class="{ active: index === currentMediaIndex }" />
    </view>
    <view v-else class="intro-gap" />
    <view v-if="postDetail.title" class="post-title">{{ postDetail.title }}</view>
    <view class="container">
        <rich-text class="content-rich" :nodes="postDetail.content_html || ''"></rich-text>
        <q-poll-card
            v-if="postDetail.poll"
            :poll="postDetail.poll"
            :loading="pollSubmitting"
            @submit="onVote"
        />
        <navigator v-if="postDetail.discuss && postDetail.discuss.id && postDetail.discuss.title" class="topic"
            :url="`/pages/discuss/detail?id=${postDetail.discuss.id}`">#{{ postDetail.discuss.title }}</navigator>
        <view v-if="postDetail.created_at" class="time">
            <text>发布于 {{ formatRelativeTime(postDetail.created_at) }}</text>
            <text>{{ postDetail.view_count || 0 }} 次浏览</text>
        </view>
    </view>

    <view id="comments" class="comments-heading">共 {{ postDetail.comment_count || 0 }} 条评论</view>
    <view class="compose" @click="onReplyTool">
        <t-avatar size="58rpx" shape="circle" :image="utils.getAvatarPath(userStore.userInfo?.avatar)">我</t-avatar>
        <view class="compose-field">分享你的想法…</view>
    </view>
    <q-comment-thread
        v-for="(commentItem, index) in commentList"
        :key="commentItem.id || index"
        :comment-item="commentItem"
        :author-id="postDetail.user.id"
        :index="index"
        @reply-root="onCommentItem"
        @reply-item="onReplyChild"
        @like-root="onLikeComment"
        @like-item="onLikeChild"
        @load-more="loadChildComments"
    />
    <view v-if="!commentList.length && loadStatus === 'nomore'" class="empty-comments">还没有评论</view>
    <q-loadmore v-else :list="commentList" :status="loadStatus" />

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
                <t-button theme="primary" size="small" @click="onSubmitReply">发送</t-button>
            </view>
        </view>
    </view>

    <view v-else class="reply-data-wrap">
        <view class="tips-wrap" @click="onReplyTool">
            <t-icon name="edit-2" size="30rpx" />
            <text class="txt">说点什么吧…</text>
        </view>
        <view class="icon-item" @click.stop="onLike">
            <t-icon v-if="postDetail.is_liked" name="heart-filled" color="#ff3657" size="42rpx" />
            <t-icon v-else name="heart" size="42rpx" />
            <text class="num" v-if="postDetail.like_count">{{ postDetail.like_count }}</text>
        </view>
        <view class="icon-item" @click.stop="onFavorite">
            <t-icon v-if="postDetail.is_favorited" name="star-filled" color="#ffb020" size="42rpx" />
            <t-icon v-else name="star" size="42rpx" />
            <text class="num" v-if="postDetail.favorite_count">{{ postDetail.favorite_count }}</text>
        </view>
        <view class="icon-item" aria-label="查看评论" @click="jumpToComments">
            <t-icon name="chat" size="42rpx" />
            <text class="num">{{ postDetail.comment_count || 0 }}</text>
        </view>
        <view class="icon-item">
            <button class="reset-button share-button" open-type="share">
                <t-icon name="share" size="42rpx" />
            </button>
        </view>
    </view>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { baseAPI } from '@/api/index.js';
import { onLoad, onReachBottom, onShow, onShareAppMessage } from '@dcloudio/uni-app';
import { useUserStore } from '@/store/user.js';
import QCommentThread from '@/components/q-comment-thread/q-comment-thread.vue';
import QPollCard from '@/components/q-poll-card/q-poll-card.vue';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';
import utils from '@/utils/utils.js';
import { formatRelativeTime } from '@/utils/timeFormat.js';
import { getImageTags } from '@/utils/imageTags.js';
import { notifyPostMetricsChanged } from '@/utils/postMetricsSync.js';

const userStore = useUserStore();
const navWidth = ref('calc(100vw - 32px)');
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
// 整组图片共用首图比例，切换时不移动正文和评论。
const firstAspect = ref(0);
function onImageLoad(index, event) {
    const { width, height } = event.detail;
    if (index === 0 && width > 0 && height > 0) firstAspect.value = width / height;
}
const galleryHeight = computed(() => {
    const ratio = firstAspect.value || swiperList.value[0]?.tags.find(tag => tag.aspect)?.aspect || 1;
    return Math.round(Math.max(470, Math.min(960, 750 / ratio))) + 'rpx';
});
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
    // #ifdef MP-WEIXIN
    const capsule = uni.getMenuButtonBoundingClientRect();
    navWidth.value = capsule?.left > 0 ? `${capsule.left - 24}px` : 'calc(100vw - 120px)';
    // #endif
    postId.value = options.id;
    formData.post_id = options.id;
    getPostDetail();
});

onShareAppMessage(() => ({
    title: postDetail.value.title || '分享一篇帖子',
    path: `/pages/post/detail?id=${encodeURIComponent(postId.value)}`,
    imageUrl: swiperList.value[0]?.url
}));

function jumpToComments() {
    const query = uni.createSelectorQuery();
    query.select('#comments').boundingClientRect();
    query.select('.author-bar').boundingClientRect();
    query.selectViewport().scrollOffset();
    query.exec(([comments, bar, viewport]) => {
        if (!comments || !viewport) return;
        uni.pageScrollTo({ scrollTop: Math.max(0, viewport.scrollTop + comments.top - (bar?.bottom || 88) - 10), duration: 250 });
    });
}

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
        notifyPostMetricsChanged(postDetail.value);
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
        notifyPostMetricsChanged(res.result);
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

function onKeyboardHeightChange(event) {
    keyboardHeight.value = `${event.detail.height || 0}px`;
}

function onBlur() {
    keyboardHeight.value = '0px';
    inputFocus.value = false;
    showInput.value = false;
}

function onLike() {
    const isLiked = postDetail.value.is_liked;
    const likeCount = Number(postDetail.value.like_count || 0);

    postDetail.value.is_liked = !isLiked;
    postDetail.value.like_count = isLiked ? Math.max(likeCount - 1, 0) : likeCount + 1;
    notifyPostMetricsChanged(postDetail.value);

    baseAPI.post('post/like', {
        post_id: postId.value
    }).then((res) => {
        if (res.code === 200) {
            postDetail.value.is_liked = Boolean(res.result.is_liked);
            if (res.result.like_count !== undefined && res.result.like_count !== null) {
                postDetail.value.like_count = Number(res.result.like_count);
            }
            notifyPostMetricsChanged(postDetail.value);
            uni.showToast({
                title: res.result.is_liked ? '点赞成功' : '取消点赞',
                icon: 'none'
            });
        } else {
            postDetail.value.is_liked = isLiked;
            postDetail.value.like_count = likeCount;
            notifyPostMetricsChanged(postDetail.value);
        }
    }).catch(() => {
        postDetail.value.is_liked = isLiked;
        postDetail.value.like_count = likeCount;
        notifyPostMetricsChanged(postDetail.value);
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
            postDetail.value.is_favorited = Boolean(res.result.is_favorited);
            if (res.result.is_favorited) {
                postDetail.value.favorite_count = res.result.favorite_count !== undefined && res.result.favorite_count !== null
                    ? Number(res.result.favorite_count)
                    : Number(postDetail.value.favorite_count || 0) + 1;
                uni.showToast({
                    title: '收藏成功',
                    icon: 'none'
                });
            } else {
                postDetail.value.favorite_count = res.result.favorite_count !== undefined && res.result.favorite_count !== null
                    ? Number(res.result.favorite_count)
                    : Math.max(Number(postDetail.value.favorite_count || 0) - 1, 0);
                uni.showToast({
                    title: '取消收藏',
                    icon: 'none'
                });
            }
            notifyPostMetricsChanged(postDetail.value);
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
    if (!userId) return;
    uni.navigateTo({
        url: '/pages/user/profile?id=' + userId
    });
}
</script>

<style lang="scss" scoped>
.author-bar, .nickname-row, .comments-heading, .reply-data-wrap, .tips-wrap, .icon-item, .share-button {
    display: flex;
    align-items: center;
}
.author-bar { flex: none; gap: 12rpx; color: #222227; }
.back { display: flex; align-items: center; height: 76rpx; flex: none; }
.author-meta { flex: 1; min-width: 0; }
.nickname-row { gap: 8rpx; }
.nickname {
    font-size: 30rpx;
    font-weight: 600;
    color: #242429;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.time { display: flex; justify-content: space-between; margin-top: 26rpx; font-size: 24rpx; color: #88888f; }
.follow-btn {
    flex: none;
    padding: 0 22rpx;
    line-height: 52rpx;
    border-radius: 32rpx;
    color: var(--fox-color-brand-text);
    background: #fff;
    border: 2rpx solid var(--fox-color-brand);
    font-weight: 600;
    font-size: 26rpx;
    &.followed { border-color: #dedee2; color: #77777e; }
}
.post-title {
    padding: 0 32rpx 16rpx;
    font-size: 38rpx;
    line-height: 1.4;
    font-weight: 700;
    color: #18181b;
    word-break: break-all;
}
.card-swiper {
    position: relative;
    overflow: hidden;
    background: #f6f6f6;
}
.post-swiper { width: 100%; height: 750rpx; }
.post-swiper-item, .post-swiper-image { display: block; position: relative; width: 100%; height: 100%; }
.post-swiper-fraction {
    position: absolute;
    right: 24rpx;
    top: 22rpx;
    z-index: 3;
    padding: 6rpx 16rpx;
    border-radius: 999rpx;
    background: rgba(12, 23, 20, .58);
    color: white;
    font-size: 22rpx;
    pointer-events: none;
}
.dots { display: flex; height: 54rpx; align-items: center; justify-content: center; gap: 10rpx; }
.dot { width: 11rpx; height: 11rpx; border-radius: 50%; background: #dedee1; }
.dot.active { background: var(--fox-color-brand); }
.intro-gap { height: 30rpx; }
.container { padding: 0 32rpx 28rpx; }
.content-rich { display: block; color: #333339; font-size: 32rpx; line-height: 1.85; word-break: break-word; }
.topic { display: inline-block; color: var(--fox-color-brand-text); margin-top: 18rpx; font-size: 30rpx; word-break: break-all; }
.comments-heading {
    border-top: 1rpx solid #ececef;
    margin: 0 32rpx;
    padding: 30rpx 0 18rpx;
    font-size: 29rpx;
    color: #27272c;
    font-weight: 600;
}
.compose { display: flex; align-items: center; gap: 18rpx; padding: 6rpx 32rpx 16rpx; }
.compose-field { flex: 1; padding: 0 26rpx; line-height: 66rpx; border-radius: 36rpx; background: #f6f6f7; color: #919197; font-size: 26rpx; }
.empty-comments { text-align: center; padding: 60rpx 0; color: #888890; font-size: 26rpx; }
.bottom-spacer { height: calc(136rpx + env(safe-area-inset-bottom)); }
.reply-data-wrap, .reply-input-wrap {
    position: fixed;
    z-index: 20;
    left: 0;
    right: 0;
    bottom: 0;
    padding: 16rpx 28rpx calc(16rpx + env(safe-area-inset-bottom));
    background: #fff;
    border-top: 1rpx solid #edf1ef;
    box-shadow: 0 -8rpx 24rpx rgba(28, 62, 50, .04);
}
.reply-data-wrap { gap: 18rpx; color: #29292e; }
.tips-wrap {
    flex: 1;
    min-width: 0;
    background: #f5f5f6;
    color: #818188;
    padding: 0 24rpx;
    height: 76rpx;
    border-radius: 40rpx;
    font-size: 26rpx;
    gap: 10rpx;
}
.txt { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.icon-item, .share-button { min-height: 76rpx; min-width: 56rpx; justify-content: center; gap: 6rpx; font-size: 25rpx; }
.share-button { padding: 0; margin: 0; background: transparent; color: inherit; }
.share-button::after { border: none; }
.textarea {
    box-sizing: border-box;
    width: 100%;
    padding: 20rpx;
    border-radius: 18rpx;
    background: #f5f5f6;
    font-size: 30rpx;
}
.num { max-width: 74rpx; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.reply-tool-wrap { display: flex; justify-content: flex-end; margin-top: 16rpx; }
</style>
