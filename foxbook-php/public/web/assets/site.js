(() => {
    const queryAll = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    const escapeHtml = (value) => String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const buildOssObjectKey = (file) => {
        const now = new Date();
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const extension = (file.name.split('.').pop() || 'png').toLowerCase();
        const random = Array.from({ length: 14 }, () => 'abcdefghijklmnopqrstuvwxyz0123456789'[Math.floor(Math.random() * 36)]).join('');

        return `${now.getFullYear()}/${month}/${random}.${extension}`;
    };

    const requestOssCredential = async () => {
        const response = await fetch('/AlibabaCloud/credential', {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const payload = await response.json();

        if (!response.ok || payload.code !== 200 || !payload.result) {
            throw new Error(payload.message || '获取上传凭证失败');
        }

        return payload.result;
    };

    const uploadFileObjectToOss = async (file) => {
        const credentialPayload = await requestOssCredential();
        const dir = typeof credentialPayload.dir === 'string' ? credentialPayload.dir : '';
        const key = `${dir}${buildOssObjectKey(file)}`;
        const formData = new FormData();

        formData.append('key', key);
        formData.append('policy', credentialPayload.policy);
        formData.append('x-oss-signature-version', credentialPayload.x_oss_signature_version);
        formData.append('x-oss-credential', credentialPayload.x_oss_credential);
        formData.append('x-oss-date', credentialPayload.x_oss_date);
        formData.append('x-oss-signature', credentialPayload.signature);
        formData.append('x-oss-security-token', credentialPayload.security_token);
        formData.append('success_action_status', '200');
        formData.append('file', file);

        await new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', credentialPayload.host, true);
            xhr.onload = () => (xhr.status === 200 ? resolve() : reject(new Error(`上传失败：${xhr.status}`)));
            xhr.onerror = () => reject(new Error('上传请求失败，请稍后重试'));
            xhr.timeout = 30000;
            xhr.ontimeout = () => reject(new Error('上传超时，请稍后重试'));
            xhr.send(formData);
        });

        return {
            key,
            url: `${credentialPayload.host}/${key}`,
        };
    };

    const uploadFileToOss = async (file) => (await uploadFileObjectToOss(file)).url;

    const getInteractiveTarget = (target) => (
        target instanceof Element
            ? target.closest('a, button, input, textarea, select, label, summary, [role="button"], [role="link"]')
            : null
    );

    const openPostCard = (url, inNewTab = false) => {
        if (!url) {
            return;
        }

        if (inNewTab) {
            window.open(url, '_blank', 'noopener');
            return;
        }

        window.location.href = url;
    };

    const bindPostCardNavigation = (root = document) => {
        const cards = root instanceof Element && root.matches('[data-post-card-url]')
            ? [root]
            : queryAll('[data-post-card-url]', root);

        cards.forEach((card) => {
            if (card.dataset.postCardBound === '1') {
                return;
            }

            card.dataset.postCardBound = '1';

            card.addEventListener('click', (event) => {
                const interactiveTarget = getInteractiveTarget(event.target);
                if (event.defaultPrevented || event.button !== 0 || (interactiveTarget && interactiveTarget !== card)) {
                    return;
                }

                const selection = window.getSelection?.();
                if (selection && String(selection).trim() !== '') {
                    return;
                }

                openPostCard(card.dataset.postCardUrl || '', event.metaKey || event.ctrlKey);
            });

            card.addEventListener('keydown', (event) => {
                const interactiveTarget = getInteractiveTarget(event.target);
                if ((interactiveTarget && interactiveTarget !== card) || (event.key !== 'Enter' && event.key !== ' ')) {
                    return;
                }

                event.preventDefault();
                openPostCard(card.dataset.postCardUrl || '', event.metaKey || event.ctrlKey);
            });
        });
    };

    const initAuthSwitch = () => {
        const switchRoot = document.querySelector('[data-auth-switch]');
        if (!switchRoot) {
            return;
        }

        const buttons = queryAll('[data-auth-target]', switchRoot);
        const panels = queryAll('[data-auth-panel]');
        const defaultPanel = switchRoot.dataset.authDefault || buttons[0]?.dataset.authTarget || '';

        const activatePanel = (target) => {
            buttons.forEach((button) => {
                const active = button.dataset.authTarget === target;
                button.classList.toggle('active', active);
                button.setAttribute('aria-selected', active ? 'true' : 'false');
            });

            panels.forEach((panel) => {
                const active = panel.dataset.authPanel === target;
                panel.classList.toggle('active', active);
                panel.hidden = !active;
            });
        };

        buttons.forEach((button) => {
            button.setAttribute('role', 'tab');
            button.addEventListener('click', () => activatePanel(button.dataset.authTarget || defaultPanel));
        });

        activatePanel(defaultPanel);
    };

    const getFeedbackNode = (button) => {
        const row = button.closest('.verification-row');
        if (!row) {
            return null;
        }

        let node = row.parentElement?.querySelector('[data-auth-feedback]');
        if (!node) {
            node = document.createElement('p');
            node.className = 'inline-hint auth-script-message';
            node.dataset.authFeedback = '1';
            row.insertAdjacentElement('afterend', node);
        } else {
            node.classList.add('auth-script-message');
        }

        return node;
    };

    const setFeedbackMessage = (button, text, isError = false) => {
        const node = getFeedbackNode(button);
        if (!node) {
            return;
        }

        node.textContent = text;
        node.classList.toggle('error', isError);
    };

    const startCountdown = (button, seconds = 60) => {
        let remaining = seconds;
        button.disabled = true;
        button.textContent = `${remaining}s`;

        const timer = window.setInterval(() => {
            remaining -= 1;
            if (remaining <= 0) {
                window.clearInterval(timer);
                button.disabled = false;
                button.textContent = '发送验证码';
                return;
            }

            button.textContent = `${remaining}s`;
        }, 1000);
    };

    const initEmailCodeButtons = () => {
        queryAll('[data-send-code]').forEach((button) => {
            if (button.dataset.bound === '1') {
                return;
            }

            button.dataset.bound = '1';
            button.addEventListener('click', async () => {
                const form = button.closest('form');
                const emailInput = form?.querySelector('input[name="email"]');
                const email = emailInput ? emailInput.value.trim() : '';
                const scene = button.dataset.scene || form?.querySelector('input[name="scene"]')?.value || 'login';

                if (!email) {
                    setFeedbackMessage(button, '请先输入邮箱地址。', true);
                    return;
                }

                button.disabled = true;
                const originalText = button.textContent;
                button.textContent = '发送中...';

                try {
                    const response = await fetch('/account/email-code', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: new URLSearchParams({ email, scene }).toString(),
                    });

                    const data = await response.json();
                    if (!response.ok || data.code !== 200) {
                        throw new Error(data.message || '发送失败，请稍后重试。');
                    }

                    setFeedbackMessage(button, data.message || '验证码已发送，请注意查收。');
                    startCountdown(button);
                } catch (error) {
                    button.disabled = false;
                    button.textContent = originalText;
                    setFeedbackMessage(button, error.message || '发送失败，请稍后重试。', true);
                }
            });
        });
    };

    const initTabs = () => {
        queryAll('[data-tabs-root]').forEach((root) => {
            const tabs = queryAll('[data-tab]', root);
            const panels = queryAll('[data-tab-panel]', root);
            const defaultTab = root.dataset.tabsDefault || tabs[0]?.dataset.tab || '';

            if (!tabs.length || !panels.length) {
                return;
            }

            const switchTab = (name) => {
                tabs.forEach((tab) => {
                    const active = tab.dataset.tab === name;
                    tab.classList.toggle('is-active', active);
                    tab.setAttribute('aria-selected', active ? 'true' : 'false');
                });

                panels.forEach((panel) => {
                    const active = panel.dataset.tabPanel === name;
                    panel.classList.toggle('is-active', active);
                    panel.hidden = !active;
                });
            };

            tabs.forEach((tab) => {
                tab.setAttribute('role', 'tab');
                tab.addEventListener('click', () => switchTab(tab.dataset.tab || defaultTab));
            });

            switchTab(defaultTab);
        });
    };

    const initCarousel = () => {
        const carousel = document.querySelector('[data-carousel]');
        if (!carousel) {
            return;
        }

        const slides = queryAll('.hero-slide', carousel);
        const dots = queryAll('.hero-dot', carousel);
        let currentSlide = 0;
        let timer = null;

        const showSlide = (index) => {
            if (!slides.length) {
                return;
            }

            currentSlide = (index + slides.length) % slides.length;
            slides.forEach((slide, slideIndex) => slide.classList.toggle('active', slideIndex === currentSlide));
            dots.forEach((dot, dotIndex) => dot.classList.toggle('active', dotIndex === currentSlide));
        };

        const stopCarousel = () => {
            if (timer !== null) {
                window.clearInterval(timer);
                timer = null;
            }
        };

        const startCarousel = () => {
            stopCarousel();
            if (slides.length <= 1) {
                return;
            }

            timer = window.setInterval(() => showSlide(currentSlide + 1), 5000);
        };

        dots.forEach((dot, index) => {
            dot.addEventListener('click', () => {
                stopCarousel();
                showSlide(index);
                startCarousel();
            });
        });

        showSlide(0);
        startCarousel();
    };

    const renderPostCard = (post) => {
        const article = document.createElement('article');
        article.className = 'post-card post-card-rich post-card-link';
        article.dataset.postCardUrl = post.url || '';
        article.tabIndex = 0;
        article.setAttribute('role', 'link');
        article.setAttribute('aria-label', '查看帖子详情');
        const authTagsHtml = Array.isArray(post.author?.auth_tags) && post.author.auth_tags.length
            ? `
                <div class="inline-auth-tags">
                    ${post.author.auth_tags.map((tag) => `<span class="inline-auth-tag" style="--tag-color:${escapeHtml(tag.color || '#1677ff')};">${escapeHtml(tag.name)}</span>`).join('')}
                </div>
            `
            : '';
        const avatarHtml = post.author?.avatar
            ? `<a class="post-card-avatar" href="/author/${escapeHtml(post.author.id)}"><img src="${escapeHtml(post.author.avatar)}" alt="${escapeHtml(post.author.nickname)}"></a>`
            : '';
        const titlePrefix = `
            ${post.is_top === 1 ? '<span class="inline-state-tag top">置顶</span>' : ''}
        `;
        const mediaHtml = Array.isArray(post.media) && post.media.length
            ? `
                <a class="post-media ${post.media.length === 1 ? 'single' : post.media.length === 2 ? 'double' : 'grid'}" href="${escapeHtml(post.url)}">
                    ${post.media.slice(0, 3).map((media) => `<img src="${escapeHtml(media)}" alt="${escapeHtml(post.title || '')}">`).join('')}
                </a>
            `
            : '';

        article.innerHTML = `
            <div class="post-card-layout">
                ${avatarHtml}
                <div class="post-card-main">
                    <div class="post-card-head">
                        <div class="post-author-block">
                            <a class="post-author" href="/author/${escapeHtml(post.author.id)}">${escapeHtml(post.author.nickname)}</a>
                            ${authTagsHtml}
                        </div>
                        <em>${escapeHtml(post.created_at)}</em>
                    </div>
                    ${post.title ? `<a class="post-title" href="${escapeHtml(post.url)}">${titlePrefix}${escapeHtml(post.title)}</a>` : ''}
                    <p class="post-summary">${escapeHtml(post.summary)}</p>
                    ${mediaHtml}
                    <div class="post-card-footer">
                        <div class="post-card-topic">
                            ${post.category ? `<a class="post-chip" href="${escapeHtml(post.category.url)}">${escapeHtml(post.category.name)}</a>` : ''}
                            ${post.discuss ? `<a class="post-chip post-chip-topic" href="${escapeHtml(post.discuss.url)}"># ${escapeHtml(post.discuss.title)}</a>` : ''}
                        </div>
                        <div class="post-stats">
                            <span>${escapeHtml(post.view_count)} 浏览</span>
                            <span>${escapeHtml(post.like_count)} 点赞</span>
                            <span>${escapeHtml(post.comment_count)} 评论</span>
                        </div>
                    </div>
                </div>
            </div>
        `;

        return article;
    };

    const renderDiscussCard = (topic) => {
        const article = document.createElement('article');
        article.className = 'discuss-list-item';
        article.id = `topic-${escapeHtml(topic.id || '')}`;

        const coverHtml = topic.cover
            ? `
                <div class="discuss-list-cover">
                    <img src="${escapeHtml(topic.cover)}" alt="${escapeHtml(topic.title || '')}">
                </div>
            `
            : '';
        const avatarHtml = topic.user?.avatar
            ? `<img src="${escapeHtml(topic.user.avatar)}" alt="${escapeHtml(topic.user?.nickname || '匿名用户')}">`
            : '';

        article.innerHTML = `
            <div class="discuss-list-head">
                <div class="discuss-list-user">
                    ${avatarHtml}
                    <div>
                        <strong>${escapeHtml(topic.user?.nickname || '匿名用户')}</strong>
                        <span>${escapeHtml(topic.created_at_relative || '')}</span>
                    </div>
                </div>
                <div class="discuss-list-metrics">
                    <span>${escapeHtml(topic.view_count || 0)} 浏览</span>
                    <span>${escapeHtml(topic.post_count || 0)} 帖子</span>
                </div>
            </div>
            <div class="discuss-list-body${topic.cover ? ' has-cover' : ''}">
                ${coverHtml}
                <div class="discuss-list-copy">
                    <strong>${escapeHtml(topic.title || '未命名话题')}</strong>
                    <p>${escapeHtml(topic.content || topic.summary || '').replace(/\n/g, '<br>')}</p>
                    <em>${escapeHtml(topic.created_at || '')}</em>
                </div>
            </div>
        `;

        return article;
    };

    const initInfiniteFeed = () => {
        const feed = document.getElementById('post-feed');
        const loadState = document.getElementById('feed-load-state');
        if (!feed || !loadState) {
            return;
        }

        let loading = false;

        const loadMore = async () => {
            if (loading) {
                return;
            }

            const currentPage = Number(loadState.dataset.page || '1');
            const lastPage = Number(loadState.dataset.lastPage || '1');
            if (currentPage >= lastPage) {
                loadState.textContent = '';
                return;
            }

            loading = true;

            try {
                const nextPage = currentPage + 1;
                const url = new URL(window.location.href);
                url.searchParams.set('page', String(nextPage));
                url.searchParams.set('ajax', '1');
                url.searchParams.set('sort', loadState.dataset.sort || 'recommended');

                const keyword = loadState.dataset.keyword || '';
                const categoryId = loadState.dataset.categoryId || '';
                if (keyword) {
                    url.searchParams.set('keyword', keyword);
                }
                if (categoryId) {
                    url.searchParams.set('category_id', categoryId);
                }

                const response = await fetch(url.toString(), {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const data = await response.json();

                (data.result?.posts || []).forEach((post) => {
                    const card = renderPostCard(post);
                    feed.appendChild(card);
                    bindPostCardNavigation(card);
                });

                loadState.dataset.page = String(nextPage);
                loadState.dataset.lastPage = String(data.result?.pagination?.last_page || lastPage);
                loadState.textContent = '';
            } catch (_error) {
                loadState.textContent = '';
            } finally {
                loading = false;
            }
        };

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    loadMore();
                }
            });
        }, {
            rootMargin: '280px 0px',
        });

        observer.observe(loadState);
    };

    const initDiscussFeed = () => {
        const feed = document.getElementById('discuss-feed');
        const loadState = document.getElementById('discuss-load-state');
        if (!feed || !loadState) {
            return;
        }

        let loading = false;

        const syncLoadState = (message = '') => {
            loadState.textContent = message;
        };

        const loadMore = async () => {
            if (loading) {
                return;
            }

            const currentPage = Number(loadState.dataset.page || '1');
            const lastPage = Number(loadState.dataset.lastPage || '1');
            if (currentPage >= lastPage) {
                syncLoadState(feed.children.length > 0 ? '没有更多话题了' : '');
                return;
            }

            loading = true;
            syncLoadState('加载更多话题中...');

            try {
                const nextPage = currentPage + 1;
                const url = new URL(window.location.href);
                url.searchParams.set('page', String(nextPage));
                url.searchParams.set('ajax', '1');

                const keyword = loadState.dataset.keyword || '';
                if (keyword) {
                    url.searchParams.set('keyword', keyword);
                }

                const response = await fetch(url.toString(), {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const data = await response.json();
                const topics = data.result?.list || [];

                topics.forEach((topic) => {
                    feed.appendChild(renderDiscussCard(topic));
                });

                loadState.dataset.page = String(nextPage);
                loadState.dataset.lastPage = String(data.result?.pagination?.last_page || lastPage);
                syncLoadState(Number(loadState.dataset.page) >= Number(loadState.dataset.lastPage) ? '没有更多话题了' : '继续滚动加载更多');
            } catch (_error) {
                syncLoadState('加载失败，请稍后重试');
            } finally {
                loading = false;
            }
        };

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    loadMore();
                }
            });
        }, {
            rootMargin: '280px 0px',
        });

        syncLoadState(Number(loadState.dataset.page || '1') >= Number(loadState.dataset.lastPage || '1') ? '没有更多话题了' : loadState.textContent || '继续滚动加载更多');
        observer.observe(loadState);
    };

    const initTopicModal = () => {
        const modal = document.querySelector('[data-topic-modal]');
        if (!modal) {
            return;
        }

        const titleInput = modal.querySelector('input[name="title"]');

        const openModal = () => {
            modal.hidden = false;
            document.body.classList.add('topic-modal-open');
            titleInput?.focus();
        };

        const closeModal = () => {
            modal.hidden = true;
            document.body.classList.remove('topic-modal-open');
        };

        queryAll('[data-topic-modal-open]').forEach((trigger) => {
            trigger.addEventListener('click', (event) => {
                event.preventDefault();
                openModal();
            });
        });

        queryAll('[data-topic-modal-close]', modal).forEach((trigger) => {
            trigger.addEventListener('click', () => {
                closeModal();
            });
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.hidden) {
                closeModal();
            }
        });

        if (modal.dataset.topicModalDefaultOpen === '1') {
            openModal();
        }
    };

    const initHomeComposer = () => {
        const composer = document.querySelector('[data-post-composer]');
        if (!composer) {
            return;
        }

        const categoryInput = composer.querySelector('[data-category-input]');
        const topicInput = composer.querySelector('[data-topic-input]');
        const mediaInput = composer.querySelector('[data-media-input]');
        const contentInput = composer.querySelector('.home-composer-content');
        const countNode = composer.querySelector('[data-content-count]');
        const categoryToggle = composer.querySelector('[data-category-toggle]');
        const topicToggle = composer.querySelector('[data-topic-toggle]');
        const categoryLabel = composer.querySelector('[data-category-label]');
        const topicLabel = composer.querySelector('[data-topic-label]');
        const categoryPanel = composer.querySelector('[data-category-panel]');
        const topicPanel = composer.querySelector('[data-topic-panel]');
        const categorySearch = composer.querySelector('[data-category-search]');
        const topicSearch = composer.querySelector('[data-topic-search]');
        const categoryOptions = queryAll('[data-category-option]', composer);
        const topicOptions = queryAll('[data-topic-option]', composer);
        const uploadTrigger = composer.querySelector('[data-upload-trigger]');
        const uploadInput = composer.querySelector('[data-upload-input]');
        const mediaList = composer.querySelector('[data-media-list]');
        const pollToggle = composer.querySelector('[data-poll-toggle]');
        const pollLabel = composer.querySelector('[data-poll-label]');
        const pollPanel = composer.querySelector('[data-poll-panel]');
        const pollClose = composer.querySelector('[data-poll-close]');
        const pollEnabledInput = composer.querySelector('[data-poll-enabled-input]');
        const pollOptionsInput = composer.querySelector('[data-poll-options-input]');
        const pollOptionList = composer.querySelector('[data-poll-option-list]');
        const pollAdd = composer.querySelector('[data-poll-add]');
        const pollMax = composer.querySelector('[data-poll-max]');
        const pollDuration = composer.querySelector('[data-poll-duration]');
        const pollEndInput = composer.querySelector('[data-poll-end-input]');
        const maxMediaCount = 9;
        let pollOptions = [];

        try {
            const savedOptions = JSON.parse(pollOptionsInput?.value || '[]');
            if (Array.isArray(savedOptions)) {
                pollOptions = savedOptions
                    .filter((option) => option && typeof option === 'object')
                    .slice(0, 10)
                    .map((option) => ({
                        content: String(option.content || ''),
                        image_key: String(option.image_key || option.image || ''),
                        preview_url: '',
                    }));
            }
        } catch (error) {
            pollOptions = [];
        }
        while (pollOptions.length < 2) {
            pollOptions.push({ content: '', image_key: '', preview_url: '' });
        }

        const syncCount = () => {
            if (countNode && contentInput) {
                countNode.textContent = String(contentInput.value.length);
            }
        };

        const syncMediaInput = () => {
            if (!mediaInput || !mediaList) {
                return;
            }

            const urls = queryAll('[data-media-url]', mediaList)
                .map((item) => item.dataset.mediaUrl || '')
                .filter(Boolean);
            mediaInput.value = urls.join(',');
            mediaList.classList.toggle('is-empty', urls.length === 0);
        };

        const getMediaCount = () => mediaList ? queryAll('[data-media-url]', mediaList).length : 0;

        const createMediaItem = (url) => {
            const item = document.createElement('div');
            item.className = 'home-composer-media-item';
            item.dataset.mediaUrl = url;
            item.innerHTML = `
                <img src="${escapeHtml(url)}" alt="上传图片">
                <button type="button" class="home-composer-media-remove" data-remove-media aria-label="删除图片">删除</button>
            `;
            item.querySelector('[data-remove-media]')?.addEventListener('click', () => {
                item.remove();
                syncMediaInput();
            });
            return item;
        };

        const syncPollState = () => {
            if (pollOptionsInput) {
                pollOptionsInput.value = JSON.stringify(pollOptions.map((option) => ({
                    content: option.content.trim(),
                    image_key: option.image_key,
                })));
            }
            if (pollMax) {
                pollMax.value = String(Math.max(1, Math.min(Number(pollMax.value || 1), pollOptions.length)));
                queryAll('option', pollMax).forEach((option) => {
                    option.disabled = Number(option.value) > pollOptions.length;
                });
            }
        };

        const renderPollOptions = () => {
            if (!pollOptionList) {
                return;
            }

            pollOptionList.innerHTML = '';
            pollOptions.forEach((option, index) => {
                const item = document.createElement('div');
                item.className = 'home-composer-poll-option';
                item.dataset.pollOptionIndex = String(index);
                const imageContent = option.preview_url
                    ? `<img src="${escapeHtml(option.preview_url)}" alt="选项图片">`
                    : (option.image_key ? '<span class="home-composer-poll-image-ready">已上传图片</span>' : '');
                item.innerHTML = `
                    <span class="home-composer-poll-index">${index + 1}</span>
                    <div class="home-composer-poll-option-main">
                        <input type="text" maxlength="80" value="${escapeHtml(option.content)}" placeholder="选项 ${index + 1}" data-poll-option-content>
                        <div class="home-composer-poll-image">
                            ${imageContent}
                            <button type="button" class="home-composer-action" data-poll-image-trigger>${option.image_key ? '更换图片' : '添加图片'}</button>
                            <input type="file" accept="image/*" hidden data-poll-image-input>
                        </div>
                    </div>
                    ${pollOptions.length > 2 ? '<button type="button" class="home-composer-media-remove" data-poll-option-remove>删除</button>' : ''}
                `;
                pollOptionList.appendChild(item);
            });
            syncPollState();
        };

        const setPollEnabled = (enabled) => {
            if (pollEnabledInput) {
                pollEnabledInput.value = enabled ? '1' : '0';
            }
            pollPanel?.toggleAttribute('hidden', !enabled);
            pollToggle?.classList.toggle('is-active', enabled);
            if (pollLabel) {
                pollLabel.textContent = enabled ? '已插入投票' : '插入投票';
            }
        };

        const closePanels = () => {
            categoryPanel?.setAttribute('hidden', 'hidden');
            topicPanel?.setAttribute('hidden', 'hidden');
            categoryToggle?.classList.remove('is-active');
            topicToggle?.classList.remove('is-active');
        };

        const togglePanel = (panel, toggle, searchInput) => {
            if (!panel || !toggle) {
                return;
            }

            const shouldOpen = panel.hasAttribute('hidden');
            closePanels();
            if (shouldOpen) {
                panel.removeAttribute('hidden');
                toggle.classList.add('is-active');
                searchInput?.focus();
            }
        };

        const syncCategory = () => {
            if (!categoryInput || !categoryLabel) {
                return;
            }

            const activeOption = categoryOptions.find((option) => option.dataset.categoryId === categoryInput.value) || categoryOptions[0];
            const categoryName = activeOption?.dataset.categoryName || '';
            categoryLabel.textContent = categoryName ? `分类：${categoryName}` : '选择分类';
            categoryOptions.forEach((option) => option.classList.toggle('active', option === activeOption));
        };

        const syncTopic = () => {
            if (!topicInput || !topicLabel) {
                return;
            }

            const activeOption = topicOptions.find((option) => option.dataset.topicId === topicInput.value) || topicOptions[0];
            const topicName = activeOption?.dataset.topicTitle || '';
            topicLabel.textContent = topicName ? `话题：${topicName}` : '选择话题';
            topicOptions.forEach((option) => option.classList.toggle('active', option === activeOption));
        };

        const filterOptions = (options, keyword, dataKey, emptyKey) => {
            const value = keyword.trim().toLowerCase();
            options.forEach((option) => {
                const optionValue = (option.dataset[dataKey] || '').toLowerCase();
                const isEmptyOption = (option.dataset[emptyKey] || '') === '';
                option.hidden = value !== '' && !optionValue.includes(value) && !isEmptyOption;
            });
        };

        syncCount();
        syncMediaInput();
        syncCategory();
        syncTopic();
        renderPollOptions();
        setPollEnabled(pollEnabledInput?.value === '1');

        contentInput?.addEventListener('input', syncCount);
        categoryToggle?.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            togglePanel(categoryPanel, categoryToggle, categorySearch);
        });
        topicToggle?.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            togglePanel(topicPanel, topicToggle, topicSearch);
        });

        categoryOptions.forEach((option) => {
            option.addEventListener('click', () => {
                if (categoryInput) {
                    categoryInput.value = option.dataset.categoryId || '';
                }
                syncCategory();
                closePanels();
            });
        });

        topicOptions.forEach((option) => {
            option.addEventListener('click', () => {
                if (topicInput) {
                    topicInput.value = option.dataset.topicId || '';
                }
                syncTopic();
                closePanels();
            });
        });

        categorySearch?.addEventListener('input', () => filterOptions(categoryOptions, categorySearch.value, 'categoryName', 'categoryId'));
        topicSearch?.addEventListener('input', () => filterOptions(topicOptions, topicSearch.value, 'topicTitle', 'topicId'));

        document.addEventListener('click', (event) => {
            if (!composer.contains(event.target)) {
                closePanels();
            }
        });

        uploadTrigger?.addEventListener('click', () => {
            if (uploadTrigger.tagName !== 'LABEL') {
                uploadInput?.click();
            }
        });

        uploadInput?.addEventListener('change', async () => {
            const files = Array.from(uploadInput.files || []);
            if (!files.length || !mediaList || !uploadTrigger) {
                return;
            }

            const currentCount = getMediaCount();
            if (currentCount >= maxMediaCount) {
                window.alert(`最多只能上传 ${maxMediaCount} 张图片`);
                uploadInput.value = '';
                return;
            }
            if (currentCount + files.length > maxMediaCount) {
                window.alert(`最多只能上传 ${maxMediaCount} 张图片，请减少选择数量`);
                uploadInput.value = '';
                return;
            }

            uploadTrigger.disabled = true;
            uploadTrigger.classList.add('is-loading');

            try {
                for (const file of files) {
                    if (!file.type.startsWith('image/')) {
                        throw new Error('只能上传图片文件');
                    }
                    if (file.size > 10 * 1024 * 1024) {
                        throw new Error('单张图片大小不能超过 10MB');
                    }

                    const url = await uploadFileToOss(file);
                    mediaList.appendChild(createMediaItem(url));
                    syncMediaInput();
                }
            } catch (error) {
                window.alert(error.message || '上传失败，请稍后重试');
            } finally {
                uploadTrigger.disabled = false;
                uploadTrigger.classList.remove('is-loading');
                uploadInput.value = '';
            }
        });

        pollToggle?.addEventListener('click', () => {
            setPollEnabled(pollEnabledInput?.value !== '1');
        });
        pollClose?.addEventListener('click', () => setPollEnabled(false));
        pollAdd?.addEventListener('click', () => {
            if (pollOptions.length >= 10) {
                window.alert('投票最多支持 10 个选项');
                return;
            }
            pollOptions.push({ content: '', image_key: '', preview_url: '' });
            renderPollOptions();
        });

        pollOptionList?.addEventListener('input', (event) => {
            const item = event.target.closest('[data-poll-option-index]');
            if (!item || !event.target.matches('[data-poll-option-content]')) {
                return;
            }
            const index = Number(item.dataset.pollOptionIndex);
            if (pollOptions[index]) {
                pollOptions[index].content = event.target.value;
                syncPollState();
            }
        });

        pollOptionList?.addEventListener('click', (event) => {
            const item = event.target.closest('[data-poll-option-index]');
            if (!item) {
                return;
            }
            const index = Number(item.dataset.pollOptionIndex);
            if (event.target.closest('[data-poll-option-remove]') && pollOptions.length > 2) {
                pollOptions.splice(index, 1);
                renderPollOptions();
                return;
            }
            if (event.target.closest('[data-poll-image-trigger]')) {
                item.querySelector('[data-poll-image-input]')?.click();
            }
        });

        pollOptionList?.addEventListener('change', async (event) => {
            if (!event.target.matches('[data-poll-image-input]')) {
                return;
            }
            const item = event.target.closest('[data-poll-option-index]');
            const index = Number(item?.dataset.pollOptionIndex);
            const file = event.target.files?.[0];
            if (!pollOptions[index] || !file) {
                return;
            }
            if (!file.type.startsWith('image/') || file.size > 10 * 1024 * 1024) {
                window.alert('请选择不超过 10MB 的图片文件');
                event.target.value = '';
                return;
            }

            const trigger = item.querySelector('[data-poll-image-trigger]');
            trigger.disabled = true;
            try {
                const uploaded = await uploadFileObjectToOss(file);
                pollOptions[index].image_key = uploaded.key;
                pollOptions[index].preview_url = uploaded.url;
                renderPollOptions();
            } catch (error) {
                window.alert(error.message || '选项图片上传失败');
                trigger.disabled = false;
            }
        });

        composer.addEventListener('submit', (event) => {
            if (pollEnabledInput?.value !== '1') {
                return;
            }

            const question = composer.querySelector('[name="poll_question"]')?.value.trim() || '';
            const contents = pollOptions.map((option) => option.content.trim());
            const uniqueContents = new Set(contents.map((content) => content.toLowerCase()));
            if (!question || pollOptions.length < 2 || contents.some((content) => !content) || uniqueContents.size !== contents.length) {
                event.preventDefault();
                window.alert('请填写投票问题和至少两个不重复的选项');
                return;
            }

            syncPollState();
            const duration = Number(pollDuration?.value || 0);
            if (pollEndInput) {
                pollEndInput.value = duration > 0 ? String(Math.floor(Date.now() / 1000) + duration) : '';
            }
        });
    };

    const initTopicComposer = () => {
        const composer = document.querySelector('[data-topic-composer]');
        if (!composer) {
            return;
        }

        const mediaInput = composer.querySelector('[data-topic-media-input]');
        const uploadTrigger = composer.querySelector('[data-topic-upload-trigger]');
        const uploadInput = composer.querySelector('[data-topic-upload-input]');
        const mediaList = composer.querySelector('[data-topic-media-list]');
        const maxMediaCount = 9;

        const syncMediaInput = () => {
            if (!mediaInput || !mediaList) {
                return;
            }

            const urls = queryAll('[data-media-url]', mediaList)
                .map((item) => item.dataset.mediaUrl || '')
                .filter(Boolean);
            mediaInput.value = urls.join(',');
            mediaList.classList.toggle('is-empty', urls.length === 0);
        };

        const getMediaCount = () => mediaList ? queryAll('[data-media-url]', mediaList).length : 0;

        const bindRemoveButton = (button, item) => {
            if (!button || !item || button.dataset.topicMediaBound === '1') {
                return;
            }

            button.dataset.topicMediaBound = '1';
            button.addEventListener('click', () => {
                item.remove();
                syncMediaInput();
            });
        };

        const createMediaItem = (url) => {
            const item = document.createElement('div');
            item.className = 'home-composer-media-item';
            item.dataset.mediaUrl = url;
            item.innerHTML = `
                <img src="${escapeHtml(url)}" alt="上传图片">
                <button type="button" class="home-composer-media-remove" data-remove-media aria-label="删除图片">删除</button>
            `;
            bindRemoveButton(item.querySelector('[data-remove-media]'), item);
            return item;
        };

        queryAll('[data-remove-media]', composer).forEach((button) => {
            bindRemoveButton(button, button.closest('[data-media-url]'));
        });
        syncMediaInput();

        uploadTrigger?.addEventListener('click', () => {
            if (uploadTrigger.tagName !== 'LABEL') {
                uploadInput?.click();
            }
        });

        uploadInput?.addEventListener('change', async () => {
            const files = Array.from(uploadInput.files || []);
            if (!files.length || !mediaList || !uploadTrigger) {
                return;
            }

            const currentCount = getMediaCount();
            if (currentCount >= maxMediaCount) {
                window.alert(`最多只能上传 ${maxMediaCount} 张图片`);
                uploadInput.value = '';
                return;
            }
            if (currentCount + files.length > maxMediaCount) {
                window.alert(`最多只能上传 ${maxMediaCount} 张图片，请减少选择数量`);
                uploadInput.value = '';
                return;
            }

            uploadTrigger.disabled = true;
            uploadTrigger.classList.add('is-loading');

            try {
                for (const file of files) {
                    if (!file.type.startsWith('image/')) {
                        throw new Error('只能上传图片文件');
                    }
                    if (file.size > 10 * 1024 * 1024) {
                        throw new Error('单张图片大小不能超过 10MB');
                    }

                    const url = await uploadFileToOss(file);
                    mediaList.appendChild(createMediaItem(url));
                    syncMediaInput();
                }
            } catch (error) {
                window.alert(error.message || '上传失败，请稍后重试');
            } finally {
                uploadTrigger.disabled = false;
                uploadTrigger.classList.remove('is-loading');
                uploadInput.value = '';
            }
        });
    };

    const initProfileAvatarEditor = () => {
        const editor = document.querySelector('[data-profile-editor]');
        if (!editor) {
            return;
        }

        const avatarInput = editor.querySelector('[data-profile-avatar-input]');
        const preview = editor.querySelector('[data-profile-avatar-preview]');
        const uploadTrigger = editor.querySelector('[data-profile-avatar-trigger]');
        const uploadInput = editor.querySelector('[data-profile-avatar-upload]');

        if (!avatarInput || !preview || !uploadTrigger || !uploadInput) {
            return;
        }

        uploadTrigger.addEventListener('click', () => {
            if (uploadTrigger.tagName !== 'LABEL') {
                uploadInput.click();
            }
        });

        uploadInput.addEventListener('change', async () => {
            const file = uploadInput.files?.[0];
            if (!file) {
                return;
            }

            if (!file.type.startsWith('image/')) {
                window.alert('只能上传图片文件');
                uploadInput.value = '';
                return;
            }

            if (file.size > 10 * 1024 * 1024) {
                window.alert('头像图片不能超过 10MB');
                uploadInput.value = '';
                return;
            }

            uploadTrigger.classList.add('is-loading');
            uploadTrigger.setAttribute('aria-busy', 'true');

            try {
                const url = await uploadFileToOss(file);
                avatarInput.value = url;
                preview.src = url;
                preview.hidden = false;
            } catch (error) {
                window.alert(error.message || '头像上传失败，请稍后重试');
            } finally {
                uploadTrigger.classList.remove('is-loading');
                uploadTrigger.removeAttribute('aria-busy');
                uploadInput.value = '';
            }
        });
    };

    const init = () => {
        bindPostCardNavigation();
        initAuthSwitch();
        initEmailCodeButtons();
        initTabs();
        initCarousel();
        initInfiniteFeed();
        initDiscussFeed();
        initTopicModal();
        initHomeComposer();
        initTopicComposer();
        initProfileAvatarEditor();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
