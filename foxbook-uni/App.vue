<script>
export default {
	onLaunch: function () { },
	onShow: function () { },
	onHide: function () { }
};
</script>

<style lang="scss">
/*每个页面公共css */
page {
	font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'PingFang SC', 'Hiragino Sans GB', 'Microsoft YaHei', 'Helvetica Neue', Helvetica, Arial, sans-serif;
	color: #333333;
	font-size: 32rpx;
	line-height: 1.6;
	padding-bottom: env(safe-area-inset-bottom);
}

.container {
	padding: 20rpx;
}


// 去除button的所有默认样式，让其表现跟普通的view、text元素一样
.reset-button {
	padding: 0;
	background-color: transparent;
	margin-left: unset;
	margin-right: unset;
	/* #ifndef APP-PLUS */
	font-size: inherit;
	line-height: inherit;
	color: inherit;
	/* #endif */
	/* #ifdef APP-NVUE */
	border-width: 0;
	/* #endif */
}

/* #ifndef APP-NVUE */
.reset-button::after {
	border: none;
}

/* #endif */
</style>
