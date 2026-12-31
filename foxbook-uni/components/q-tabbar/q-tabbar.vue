<template>
	<view style="height: calc(60px + env(safe-area-inset-bottom));"></view>
	<view class="tab-bar">
		<view v-for="(item, index) in tabbarStore.tabList" :key="index" class="tab-bar-item"
			:class="{ 'tab-active': props.selected === index, 'tab-bar-item--publish': item.isPublish }" @tap="switchTab(index)">
			<t-badge :count="item.msgCount" :max-count="99" :offset="[-5, -5]">
				<view class="tab-bar-item__inner">
					<view v-if="item.isPublish" class="publish-icon"><t-icon name="add" size="44rpx" /></view>
					<t-icon v-else :name="icons[index]" size="42rpx" />
					<view class="tab-bar-text" :class="{ active: props.selected === index }">
						{{ item.text }}
					</view>
				</view>
			</t-badge>
		</view>
	</view>
</template>

<script setup>
import { onShow } from '@dcloudio/uni-app';
import { useTabbarStore } from '@/store/tabbar';

// 定义props
const props = defineProps({
	selected: {
		type: Number,
		default: 0
	}
});

// 获取store实例
const tabbarStore = useTabbarStore();
const icons = ['compass', 'view-module', 'add', 'chat', 'user'];

onShow(() => {
	tabbarStore.getMessageStats();
});

// 方法
const switchTab = (index) => {
	const page = tabbarStore.tabList[index];

	if (page.isPublish) {
		uni.navigateTo({
			url: page.pagePath
		});
	} else {
		uni.switchTab({
			url: page.pagePath
		});
	}
};
</script>

<style scoped>
.tab-bar {
	position: fixed;
	bottom: 0;
	left: 0;
	right: 0;
	height: 60px;
	background: #ffffff;
	display: flex;
	padding-left: 20rpx;
	padding-right: 20rpx;
	padding-bottom: env(safe-area-inset-bottom);
	z-index: 9999;
	box-shadow: 0 -2rpx 14rpx rgba(14, 44, 34, .05);
}
.tab-bar-item, .tab-bar-item__inner, .publish-icon {
	display: flex;
	justify-content: center;
	align-items: center;
}
.tab-bar-item { flex: 1; color: #666e75; }
.tab-bar-item__inner { flex-direction: column; gap: 4rpx; }
.tab-bar-text { font-size: 22rpx; line-height: 1.2; }
.tab-active, .tab-bar-item--publish { color: var(--fox-color-brand-text); font-weight: 600; }
.publish-icon {
	width: 88rpx;
	height: 54rpx;
	border-radius: 22rpx;
	background: var(--fox-color-brand);
	color: var(--fox-color-on-brand);
}
</style>
