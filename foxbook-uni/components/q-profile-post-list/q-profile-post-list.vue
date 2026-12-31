<template>
	<!-- 个人页已在页头展示用户信息，列表中无需重复显示作者。 -->
	<q-post-list :post-list="postList" :load-status="loadStatus" :show-author="false" />
</template>

<script setup>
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
