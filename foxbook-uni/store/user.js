import {
	defineStore
} from 'pinia';
import {
	baseAPI
} from '@/api/index';

const getWxCode = () => {
	return new Promise((resolve, reject) => {
		wx.login({
			success: (wxRes) => {
				if (!wxRes.code) {
					reject(new Error('获取微信登录凭证失败'));
					return;
				}
				resolve(wxRes.code)
			},
			fail: () => {
				reject(new Error('获取微信登录凭证失败'));
			}
		})
	})
}

const getAccessData = (code) => {
	return new Promise((resolve, reject) => {
		baseAPI.post('auth/mnpLogin', {
			code
		}).then(res => {
			// 登录失败时不能把空 result 当成功数据交给 login，否则会读取 undefined.token 崩溃
			if (res.code != 200 || !res.result || !res.result.token) {
				reject(new Error(res.message || '微信登录失败'));
				return;
			}
			resolve(res.result);
		}).catch((error) => {
			reject(error);
		})
	})
}


export const useUserStore = defineStore('user', {
	state: () => {
		return {
			messageStats: null,
			token: uni.getStorageSync('token') || null,
			userInfo: uni.getStorageSync('userInfo') || null
		};
	},
	actions: {
		// 设置token
		setToken(token) {
			this.token = token;
			uni.setStorageSync('token', token);
		},
		// 设置用户信息
		setUserInfo(userInfo) {
			this.userInfo = userInfo;
			uni.setStorageSync('userInfo', userInfo);
		},
		// 保存登录信息
		login(loginData) {
			if (!loginData || typeof loginData !== 'object') {
				return;
			}

			if (loginData.token) {
				this.setToken(loginData.token);
			}

			if (loginData.user) {
				this.setUserInfo(loginData.user);
			}
		},
		// 退出登录
		logout() {
			this.token = null;
			this.userInfo = null;
			this.messageStats = null;
			uni.removeStorageSync('token');
			uni.removeStorageSync('userInfo');
		},
		async mnpLogin() {
			const code = await getWxCode();
			const accessData = await getAccessData(code);
			this.login(accessData);
			return accessData
		}
	}
});
