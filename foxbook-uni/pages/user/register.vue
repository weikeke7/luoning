<template>
  <view class="head-bg"></view>
  <view class="page-content">
    <view class="page-title">
      <view class="title">{{ siteConfig.title }}</view>
      <view class="subtitle">{{ siteConfig.subtitle }}</view>
    </view>

    <view class="register-card">
      <t-form ref="formRef" :data="formData" :rules="formRules" label-align="left" label-width="100px">
        <t-form-item label="用户名" name="username">
          <t-input
            v-model:value="formData.username"
            clearable
            borderless
            placeholder="请输入用户名"
          />
        </t-form-item>
        <t-form-item label="邮箱" name="email">
          <t-input
            v-model:value="formData.email"
            clearable
            borderless
            placeholder="请输入邮箱地址"
          >
            <template #suffix>
              <view class="verify-code-container" :class="{ disabled: isCountDown }">
                <t-count-down v-if="isCountDown" :time="60000" format="ss" @finish="countDownFinish" />
                <text v-else @click="onStartSendEmail">获取验证码</text>
              </view>
            </template>
          </t-input>
        </t-form-item>
        <t-form-item label="验证码" name="code">
          <t-input
            v-model:value="formData.code"
            clearable
            borderless
            placeholder="请输入验证码"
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
        <t-form-item label="确认密码" name="confirmPassword">
          <t-input
            v-model:value="formData.confirmPassword"
            type="password"
            clearable
            borderless
            placeholder="请再次输入密码"
          />
        </t-form-item>
        <view class="footer">
          <t-button theme="primary" size="large" @click="handleSubmit" :loading="submitLoading" block>注册</t-button>
          <view class="login-link">
            <text class="login-text">已有账号？</text>
            <text class="login-action" @click="goToLogin">立即登录</text>
          </view>
        </view>
      </t-form>
    </view>

    <view class="agreement-section">
      <view class="agreement-text">
        注册即表示同意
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
  email: '',
  code: '',
  password: '',
  confirmPassword: ''
})

const formRules = {
  username: [{ required: true, message: '请填写用户名' }],
  email: [{ required: true, message: '请填写邮箱地址' }, { email: true, message: '请输入正确的邮箱地址' }],
  code: [{ required: true, message: '请输入验证码' }],
  password: [{ required: true, message: '请填写密码' }],
  confirmPassword: [{ required: true, message: '请确认密码' }]
}

const formRef = ref()
const isCountDown = ref(false)
const submitLoading = ref(false)

onLoad(() => {
  siteStore.loadSiteConfig()
  siteStore.applyNavigationTitle('注册')
})

async function handleSubmit() {
  const validateResult = await formRef.value.validate()
  if (validateResult !== true) {
    return
  }

  if (formData.password !== formData.confirmPassword) {
    uni.showToast({
      title: '两次密码输入不一致',
      icon: 'none'
    })
    return
  }

  submitLoading.value = true
  try {
    const res = await baseAPI.post('auth/accountRegister', formData)
    if (res.code !== 200) {
      return
    }

    uni.showToast({
      title: '注册成功',
      icon: 'success'
    })

    setTimeout(() => {
      goToLogin()
    }, 1500)
  } catch (error) {
    console.error('注册失败:', error)
    uni.showToast({
      title: '注册失败，请重试',
      icon: 'none'
    })
  } finally {
    submitLoading.value = false
  }
}

function goToLogin() {
  uni.redirectTo({
    url: '/pages/user/account-login'
  })
}

function openUserAgreement() {
  uni.showModal({
    title: '用户协议',
    content: '这里是用户协议的内容...',
    showCancel: false
  })
}

function openPrivacyPolicy() {
  uni.showModal({
    title: '隐私政策',
    content: '这里是隐私政策的内容...',
    showCancel: false
  })
}

async function onStartSendEmail() {
  const validateResult = await formRef.value.validate({ fields: ['email'] })
  if (validateResult !== true) {
    return
  }

  uni.showLoading({
    mask: true,
    title: '发送中 ...'
  })

  try {
    const res = await baseAPI.post('auth/sendEmailCode', {
      email: formData.email
    })
    if (res.code == 200) {
      isCountDown.value = true
    }
  } finally {
    uni.hideLoading()
  }
}

function countDownFinish() {
  isCountDown.value = false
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

.register-card {
  background-color: #fff;
  border-radius: $base-radius;
  padding: 60rpx 40rpx;
  margin-bottom: 40rpx;

  .footer {
    margin-top: 60rpx;
  }

  .login-link {
    text-align: center;
    margin-top: 30rpx;

    .login-text {
      font-size: 28rpx;
      color: #666;
    }

    .login-action {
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

.verify-code-container {
  background-color: $-color-theme;
  color: #000;
  padding: 12rpx 24rpx;
  border-radius: 20rpx;
  font-size: 24rpx;
  font-weight: 500;
  min-width: 120rpx;
  display: flex;
  align-items: center;
  justify-content: center;

  &.disabled {
    background-color: unset;
  }
}
</style>
