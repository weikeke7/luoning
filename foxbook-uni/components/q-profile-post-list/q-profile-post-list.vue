<template>
	<!-- 个人页已在页头展示用户信息，列表中无需重复显示作者。 -->
	<view class="profile-feed">
		<q-note-feed :posts="postList" :status="loadStatus" profile @retry="emit('retry')" />
	</view>
</template>

<script setup>
const emit = defineEmits(['retry']);
defineProps({
	postList: {
		type: Array,
		default: () => []
	},
	loadStatus: {
		type: String,
		default: 'loading'
	}
});
</script>

<style scoped>
.profile-feed { padding: 14rpx 12rpx; background: var(--fox-page-bg); }
</style>
