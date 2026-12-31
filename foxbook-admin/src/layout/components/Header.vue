<template>
  <a-layout-header class="custom-header">
    <div class="header-left">
      <div class="logo">
        <img src="/mono-admin-logo.png" alt="永宁一地通" style="height: 54px; width: auto; margin-right: 6px;" />
        <div style="color: #616161;font-size: 20px;">管理后台</div>
      </div>
    </div>

    <div class="header-right">
      <!-- <div class="search-section">
        <a-input v-model:value="searchValue" placeholder="搜索项目、文档、用户..." size="large" style="width: 300px;"
          @pressEnter="handleSearch">
          <template #prefix>
            <search-outlined style="color: #bfbfbf;" />
          </template>
</a-input>
</div> -->
      <!-- <div class="header-actions">
        <a-tooltip title="消息通知">
          <a-badge :count="5" size="small">
            <a-button type="text" class="action-btn">
              <bell-outlined />
            </a-button>
          </a-badge>
        </a-tooltip>

        <a-tooltip title="帮助">
          <a-button type="text" class="action-btn">
            <question-circle-outlined />
          </a-button>
        </a-tooltip>
      </div> -->

      <!-- <a-divider type="vertical" style="height: 32px; margin: 0 16px;" /> -->

      <a-dropdown placement="bottomRight">
        <div class="user-info">
          <a-avatar 
            size="small" 
            :src="userInfo.avatar" 
            style="background-color: #0052d9; margin-right: 8px;"
          >
            {{ userAvatar }}
          </a-avatar>
          <span class="user-name">{{ userName }}</span>
          <down-outlined class="dropdown-icon" />
        </div>
        <template #overlay>
          <a-menu class="user-menu">
            <a-menu-item @click="handleProfile">
              <user-outlined />
              <span style="margin-left: 8px;">个人中心</span>
            </a-menu-item>
            <a-menu-item @click="handleSettings">
              <setting-outlined />
              <span style="margin-left: 8px;">账户设置</span>
            </a-menu-item>
            <a-menu-divider />
            <a-menu-item @click="handleLogout">
              <logout-outlined />
              <span style="margin-left: 8px;">退出登录</span>
            </a-menu-item>
          </a-menu>
        </template>
      </a-dropdown>
    </div>
  </a-layout-header>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useUserStore } from "@/stores/user.js"

const router = useRouter()
const userStore = useUserStore()

const props = defineProps({
  collapsed: {
    type: Boolean,
    default: false
  }
})

// 计算用户信息
const userInfo = computed(() => userStore.userInfo || {})
const userName = computed(() => userInfo.value.username || 'Guest')
const userAvatar = computed(() => {
  if (userInfo.value.avatar) {
    return userInfo.value.avatar
  }
  // 使用用户名首字母作为头像
  return userName.value.charAt(0).toUpperCase()
})

function handleLogout() {
  userStore.outLogin()
}

function handleProfile() {
  router.push('/profile')
}

function handleSettings() {
  router.push('/settings')
}
</script>

<style lang="less" scoped>
.custom-header {
  background: #fff;
  padding: 0 24px;
  box-shadow: 2px 0 8px #f5f5f5;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 24px;
  height: 64px;
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  width: 100%;
  z-index: 1001;
  transition: all 0.3s;
}

.header-left {
  display: flex;
  align-items: center;
  flex-shrink: 0;
}

.logo {
  display: flex;
  align-items: center;
  padding: 0;
  margin-right: auto;
}

.logo-content {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.logo-icon {
  font-size: 20px;
  color: @primary-color;
}

.logo-text {
  display: flex;
  flex-direction: column;
  line-height: 1.2;
}

.logo-title {
  font-size: 18px;
  font-weight: 700;
  color: #1a1a1a;
  margin: 0;
}

.header-right {
  display: flex;
  align-items: center;
  height: 100%;
  flex-shrink: 0;
  gap: 16px;

  .search-section {
    :deep(.ant-input) {
      border-radius: 8px;
      background-color: #f5f5f5;
      border: 1px solid #f0f0f0;
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      position: relative;
      overflow: hidden;

      &::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(24, 144, 255, 0.1), transparent);
        transition: left 0.6s ease;
        z-index: 1;
      }

      &:hover {
        border-color: @primary-color;
        background-color: #fff;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(24, 144, 255, 0.15);

        &::before {
          left: 100%;
        }
      }

      &:focus {
        border-color: @primary-color;
        background-color: #fff;
        transform: translateY(-1px);
        box-shadow: 0 0 0 3px rgba(24, 144, 255, 0.2), 0 4px 12px rgba(24, 144, 255, 0.15);
      }
    }
  }

  .header-actions {
    display: flex;
    align-items: center;
    gap: 8px;
  }
}

.action-btn {
  width: 32px;
  height: 32px;
  border-radius: 6px;
  display: flex;
  align-items: center;
  justify-content: center;
  border: none;
  cursor: pointer;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  background: #fafafa;
  position: relative;
  overflow: hidden;

  &::before {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    width: 0;
    height: 0;
    background: rgba(24, 144, 255, 0.2);
    border-radius: 50%;
    transform: translate(-50%, -50%);
    transition: all 0.3s ease;
  }

  &:hover {
    background: #f0f7ff;
    transform: translateY(-2px) scale(1.05);
    box-shadow: 0 4px 12px rgba(24, 144, 255, 0.2);
    color: @primary-color;

    &::before {
      width: 100%;
      height: 100%;
    }
  }

  &:active {
    transform: translateY(0) scale(0.95);
    transition: transform 0.1s ease;
  }
}

.user-info {
  display: flex;
  align-items: center;
  cursor: pointer;
  padding: 4px 8px;
  border-radius: 8px;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  position: relative;
  overflow: hidden;

  &::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(24, 144, 255, 0.1), transparent);
    transition: left 0.5s ease;
  }

  &:hover {
    background: #f0f7ff;
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(24, 144, 255, 0.15);

    &::before {
      left: 100%;
    }

    .user-name {
      color: @primary-color;
    }

    .dropdown-icon {
      color: @primary-color;
      transform: rotate(180deg);
    }
  }
}

.user-name {
  font-size: 14px;
  color: #1a1a1a;
  margin-right: 4px;
}

.dropdown-icon {
  font-size: 12px;
  color: #595959;
}

.user-menu {
  min-width: 160px;
  border-radius: 8px;
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
}
</style>
