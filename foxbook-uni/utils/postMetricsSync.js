import { onMounted, onUnmounted } from 'vue';

const POST_METRICS_EVENT = 'post:metrics-updated';
const COUNT_FIELDS = ['view_count', 'like_count', 'comment_count', 'favorite_count'];
const BOOLEAN_FIELDS = ['is_liked', 'is_favorited'];

function normalizeCount(value) {
	if (value === null || value === undefined || value === '') return null;
	const count = Number(value);
	return Number.isFinite(count) ? count : null;
}

// 详情接口和互动接口返回的是权威值，列表只同步对应帖子的字段，避免返回时整页重载。
export function notifyPostMetricsChanged(post) {
	const id = String(post?.id || '');
	if (!id) return;

	const payload = { id };
	for (const field of COUNT_FIELDS) {
		const value = normalizeCount(post[field]);
		if (value !== null) payload[field] = value;
	}
	for (const field of BOOLEAN_FIELDS) {
		if (typeof post[field] === 'boolean') payload[field] = post[field];
	}
	if (Object.keys(payload).length > 1) {
		uni.$emit(POST_METRICS_EVENT, payload);
	}
}

export function usePostMetricsSync(getPosts) {
	const handleMetricsUpdated = (payload) => {
		const id = String(payload?.id || '');
		if (!id) return;

		for (const post of getPosts() || []) {
			if (!post || String(post.id) !== id) continue;

			for (const field of COUNT_FIELDS) {
				const value = normalizeCount(payload[field]);
				if (value !== null) post[field] = value;
			}
			for (const field of BOOLEAN_FIELDS) {
				if (typeof payload[field] === 'boolean') post[field] = payload[field];
			}
		}
	};

	onMounted(() => {
		uni.$on(POST_METRICS_EVENT, handleMetricsUpdated);
	});
	onUnmounted(() => {
		uni.$off(POST_METRICS_EVENT, handleMetricsUpdated);
	});
}
