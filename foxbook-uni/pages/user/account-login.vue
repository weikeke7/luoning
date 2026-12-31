<template>
  <view class="head-bg"></view>
  <view class="page-content">
    <view class="page-title">
      <view class="title">{{ siteConfig.title }}</view>
      <view class="subtitle">{{ siteConfig.subtitle }}</view>
    </view>

    <view class="login-card">
      <t-form ref="formRef" :data="formData" :rules="formRules" label-align="left" label-width="100px">
        <t-form-item label="用户名" name="username">
          <t-input
            v-model:value="formData.username"
            clearable
            borderless
            placeholder="请输入用户名"
          />
        </t-form-item>
        <t-form-item label="密码" name="password">
          <t-input
            v-model:value="formData.password"
            type="password"
            clearable
            borderless
            placeholder="请输入密码"
          />
        </t-form-item>
        <view class="footer">
          <t-button theme="primary" size="large" @click="handleSubmit" :loading="submitLoading" block>登录</t-button>
          <view class="register-link">
            <text class="register-text">还没有账号？</text>
            <text class="register-action" @click="goToRegister">立即注册</text>
          </view>
        </view>
      </t-form>
    </view>

    <view class="agreement-section">
      <view class="agreement-text">
        登录即表示同意
        <text class="agreement-link" @click="openUserAgreement">《用户协议》</text>
        和
        <text class="agreement-link" @click="openPrivacyPolicy">《隐私政策》</text>
      </view>
    </view>
  </view>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useUserStore } from '@/store/user'
import { useSiteStore } from '@/store/site'
import { baseAPI } from '@/api/index.js'

const userStore = useUserStore()
const siteStore = useSiteStore()
const siteConfig = computed(() => siteStore.siteConfig)

const formData = reactive({
  username: '',
  password: ''
})

const formRules = {
  username: [{ required: true, message: '请填写用户名' }],
  password: [{ required: true, message: '请填写密码' }]
}

const formRef = ref()
const submitLoading = ref(false)

onLoad(() => {
  siteStore.loadSiteConfig()
  siteStore.applyNavigationTitle('登录')
})

async function handleSubmit() {
  const validateResult = await formRef.value.validate()
  if (validateResult !== true) {
    return
  }

  submitLoading.value = true
  try {
    const res = await baseAPI.post('auth/accountLogin', formData)
    if (res.code == 200 && res.result && res.result.token) {
      userStore.login(res.result)
      uni.reLaunch({
        url: '/pages/my/index'
      })
    } else if (res.code == 200) {
      uni.showToast({
        title: res.message || '登录响应异常，请稍后重试',
        icon: 'none'
      })
    }
  } finally {
    submitLoading.value = false
  }
}

function openUserAgreement() {
  uni.navigateTo({
    url: '/pages/agreement?id=1'
  })
}

function openPrivacyPolicy() {
  uni.navigateTo({
    url: '/pages/agreement?id=2'
  })
}

function goToRegister() {
  uni.navigateTo({
    url: '/pages/user/register'
  })
}
</script>

<style lang="scss" scoped>
.head-bg {
  width: 100%;
  height: 500rpx;
  position: absolute;
  background-image: linear-gradient(rgba($-color-theme, 0.5), #f5f5f5);
  z-index: 1;
}

.page-content {
  position: relative;
  z-index: 10;
  padding: 60rpx 30rpx 30rpx;
}

.page-title {
  text-align: center;
  margin-bottom: 80rpx;
  margin-top: 100rpx;

  .title {
    font-size: 48rpx;
    font-weight: 600;
    color: #333;
    margin-bottom: 10rpx;
  }

  .subtitle {
    font-size: 28rpx;
    color: #666;
  }
}

.login-card {
  background-color: #fff;
  border-radius: $base-radius;
  padding: 60rpx 40rpx;
  margin-bottom: 40rpx;

  .footer {
    margin-top: 60rpx;
  }

  .register-link {
    text-align: center;
    margin-top: 30rpx;

    .register-text {
      font-size: 28rpx;
      color: #666;
    }

    .register-action {
      font-size: 28rpx;
      color: #1989fa;
      margin-left: 10rpx;
    }
  }
}

.agreement-section {
  text-align: center;
  padding: 30rpx 40rpx;

  .agreement-text {
    font-size: 24rpx;
    color: #999;
    line-height: 1.5;

    .agreement-link {
      color: #1989fa;
    }
  }
}
</style>
