import { commonAPI } from '@/api/index.js';

const activeUploadTasks = new Set();

export const imageUploadSizeLimit = Object.freeze({
	size: 10,
	unit: 'MB',
	message: '图片大小不能超过 {sizeLimit}MB'
});

const resolveFilePath = (file) => {
	if (typeof file === 'string') {
		return file;
	}
	return file?.url || file?.path || file?.tempFilePath || file?.filePath || '';
};

const generateRandomFilePath = (file) => {
	const filePath = resolveFilePath(file);
	if (!filePath) {
		throw new Error('上传文件路径无效');
	}
	const cleanPath = filePath.split('?')[0];
	const lastDotIndex = cleanPath.lastIndexOf('.');
	const lastSlashIndex = Math.max(cleanPath.lastIndexOf('/'), cleanPath.lastIndexOf('\\'));
	const rawExtension = lastDotIndex > lastSlashIndex ? cleanPath.substring(lastDotIndex + 1).toLowerCase() : '';
	const extension = /^[a-z0-9]{1,5}$/.test(rawExtension) ? rawExtension : 'png';

	const now = new Date();
	const year = now.getFullYear();
	const month = String(now.getMonth() + 1).padStart(2, '0');

	const chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
	let randomStr = '';
	for (let i = 0; i < 14; i++) {
		randomStr += chars.charAt(Math.floor(Math.random() * chars.length));
	}

	return `${year}/${month}/${randomStr}.${extension}`;
}

export const getFormData = ((file) => {
	return new Promise((resolve, reject) => {
		commonAPI.get('AlibabaCloud/credential').then(res => {
			if (res.code == 200) {
				const ossInfo = res.result;
				const dir = typeof ossInfo.dir === 'string' ? ossInfo.dir : '';
				const imgUrl = `${dir}${generateRandomFilePath(file)}`;

				const formData = {
					key: imgUrl,
					policy: ossInfo.policy,
					OSSAccessKeyId: ossInfo.access_key_id,
					Signature: ossInfo.signature,
					success_action_status: '200'
				}

				resolve({ formData, host: ossInfo.host })
				return;
			}

			reject(new Error(res.message || '获取上传凭证失败'));
		})
	})
})

export const uploadImage = (file) => {
	const filePath = resolveFilePath(file);
	if (!filePath) {
		uni.showToast({ title: '上传文件路径无效，请重新选择图片', icon: 'none' });
		return Promise.reject(new Error('上传文件路径无效'));
	}
	return getFormData(file).then(({ formData, host }) => new Promise((resolve, reject) => {
		const uploadTask = uni.uploadFile({
			url: host,
			filePath,
			name: 'file',
			formData,
			success(response) {
				if (response.statusCode >= 200 && response.statusCode < 300) {
					resolve(formData.key);
					return;
				}

				reject(new Error('图片上传失败，状态码：' + response.statusCode));
			},
			fail(error) {
				reject(error);
			},
			complete() {
				activeUploadTasks.delete(uploadTask);
			}
		});

		activeUploadTasks.add(uploadTask);
	})).catch((error) => {
		console.error('上传失败', error);
		uni.showToast({
			title: '上传失败，请稍后重试',
			icon: 'none'
		});
		throw error;
	});
}

// 微信开发者工具的 chooseAvatar 没有权限，真机小程序再使用系统头像选择器
export const canUseWechatChooseAvatar = () => {
	let canUse = false;
	// #ifdef MP-WEIXIN
	canUse = uni.getSystemInfoSync().platform !== 'devtools';
	// #endif
	return canUse;
};

export const chooseAvatarImage = () => {
	return new Promise((resolve, reject) => {
		uni.chooseImage({
			count: 1,
			sizeType: ['compressed'],
			sourceType: ['album', 'camera'],
			success(res) {
				const file = (res.tempFiles || [])[0];
				const url = file?.path || file?.tempFilePath || res.tempFilePaths?.[0] || '';
				if (url) {
					resolve(url);
					return;
				}
				reject(new Error('选择图片失败'));
			},
			fail: reject
		});
	});
};

export const abortUploads = () => {
	activeUploadTasks.forEach((task) => task.abort());
	activeUploadTasks.clear();
}
