<template>
	<view class="level-page">
		<view v-if="loading && !growth" class="state-card">
			<t-loading />
			<text>正在加载等级信息</text>
		</view>
		<view v-else-if="errorMessage && !growth" class="state-card error-state">
			<text>{{ errorMessage }}</text>
			<t-button size="small" theme="primary" @click="loadAll">重新加载</t-button>
		</view>
		<template v-else-if="growth">
			<view class="level-card">
				<view class="level-kicker">我的社区等级</view>
				<view class="level-name-row">
					<view class="level-number" :style="{ color: growth.level?.color || colorTheme, borderColor: growth.level?.color || colorTheme }">Lv{{ growth.level?.level || 1 }}</view>
					<view class="level-name">{{ growth.level?.name || '社区新人' }}</view>
				</view>
				<view class="experience">{{ growth.experience || 0 }} <text>成长值</text></view>
				<view class="progress-track">
					<view class="progress-value" :style="{ width: `${Math.round((growth.progress || 0) * 100)}%`, backgroundColor: growth.level?.color || colorTheme }"></view>
				</view>
				<view class="progress-meta">
					<text>本级起点 {{ growth.current_level_experience || 0 }}</text>
					<text v-if="growth.next_level_experience != null">再获得 {{ growth.remaining_experience }} 成长值升级</text>
					<text v-else>已达到最高等级</text>
				</view>
			</view>

			<view class="rule-tip">
				<t-icon name="info-circle" size="32rpx" :color="colorTheme" />
				<text>发布内容、参与评论以及收到其他成员的真实互动，都会增加成长值。</text>
			</view>

			<view class="section-heading">
				<view>
					<view class="section-title">成长明细</view>
					<view class="section-desc">每一次增加、撤销和人工调整都会记录</view>
				</view>
			</view>
			<view v-if="logs.length" class="log-list">
				<view v-for="item in logs" :key="item.id" class="log-item">
					<view class="log-copy">
						<view class="log-reason">{{ item.reason || '成长值变动' }}</view>
						<view class="log-time">{{ formatRelativeTime(item.created_at) }} · 变动后 {{ item.balance_after }}</view>
					</view>
					<view class="log-delta" :class="item.delta >= 0 ? 'positive' : 'negative'">
						{{ item.delta > 0 ? '+' : '' }}{{ item.delta }}
					</view>
				</view>
			</view>
			<q-empty v-else-if="!logLoading" description="还没有成长记录，去社区参与互动吧" />
			<q-loadmore v-if="logs.length || logLoading" :list="logs" :status="loadStatus" />
			<view v-if="errorMessage && growth" class="inline-error" @click="loadLogs(true)">{{ errorMessage }}，点击重试</view>
		</template>
	</view>
</template>

<script setup>
import { ref } from 'vue'
import { onLoad, onPullDownRefresh, onReachBottom } from '@dcloudio/uni-app'
import { baseAPI } from '@/api/index.js'
import { formatRelativeTime } from '@/utils/timeFormat.js'
import { colorTheme } from '@/core/theme.js'

const growth = ref(null)
const logs = ref([])
const loading = ref(false)
const logLoading = ref(false)
const errorMessage = ref('')
const page = ref(1)
const loadStatus = ref('more')

onLoad(loadAll)
onReachBottom(() => {
	if (loadStatus.value === 'more') loadLogs(false)
})
onPullDownRefresh(async () => {
	await loadAll()
	uni.stopPullDownRefresh()
})

async function loadAll() {
	loading.value = true
	errorMessage.value = ''
	page.value = 1
	logs.value = []
	loadStatus.value = 'more'
	try {
		const res = await baseAPI.get('/me/level')
		if (!baseAPI.isSuccess(res)) throw new Error(res.message || '等级信息加载失败')
		growth.value = res.data
		await loadLogs(true)
	} catch (error) {
		errorMessage.value = error?.message || '等级信息加载失败，请检查网络后重试'
	} finally {
		loading.value = false
	}
}

async function loadLogs(reset) {
	if (logLoading.value || (!reset && loadStatus.value !== 'more')) return
	if (reset) {
		page.value = 1
		logs.value = []
		loadStatus.value = 'more'
	}
	logLoading.value = true
	loadStatus.value = 'loading'
	errorMessage.value = ''
	try {
		const res = await baseAPI.get('/me/experience-logs', { page: page.value, page_size: 20 })
		if (!baseAPI.isSuccess(res)) throw new Error(res.message || '成长明细加载失败')
		logs.value.push(...(res.data || []))
		loadStatus.value = res.meta?.has_more ? 'more' : 'nomore'
		if (res.meta?.has_more) page.value += 1
	} catch (error) {
		loadStatus.value = 'more'
		errorMessage.value = error?.message || '成长明细加载失败'
	} finally {
		logLoading.value = false
	}
}
</script>

<style lang="scss" scoped>
.level-page {
	min-height: 100vh;
	padding: 28rpx 28rpx calc(40rpx + env(safe-area-inset-bottom));
	background: #f5f7fa;
}

.state-card,
.error-state {
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 18rpx;
	min-height: 360rpx;
	padding: 32rpx;
	border-radius: 28rpx;
	background: #fff;
	color: #86909c;
}

.error-state {
	flex-direction: column;
	color: #d4380d;
}

.level-card {
	padding: 36rpx;
	border-radius: 32rpx;
	background: linear-gradient(145deg, #17233b, #273654);
	box-shadow: 0 18rpx 46rpx rgba(23, 35, 59, .18);
	color: #fff;
}

.level-kicker { color: rgba(255, 255, 255, .62); font-size: 24rpx; letter-spacing: 3rpx; }
.level-name-row { display: flex; align-items: center; gap: 18rpx; margin-top: 20rpx; }
.level-number { padding: 7rpx 16rpx; border: 1rpx solid; border-radius: 999rpx; font-size: 24rpx; font-weight: 700; }
.level-name { font-size: 42rpx; font-weight: 700; }
.experience { margin-top: 34rpx; font-size: 52rpx; font-weight: 700; }
.experience text { margin-left: 8rpx; font-size: 24rpx; font-weight: 400; color: rgba(255, 255, 255, .68); }
.progress-track { overflow: hidden; height: 12rpx; margin-top: 24rpx; border-radius: 999rpx; background: rgba(255, 255, 255, .16); }
.progress-value { height: 100%; border-radius: inherit; transition: width .25s ease; }
.progress-meta { display: flex; justify-content: space-between; gap: 20rpx; margin-top: 14rpx; color: rgba(255, 255, 255, .66); font-size: 22rpx; }
.rule-tip { display: flex; align-items: flex-start; gap: 14rpx; margin-top: 24rpx; padding: 24rpx; border: 1rpx solid #d6e4ff; border-radius: 24rpx; background: #f0f6ff; color: #45556c; font-size: 24rpx; line-height: 1.65; }
.rule-tip text { flex: 1; }
.section-heading { margin: 38rpx 0 18rpx; }
.section-title { color: #1f2329; font-size: 32rpx; font-weight: 700; }
.section-desc { margin-top: 6rpx; color: #86909c; font-size: 22rpx; }
.log-list { overflow: hidden; border-radius: 28rpx; background: #fff; }
.log-item { display: flex; align-items: center; gap: 20rpx; min-height: 112rpx; padding: 22rpx 26rpx; border-bottom: 1rpx solid #f0f2f5; }
.log-item:last-child { border-bottom: 0; }
.log-copy { flex: 1; min-width: 0; }
.log-reason { overflow: hidden; color: #1f2329; font-size: 28rpx; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
.log-time { margin-top: 8rpx; color: #86909c; font-size: 22rpx; }
.log-delta { font-size: 30rpx; font-weight: 700; }
.log-delta.positive { color: #389e0d; }
.log-delta.negative { color: #cf1322; }
.inline-error { min-height: 88rpx; padding: 24rpx; color: #d4380d; font-size: 24rpx; text-align: center; }

@media (min-width: 900px) {
	.level-page { max-width: 900rpx; margin: 0 auto; }
}
</style>
