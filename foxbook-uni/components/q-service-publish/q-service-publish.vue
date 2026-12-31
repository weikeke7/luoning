<template>
	<button class="reset-button publish" hover-class="pressed" @tap="emit('publish')">
		<t-icon name="add" size="36rpx" />{{ label }}
	</button>
</template>

<script setup>
defineProps({ label: { type: String, default: '发布' } });
const emit = defineEmits(['publish']);
</script>

<style scoped>
.publish {
	position: fixed;
	right: 28rpx;
	bottom: calc(44rpx + env(safe-area-inset-bottom));
	z-index: 20;
	display: flex;
	align-items: center;
	gap: 6rpx;
	padding: 0 30rpx 0 22rpx;
	line-height: 88rpx;
	border-radius: 48rpx;
	color: var(--fox-color-on-brand);
	background: var(--fox-color-brand);
	font-size: 28rpx;
	font-weight: 600;
	box-shadow: 0 8rpx 24rpx rgba(0, 139, 94, .22);
}
.pressed { background: var(--fox-color-brand-active); }
</style>
