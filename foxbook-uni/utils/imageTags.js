// 图片标签：与图片 object key 绑定的轻量标签工具，标签单独存储，不影响原有图片字段。
export const IMAGE_TAG_MAX_PER_IMAGE = 3;
export const IMAGE_TAG_MAX_LENGTH = 8;

export const IMAGE_TAG_PRESETS = {
	post: ['实拍', '原创', '日常', '分享', '干货', '求助', '避坑', '开箱'],
	discuss: ['实拍', '话题', '讨论', '求助', '分享', '日常', '观点', '投票'],
	secondhand: ['实拍', '全新', '几乎全新', '轻微使用', '可小刀', '包邮', '可自提', '支持验货'],
	ride: ['实拍', '拼车', '顺风车', '可带货', '准时出发', '可商量'],
	job: ['实拍', '急招', '包吃住', '可日结', '有提成', '环境好', '可兼职'],
	poll: ['实拍', '示意图', '对比图', '投票']
};

/**
 * 统一标签结构：{ text, x, y, aspect }。
 * x、y 为图片内归一化坐标（0~1，相对原图）；aspect 为原图宽高比；老数据纯文本标签 x/y/aspect 为 null。
 */
export function normalizeImageTags(tags) {
	if (!Array.isArray(tags)) {
		return [];
	}
	const result = [];
	tags.forEach((tag) => {
		if (typeof tag === 'string') {
			const text = tag.trim();
			if (text) {
				result.push({ text, x: null, y: null, aspect: null });
			}
			return;
		}
		if (!tag || typeof tag !== 'object') {
			return;
		}
		const text = String(tag.text ?? tag.tag ?? tag.label ?? '').trim();
		if (!text) {
			return;
		}
		const x = tag.x;
		const y = tag.y;
		const hasPosition = x !== null && x !== undefined && x !== ''
			&& y !== null && y !== undefined && y !== '';
		if (hasPosition) {
			const nx = Number(x);
			const ny = Number(y);
			if (Number.isFinite(nx) && Number.isFinite(ny) && nx >= 0 && nx <= 1 && ny >= 0 && ny <= 1) {
				const aspectValue = Number(tag.aspect);
				result.push({
					text,
					x: Number(nx.toFixed(4)),
					y: Number(ny.toFixed(4)),
					aspect: Number.isFinite(aspectValue) && aspectValue > 0
						? Number(aspectValue.toFixed(4))
						: 1
				});
				return;
			}
		}
		result.push({ text, x: null, y: null, aspect: null });
	});
	return result.slice(0, IMAGE_TAG_MAX_PER_IMAGE);
}

/** 从 { 图片key: [标签] } 映射中读取某张图片的标签。 */
export function getImageTags(map, key) {
	if (!map || !key || typeof map !== 'object') {
		return [];
	}
	const tags = map[key];
	return normalizeImageTags(tags);
}

/** 把带 tags 的图片项（上传后的 object key）转换成提交给后端的标签映射。 */
export function buildImageTagMap(items) {
	const map = {};
	(items || []).forEach((item) => {
		const key = item && (item.key || item.objectKey || item.uploadedKey);
		const tags = item && Array.isArray(item.tags) ? normalizeImageTags(item.tags) : [];
		if (key && tags.length) {
			map[key] = tags;
		}
	});
	return map;
}
