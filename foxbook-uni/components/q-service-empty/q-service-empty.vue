<template>
	<q-empty :description="title" :emoji="emoji" />
</template>

<script setup>
defineProps({ emoji: String, title: { type: String, default: '暂无内容' } });
</script>
