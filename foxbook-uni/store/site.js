import { defineStore } from 'pinia'
import { baseAPI } from '@/api/index.js'
import { baseUrl } from '@/core/config.js'

const defaultConfig = {
  title: '永宁一地通',
  subtitle: '永宁自己的生活圈',
  description: '永宁自己的生活圈',
  logo: '/logo.png',
  logo_url: `${baseUrl}/logo.png`,
  icp: '',
  announcement: {
    enabled: false,
    title: '站点公告',
    content: ''
  }
}

function normalizeLogoUrl(logoUrl) {
  let resolved = logoUrl || defaultConfig.logo_url
  if (resolved.startsWith('/')) {
    // 小程序不加载 HTTP 远程图片；静态路径直接使用包内资源
    if (resolved.startsWith('/static/')) {
      return resolved
    }
    resolved = `${baseUrl}${resolved}`
  }

  // #ifdef MP-WEIXIN
  // 站点 logo 若只有 HTTP 地址，在 HTTPS 域名配置完成前回退到包内 logo
  if (!resolved.startsWith('https://')) {
    return '/static/logo.png'
  }
  // #endif

  return resolved
}

export const useSiteStore = defineStore('site', {
  state: () => ({
    config: { ...defaultConfig },
    loaded: false,
    loading: false
  }),

  getters: {
    siteConfig(state) {
      const announcement = state.config.announcement && typeof state.config.announcement === 'object'
        ? state.config.announcement
        : defaultConfig.announcement
      return {
        ...defaultConfig,
        ...state.config,
        logo_url: normalizeLogoUrl(state.config.logo_url || state.config.logo || defaultConfig.logo),
        announcement: {
          ...defaultConfig.announcement,
          ...announcement
        }
      }
    }
  },

  actions: {
    async loadSiteConfig(force = false) {
      if (this.loading) {
        return this.siteConfig
      }

      if (this.loaded && !force) {
        return this.siteConfig
      }

      this.loading = true

      try {
        const res = await baseAPI.get('platformConfig/getPublicSiteConfig')
        if (res.code === 200 && res.result) {
          this.config = {
            ...defaultConfig,
            ...res.result
          }
          this.loaded = true
        }
      } catch (error) {
        console.error('加载站点配置失败:', error)
      } finally {
        this.loading = false
      }

      return this.siteConfig
    },

    async applyNavigationTitle(prefix = '') {
      const config = await this.loadSiteConfig()
      const title = prefix ? `${prefix}-${config.title}` : config.title

      try {
        uni.setNavigationBarTitle({ title })
      } catch (error) {
        console.error('设置导航标题失败:', error)
      }
    }
  }
})
