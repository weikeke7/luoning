<template>
    <view class="page-container">
        <!-- 话题主体信息 -->
        <view class="topic-section">
            <!-- 话题标题 -->
            <view class="topic-header">
                <text class="topic-title">{{ discussDetail.title || '话题标题' }}</text>
            </view>

            <!-- 统计信息 -->
            <view class="topic-stats">
                <text class="stat-item">{{ total }} 篇内容</text>
                <text class="stat-item">{{ discussDetail.view_count || 0 }}次浏览</text>
            </view>

            <!-- 作者信息 -->
            <view class="author-section">
                <t-avatar
                    class="author-avatar"
                    size="40rpx"
                    shape="circle"
                    custom-style="--td-avatar-bg-color: #f2f3f5; --td-avatar-content-color: #8c8c8c;"
                    :image="avatarLoadFailed ? '' : avatarImage"
                    @error="handleAvatarError"
                >
                    U
                </t-avatar>
                <text class="author-name">{{ (discussDetail.user && discussDetail.user.nickname) || '匿名用户' }}</text>
            </view>

            <!-- 话题内容 -->
            <view v-if="discussDetail.content" class="topic-description">
                {{ discussDetail.content }}
            </view>

            <!-- 话题媒体 -->
            <view v-if="mediaEntries.length > 0" class="topic-media">
                <swiper class="topic-swiper" :indicator-dots="mediaEntries.length > 1"
                    indicator-color="rgba(255, 255, 255, 0.4)" indicator-active-color="#ffffff">
                    <swiper-item v-for="(entry, index) in mediaEntries" :key="index">
                        <view class="topic-swiper-item">
                            <image class="topic-swiper-image" :src="entry.url" mode="aspectFill"
                                @click="previewDiscussMedia(index)" />
                            <QImageTags :tags="entry.tags" :limit="3" />
                        </view>
                    </swiper-item>
                </swiper>
            </view>
        </view>

        <!-- 话题动态 -->
        <view class="posts-section">
            <view class="section-title">话题动态</view>
            <q-note-feed :posts="postList" :status="loadStatus" hide-topic @retry="getPostList" />
        </view>

        <q-service-publish label="参与话题" @publish="goToPublish" />
    </view>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { onLoad, onReachBottom } from '@dcloudio/uni-app';
import { baseAPI } from '@/api/index.js';
import utils from '@/utils/utils.js';
import { getImageTags } from '@/utils/imageTags.js';
import QImageTags from '@/components/q-image-tags/q-image-tags.vue';


const discussId = ref('');
const discussDetail = ref({ user: {}, media: [] });
const avatarLoadFailed = ref(false);
const avatarImage = computed(() => utils.getAvatarPath(discussDetail.value?.user?.avatar));
const mediaEntries = ref([]);
const postList = ref([]);
const page = ref(1);
const loadStatus = ref('more');
const total = ref(0);

// 头像地址变化时重新尝试加载，失败后显示 TDesign 字符头像。
watch(avatarImage, () => {
    avatarLoadFailed.value = false;
});

onLoad((options) => {
    discussId.value = options && options.id ? options.id : '';
    getDiscussDetail();
    getPostList();
});

onReachBottom(() => {
    if (loadStatus.value === 'more') getPostList();
});

function handleAvatarError() {
    avatarLoadFailed.value = true;
}

function getDiscussDetail() {
    baseAPI.get('discuss/getInfo', { id: discussId.value }).then((res) => {
        if (res && res.code === 200) {
            discussDetail.value = res.result || {};
            const media = res.result && Array.isArray(res.result.media) ? res.result.media : [];
            const mediaTags = res.result ? res.result.media_tags : {};
            mediaEntries.value = media.map((url) => ({
                url: utils.imgPath(url),
                tags: getImageTags(mediaTags, url)
            }));
        }
    });
}

function previewDiscussMedia(index) {
    utils.previewImage(mediaEntries.value.map((entry) => entry.url), index);
}

async function getPostList() {
    if (loadStatus.value === 'loading' || loadStatus.value === 'nomore') return;
    loadStatus.value = 'loading';
    try {
        const res = await baseAPI.post('post/getListByPage', {
            page: page.value,
            queryForm: { discuss_id: discussId.value }
        });
        if (res.code !== 200 || !Array.isArray(res.result?.list)) {
            loadStatus.value = 'error';
            return;
        }
        const { list, hasMore } = res.result;
        postList.value.push(...list);
        total.value = res.result.total ?? postList.value.length;
        page.value += 1;
        loadStatus.value = hasMore && list.length ? 'more' : 'nomore';
    } catch {
        loadStatus.value = 'error';
    }
}

function goToPublish() {
    uni.navigateTo({
        url: `/pages/post/publish?discuss_id=${discussId.value}`
    });
}
</script>

<style lang="scss" scoped>
.page-container {
    min-height: 100vh;
    background: var(--fox-page-bg);
}

.topic-section {
    background: #ffffff;
    padding: 28rpx 30rpx 12rpx;
}

/* 话题标题 */
.topic-header {
    margin-bottom: 20rpx;
}

.topic-title {
    font-size: 36rpx;
    font-weight: 600;
    color: #212529;
    line-height: 1.4;
}

/* 统计信息 */
.topic-stats {
    display: flex;
    gap: 24rpx;
    margin-bottom: 20rpx;
}

.stat-item {
    font-size: 26rpx;
    color: #6c757d;
}

/* 作者信息 */
.author-section {
    display: flex;
    align-items: center;
    gap: 12rpx;
    margin-bottom: 40rpx;
}

.author-avatar {
    flex-shrink: 0;
}

.author-name {
    font-size: 28rpx;
    font-weight: 500;
    color: #212529;
}

/* 话题内容 */
.topic-description {
    font-size: 28rpx;
    color: #495057;
    line-height: 1.6;
    margin-bottom: 24rpx;
}

.topic-media {
    margin-bottom: 24rpx;
    border-radius: 20rpx;
    overflow: hidden;
}

.topic-swiper {
    width: 100%;
    height: 400rpx;
}

.topic-swiper-item {
    position: relative;
    width: 100%;
    height: 100%;
}

.topic-swiper-image {
    display: block;
    width: 100%;
    height: 100%;
}

.posts-section {
    padding: 24rpx 12rpx calc(150rpx + env(safe-area-inset-bottom));
}

.section-title {
    font-size: 32rpx;
    font-weight: 500;
    color: #212529;
    margin: 0 12rpx 18rpx;
}
</style>
