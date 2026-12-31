<template>
	<view class="page">
		<view class="search-bar">
			<t-search
				v-model:value="keyword"
				placeholder="搜索用户、帖子、话题"
				clearable
				focus
				@change="handleChange"
				@submit="handleSearch"
				@clear="handleClear"
			/>
		</view>

		<view v-if="!searched" class="placeholder">
			<q-empty description="输入关键词搜索用户、帖子、话题" />
		</view>

		<view v-else class="result-wrap">
			<t-tabs v-model:value="tabIndex" swipeable>
				<t-tab-panel label="👤 用户" :value="0">
					<view class="tab-pane">
						<view v-if="result.users.length" class="user-list">
							<view
								v-for="user in result.users"
								:key="user.id"
								class="user-item"
								@click="goToUser(user.id)"
							>
								<t-image :src="utils.getAvatarPath(user.avatar)" width="88rpx" height="88rpx" shape="circle" />
								<view class="user-copy">
									<view class="user-name-row">
										<view class="user-name" :style="{ color: utils.getUserAuthColor(user) }">{{ user.nickname || user.username || '未知用户' }}</view>
										<t-icon
											v-if="utils.getUserAuthColor(user)"
											:name="utils.userAuthIconName"
											:color="utils.getUserAuthColor(user)"
											size="28rpx"
										/>
									</view>
									<view class="user-intro">{{ user.introduction || '这人很懒，没有留下什么...' }}</view>
								</view>
							</view>
						</view>
						<q-empty v-else description="暂无相关用户" />
					</view>
				</t-tab-panel>

				<t-tab-panel label="📄 帖子" :value="1">
					<view class="tab-pane">
						<q-note-feed v-if="result.posts.length" :posts="result.posts" status="nomore" />
						<q-empty v-else description="暂无相关帖子" />
					</view>
				</t-tab-panel>

				<t-tab-panel label="💬 话题" :value="2">
					<view class="tab-pane">
						<view v-if="result.discusses.length" class="discuss-list">
							<view
								v-for="item in result.discusses"
								:key="item.id"
								class="discuss-item"
								@click="goToDiscuss(item.id)"
							>
								<view class="discuss-title">{{ item.title }}</view>
								<view v-if="item.content" class="discuss-content">{{ item.content }}</view>
								<view class="discuss-meta">
									<text>{{ item.user?.nickname || '匿名用户' }}</text>
									<text>{{ formatRelativeTime(item.created_at) }}</text>
								</view>
							</view>
						</view>
						<q-empty v-else description="暂无相关话题" />
					</view>
				</t-tab-panel>
			</t-tabs>
		</view>
	</view>
</template>

<script setup>
import { ref } from 'vue'
import { onLoad, onUnload } from '@dcloudio/uni-app'
import { baseAPI } from '@/api/index.js'
import utils from '@/utils/utils.js'
import { formatRelativeTime } from '@/utils/timeFormat.js'

const keyword = ref('')
const tabIndex = ref(0)
const searched = ref(false)
const result = ref({
	users: [],
	posts: [],
	discusses: []
})
let searchTimer = null

onLoad((options) => {
	const initialKeyword = String(options.keyword || '').trim()
	if (!initialKeyword) {
		return
	}

	keyword.value = initialKeyword
	search()
})

onUnload(() => {
	clearSearchTimer()
})

function handleChange({ value }) {
	keyword.value = value
	clearSearchTimer()

	if (!value.trim()) {
		handleClear()
		return
	}

	searchTimer = setTimeout(() => {
		search(false)
	}, 300)
}

function handleSearch() {
	clearSearchTimer()
	search()
}

function handleClear() {
	clearSearchTimer()
	searched.value = false
	result.value = {
		users: [],
		posts: [],
		discusses: []
	}
}

function search(showEmptyToast = true) {
	const value = keyword.value.trim()
	if (!value) {
		if (showEmptyToast) {
			uni.showToast({
				title: '请输入关键词',
				icon: 'none'
			})
		}
		return
	}

	baseAPI.get('search/query', {
		keyword: value
	}).then((res) => {
		if (value !== keyword.value.trim()) return
		if (res.code !== 200) {
			uni.showToast({
				title: res.message || '搜索失败',
				icon: 'none'
			})
			return
		}

		result.value = {
			users: res.result?.users || [],
			posts: res.result?.posts || [],
			discusses: res.result?.discusses || []
		}
		searched.value = true
	}).catch(() => {
		if (value !== keyword.value.trim()) return
		uni.showToast({
			title: '搜索失败',
			icon: 'none'
		})
	})
}

function clearSearchTimer() {
	if (!searchTimer) {
		return
	}

	clearTimeout(searchTimer)
	searchTimer = null
}

function goToUser(id) {
	uni.navigateTo({
		url: `/pages/user/profile?id=${id}`
	})
}

function goToDiscuss(id) {
	uni.navigateTo({
		url: `/pages/discuss/detail?id=${id}`
	})
}
</script>

<style lang="scss" scoped>
.page {
	min-height: 100vh;
	background: var(--fox-page-bg);
}

.search-bar {
	padding: 20rpx 20rpx 0;
	background: #fff;
}

.placeholder {
	padding: 80rpx 20rpx;
}

.result-wrap {
	padding: 20rpx;
}

.tab-pane {
	padding-top: 20rpx;
}

.user-list,
.discuss-list {
	display: grid;
	gap: 20rpx;
}

.user-item,
.discuss-item {
	background: #fff;
	border-radius: 20rpx;
	padding: 24rpx;
}

.user-item {
	display: flex;
	align-items: flex-start;
	gap: 20rpx;
}

.user-copy {
	flex: 1;
	min-width: 0;
}

.user-name {
	font-size: 30rpx;
	font-weight: 600;
	color: #1f1f1f;
}

.user-name-row {
	display: flex;
	align-items: center;
	gap: 6rpx;
}

.user-intro,
.discuss-content {
	margin-top: 12rpx;
	font-size: 24rpx;
	color: #7a7a7a;
	line-height: 1.7;
}

.discuss-title {
	font-size: 30rpx;
	font-weight: 600;
	color: #1f1f1f;
	line-height: 1.5;
}

.discuss-meta {
	margin-top: 14rpx;
	display: flex;
	justify-content: space-between;
	font-size: 22rpx;
	color: #999;
}
</style>
