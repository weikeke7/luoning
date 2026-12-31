export function getPreviewText(post) {
	const content = post?.content || '';
	if (!looksLikeMarkdown(content)) {
		return content;
	}

	return content
		.replace(/```[\s\S]*?```/g, ' ')
		.replace(/^#{1,6}\s+/gm, '')
		.replace(/^>\s?/gm, '')
		.replace(/^([-*+]|\d+\.)\s+/gm, '')
		.replace(/!\[(.*?)\]\((.*?)\)/g, '$1')
		.replace(/\[(.*?)\]\((.*?)\)/g, '$1')
		.replace(/[*_`>#-]/g, ' ')
		.replace(/\s+/g, ' ')
		.trim();
}

function looksLikeMarkdown(content) {
	return /```[\s\S]*?```/.test(content)
		|| /^#{1,6}\s+/m.test(content)
		|| /^>\s?/m.test(content)
		|| /^([-*+]|\d+\.)\s+/m.test(content)
		|| /!\[[^\]]*\]\(([^)]+)\)/.test(content)
		|| /\[[^\]]+\]\(([^)]+)\)/.test(content)
		|| /`[^`\n]+`/.test(content)
		|| /(\*\*|__)\S[\s\S]*?\1/.test(content);
}
