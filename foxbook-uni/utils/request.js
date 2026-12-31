import { useUserStore } from '@/store/user';
import utils from '@/utils/utils.js';

export default {
	request(options = {}) {
		return new Promise((resolve, reject) => {
			const userStore = useUserStore();
			options.header = options.header || {};

			if (userStore.token) {
				options.header.Authorization = userStore.token;
			}

			options.complete = (response) => {
				const statusCode = Number(response?.statusCode || 0);
				let payload = response?.data;
				if (typeof payload === 'string') {
					try {
						payload = JSON.parse(payload);
					} catch (error) {
						payload = null;
					}
				}
				const data = payload && typeof payload === 'object' ? payload : {};
				const hasCode = data.code !== undefined && data.code !== null && data.code !== '';
				// 没有标准 code 响应包时不能把 HTTP 200 当业务成功，例如 HTML/空响应
				const code = hasCode ? Number(data.code) : (statusCode === 200 ? 500 : statusCode);
				const message = data.message || data.msg || (!hasCode && statusCode === 200
					? '服务器响应异常'
					: (statusCode === 401 ? '请先登录后再继续' : '请求失败'));

				if (statusCode === 200) {
					if (code == 400) {
						setTimeout(() => {
							uni.showToast({
								title: message,
								icon: "none"
							}, 500);
						})
					}

					if (code == 2001) {
						userStore.logout();
						utils.doLogin()
					}

					resolve({
						...data,
						message
					})
					return;
				}

				if (statusCode === 401 || code === 2001) {
					userStore.logout();
					utils.doLogin();
				}

				if (statusCode >= 400 || message) {
					uni.showToast({
						title: message,
						icon: "none"
					});
				}

				resolve({
					code: data.code || code || 500,
					...data,
					message
				});
			}

			uni.request(options)
		})
	},

	post(url, data = {}, header = {}) {

		let options = {
			url: url,
			data: data,
			header: header,
			method: "POST"
		}

		return this.request(options);
	},

	get(url, data = {}, header = {}) {
		let options = {
			url: url,
			data: data,
			header: header
		}

		return this.request(options);
	}
};
