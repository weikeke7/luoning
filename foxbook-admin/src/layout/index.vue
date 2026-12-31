<template>
  <div class="layout-container">
    <!-- 顶部导航 -->
    <Header />

    <!-- 主体区域 -->
    <div class="layout-body">
      <!-- 侧边栏 -->
      <Sidebar />

      <!-- 内容区域 -->
      <div class="layout-content">
        <!-- 面包屑导航 -->
        <Breadcrumb />
        <div class="content-body">
          <router-view v-slot="{ Component }">
            <component :is="Component" />
          </router-view>
        </div>
        <!-- 页脚 -->
        <Footer />
      </div>
    </div>
  </div>
</template>

<script setup>
import Header from './components/Header.vue'
import Sidebar from './components/Sidebar.vue'
import Breadcrumb from './components/Breadcrumb.vue'
import Footer from './components/Footer.vue'
</script>
<style lang="less" scoped>
/* 布局容器 */
.layout-container {
  width: 100%;
  height: 100vh;
  overflow: hidden;
}

/* 主体区域 */
.layout-body {
  display: flex;
  height: calc(100vh - 64px);
  margin-top: 64px;
  padding-top: 20px;
}

.layout-content {
  flex: 1;
  overflow-y: auto;
  transition: all 0.3s;
  padding: 0 20px 20px 20px;
}

.content-body {
  min-height: 70vh;
}
</style>