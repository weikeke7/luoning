<template>
  <a-layout-sider v-model:collapsed="collapsed" :trigger="null" collapsible :width="280" :collapsed-width="64"
    class="sider-wrap">
    <a-menu v-model:selectedKeys="selectedKeys" v-model:openKeys="openKeys" mode="inline" :inline-collapsed="collapsed"
      class="menu-wrap">
      <template v-for="item in menuStore.menuList" :key="item.key">
        <!-- 单级菜单 -->
        <template v-if="!item.children">
          <a-menu-item :key="item.path" class="menu-item" @click="handleMenuClick(item)">
            <template #icon>
              <component :is="item.icon" class="menu-icon" v-if="item.icon" />
            </template>
            <span class="menu-title">{{ item.title }}</span>
          </a-menu-item>
        </template>

        <!-- 多级菜单 -->
        <template v-else>
          <a-sub-menu :key="item.id" class="sub-menu">
            <template #icon>
              <component :is="item.icon" class="menu-icon" v-if="item.icon" />
            </template>
            <template #title>
              <span class="menu-title">{{ item.title }}</span>
            </template>

            <!-- 展开状态的自定义子菜单 -->
            <div class="sub-menu-content" v-if="!collapsed">
              <div class="sub-menu-grid" :class="{ 'single-item': item.children.length === 1 }">
                <div v-for="child in item.children" :key="child.path" class="sub-menu-item"
                  :class="{ 'active': selectedKeys.includes(child.path) }" @click="handleMenuClick(child)">
                  <span>{{ child.title }}</span>
                </div>
              </div>
            </div>

            <!-- 折叠状态的标准子菜单 -->
            <template v-else>
              <a-menu-item v-for="child in item.children" :key="child.path" @click="handleMenuClick(child)">
                <span>{{ child.title }}</span>
              </a-menu-item>
            </template>
          </a-sub-menu>
        </template>
      </template>
    </a-menu>

    <!-- 侧边栏伸缩按钮 -->
    <a-button type="text" class="sidebar-toggle-btn" @click="toggleCollapsed">
      <right-outlined v-if="collapsed" />
      <left-outlined v-else />
    </a-button>
  </a-layout-sider>
</template>

<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useMenuStore } from "@/stores/menu.js"

const route = useRoute()
const router = useRouter()
const menuStore = useMenuStore()

// 后台侧边栏默认展开；一级菜单可见，其下的二级菜单默认收起
const collapsed = ref(false)
const selectedKeys = ref([route.path])
const openKeys = ref([])


function handleMenuClick(item) {
  selectedKeys.value = [item.path]
  router.push(item.path)
}

// 查找菜单项
const findMenuItem = (items, key) => {
  for (const item of items) {
    if (item.key === key) {
      return item
    }
    if (item.children) {
      const found = findMenuItem(item.children, key)
      if (found) return found
    }
  }
  return null
}

// 切换折叠状态
const toggleCollapsed = () => {
  collapsed.value = !collapsed.value
}


// 暴露方法给父组件
defineExpose({
  collapsed,
  toggleCollapsed
})
</script>

<style lang="less" scoped>
/* 侧边栏样式 */
.sider-wrap {
  background: #fff;
  box-shadow: 2px 0 8px #f5f5f5;
  overflow-x: hidden;
  overflow-y: auto;
  flex-shrink: 0;
  height: 100%;
  /* 隐藏滚动条 */
  scrollbar-width: none;
  /* Firefox */
  -ms-overflow-style: none;
  /* IE and Edge */

  &::-webkit-scrollbar {
    display: none;
    /* Chrome, Safari and Opera */
  }
}

/* 菜单样式 */
.menu-wrap {
  border: none;
  background: transparent;
  height: 100%;

  :deep(.ant-menu-item),
  :deep(.ant-menu-submenu-title) {
    margin: 4px 8px;
    border-radius: 8px;
    background: transparent;
    color: #333;
    height: 44px;
    line-height: 44px;
    position: relative;
    border-bottom: 3px solid transparent;
    transition: all 0.3s ease;

    &:hover {
      color: @primary-color;
      
      .menu-title {
        position: relative;
        

      }
    }

    &.ant-menu-item-selected {
      color: @primary-color;
      background: transparent;
      
      .menu-title {
        position: relative;
        

      }
    }
  }

  // 折叠状态下的菜单项样式
  &.ant-menu-inline-collapsed {
    width: 64px;

    :deep(.ant-menu-item),
    :deep(.ant-menu-submenu-title) {
      width: 64px !important;
      height: 48px !important;
      line-height: 48px !important;
      padding: 0 !important;
      margin: 4px 0 !important;
      text-align: center !important;
      display: flex !important;
      align-items: center !important;
      justify-content: center !important;
      position: relative;

      /* 隐藏文本内容 */
      .ant-menu-title-content {
        display: none !important;
      }

      /* 图标居中 */
      .ant-menu-item-icon {
        width: 100% !important;
        text-align: center !important;
        margin: 0 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;

        .anticon {
          font-size: 16px !important;
          margin: 0 !important;
        }
      }
      
      &:hover {
      }
      
      &.ant-menu-item-selected {
      }
    }

    /* 隐藏子菜单箭头 */
    :deep(.ant-menu-submenu-arrow) {
      display: none !important;
    }
  }

  :deep(.ant-menu-submenu-title) {
    background: transparent !important;

    &:hover {
      background: #f5f5f5;
      color: @primary-color;
    }
  }
}

.menu-icon {
  font-size: 16px;
}

.menu-title {
  font-size: 14px;
  font-weight: 500;
}

/* 子菜单内容区域 */
.sub-menu-content {
  padding: 8px 16px;
  background: transparent;
  border-radius: 8px;
  margin: 8px 0;
  border: none;
}

/* 子菜单网格布局 */
.sub-menu-grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 4px;
  padding: 0;

  /* 统一所有子菜单项的样式，无论数量多少 */
  .sub-menu-item {
    width: 100%;
    max-width: none;
    margin: 0 !important;
    border-radius: 6px !important;
    height: 36px !important;
    line-height: 36px !important;
    font-size: 14px !important;
    padding: 0 4px !important;
    background: transparent !important;
    border: none !important;
    transition: all 0.2s;
    text-align: center;
    cursor: pointer;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    display: flex !important;
    align-items: center;
    justify-content: center;
    min-width: 0;

    &:hover {
      color: @primary-color !important;
      background: transparent !important;
      position: relative;
      

    }

    &.ant-menu-item-selected {
      background: transparent !important;
      color: @primary-color !important;
      font-weight: 500;
      
      span {
        position: relative;
        

      }
    }

    span {
      font-size: 14px;
      color: inherit;
      font-weight: inherit;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      max-width: 100%;
    }

    &.active {
      background: transparent !important;
      color: @primary-color !important;
      position: relative;
      

    }
  }

  &.single-item {
    grid-template-columns: repeat(2, 1fr);

    .sub-menu-item {
      grid-column: 1;
    }
  }
}

/* 侧边栏切换按钮 */
.sidebar-toggle-btn {
  position: fixed;
  left: 280px;
  top: 50%;
  transform: translateY(-50%);
  z-index: 2;
  width: 0px;
  height: 70px;
  border-radius: 0 12px 12px 0;
  background: @primary-color;
  color: #fff;
  border: none;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15), 0 2px 6px rgba(0, 0, 0, 0.1);
  display: flex;
  align-items: center;
  justify-content: center;
  transition: all 0.3s;
  padding: 13px;
 
  &:hover {
    background: @primary-color;
    color: #fff;
    transform: translateY(-50%) scale(1.1);
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.2), 0 3px 8px rgba(0, 0, 0, 0.15);
  }
}

/* 折叠状态下的按钮位置 */
.sider-wrap.ant-layout-sider-collapsed .sidebar-toggle-btn {
  left: 64px;
}

:deep(.ant-menu-inline) {
  border-inline-end: none !important;
}
</style>
