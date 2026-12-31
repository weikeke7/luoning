import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { resolve } from 'node:path'

export default defineConfig({
  base: "/admin/",
  plugins: [vue()],
  resolve: {
    alias: {
      '@': resolve(import.meta.dirname, 'src')
    }
  },
  css: {
    preprocessorOptions: {
      less: {
        additionalData: `@import "@/styles/variables.less";`
      }
    }
  },
  build: {
    // 现有页面使用嵌套的关键帧声明，沿用 esbuild 的兼容压缩行为。
    cssMinify: 'esbuild'
  },
  server: {
    port: 3000,
    open: true
  }
})