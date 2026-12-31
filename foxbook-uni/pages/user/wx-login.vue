<template>
	<view class="navbar">
		<t-navbar title="用户登录" :z-index="20" left-arrow fixed safe-area-inset-top />
	</view>
  <view class="head-bg"></view>

  <view class="page-content">
    <view class="logo-section">
      <image :src="siteConfig.logo_url || '/static/logo.png'" class="logo" mode="widthFix" />
      <view class="app-title">{{ siteConfig.title }}</view>
      <view class="app-subtitle">{{ siteConfig.subtitle }}</view>
    </view>

    <view class="login-section">
      <t-button theme="primary" @click="handleLogin" class="login-btn" :class="{ 'btn-inactive': !agreedToTerms }" block>微信授权登录</t-button>
      <view style="margin-top: 32rpx; text-align: center; color: #666; font-size: 28rpx;" @click="goAccountLogin">使用账号密码登录</view>
    </view>

    <view class="privacy-section" :class="{ 'shake-error': isShaking }">
      <view class="agreement-row">
        <t-checkbox v-model:checked="agreedToTerms" :block="false" class="agreement-checkbox" custom-style="--td-checkbox-icon-size:32rpx;" />
        <view class="agreement-text">
          我已阅读并同意
          <text class="link-text" @click="openUserAgreement">《用户协议》</text>
          和
          <text class="link-text" @click="openPrivacyPolicy">《隐私政策》</text>
        </view>
      </view>
    </view>

    <t-popup v-model:visible="showInfoPopup" placement="bottom" custom-style="height: 600rpx;">
      <view class="userinfo-popup">
        <view class="popup-title">完善信息</view>
        <button class="reset-button avatar-wrapper" :open-type="nativeChooseAvatar ? 'chooseAvatar' : ''" @chooseavatar="onChooseAvatar" @click="onAvatarButtonClick">
          <image class="avatar" mode="aspectFill" :src="utils.getAvatarPath(formData.avatar)"></image>
        </button>
        <input class="nickname-input" v-model="formData.nickname" type="nickname" placeholder="请输入昵称，2-24 个字符" />
        <view class="btn-wrap">
          <t-button theme="primary" @click="onSubmitSaveInfo" class="login-btn" :class="{ 'btn-inactive': !agreedToTerms }" block>确认登录</t-button>
        </view>
      </view>
    </t-popup>
  </view>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { useUserStore } from '@/store/user'
import { useSiteStore } from '@/store/site'
import utils from '@/utils/utils.js'
import { uploadImage, canUseWechatChooseAvatar, chooseAvatarImage } from '@/utils/upload.js'
import { baseAPI } from '@/api/index'

const siteStore = useSiteStore()
const siteConfig = computed(() => siteStore.siteConfig)

const agreedToTerms = ref(false)
const isShaking = ref(false)
const showInfoPopup = ref(false)
const formData = reactive({
  nickname: '',
  avatar: ''
})

const userStore = useUserStore()
const nativeChooseAvatar = canUseWechatChooseAvatar()

onLoad(() => {
  siteStore.loadSiteConfig()
  siteStore.applyNavigationTitle('微信登录')
})

function handleLogin() {
  if (!agreedToTerms.value) {
    isShaking.value = true
    setTimeout(() => {
      isShaking.value = false
    }, 600)

    return
  }

  mnpLogin()
}

async function mnpLogin() {
  uni.showLoading({
    title: '登录中'
  })

  let userData
  let errorMessage = ''
  try {
    userData = await userStore.mnpLogin()
  } catch (error) {
    errorMessage = error?.message || '微信登录失败'
  } finally {
    uni.hideLoading()
  }

  if (errorMessage) {
    uni.showToast({
      title: errorMessage,
      icon: 'none'
    })
    return
  }

  if (!userData.user || !userData.user.avatar) {
    showInfoPopup.value = true
    return
  }

  uni.navigateBack()
}

function goAccountLogin() {
  uni.navigateTo({
    url: '/pages/user/account-login'
  })
}

async function onSubmitSaveInfo() {
  uni.showLoading({
    title: '提交中'
  })

  let saved = false
  try {
    const res = await baseAPI.post('user/saveInfo', {
      ...formData
    })
    if (res.code == 200) {
      saved = true
    }
  } catch (error) {
    // 请求失败时 request 工具已统一提示
  } finally {
    uni.hideLoading()
  }

  // 先关闭原生加载层，避免页面返回后 hideLoading 与 showLoading 失配
  if (saved) {
    uni.navigateBack()
  }
}

async function uploadAvatarFile(url) {
  if (!url) {
    return
  }
  try {
    formData.avatar = await uploadImage({ url })
  } catch (error) {
    // uploadImage 已提示上传失败，这里避免未处理的 Promise 异常
  }
}

async function onChooseAvatar(e) {
  await uploadAvatarFile(e?.detail?.avatarUrl)
}

async function chooseAvatarFromImage() {
  let url = ''
  try {
    url = await chooseAvatarImage()
  } catch (error) {
    if (!/cancel/i.test(error?.errMsg || '')) {
      uni.showToast({
        title: '选择图片失败',
        icon: 'none'
      })
    }
    return
  }
  await uploadAvatarFile(url)
}

function onAvatarButtonClick() {
  if (!nativeChooseAvatar) {
    chooseAvatarFromImage()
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
</script>

<style lang="scss" scoped>
.head-bg {
  width: 100%;
  height: 100vh;
  position: fixed;
  top: 0;
  left: 0;
  background-image: linear-gradient(180deg, rgba($-color-theme, 0.5), rgba($-color-theme, 0.08), #ffffff);
  z-index: 1;
}

.navbar{
	--td-navbar-bg-color:transparent;
}

.page-content {
  position: relative;
  z-index: 10;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: flex-start;
  padding-top: 280rpx;
  box-sizing: border-box;
}

.logo-section {
  text-align: center;
  margin-bottom: 120rpx;

  .logo {
    width: 180rpx;
    height: 180rpx;
    border-radius: 50%;
  }

  .app-title {
    font-size: 56rpx;
    font-weight: 700;
    color: #333;
    margin-bottom: 20rpx;
    text-shadow: none;
  }

  .app-subtitle {
    font-size: 32rpx;
    color: #666;
    line-height: 1.4;
  }
}

.login-section {
  width: 100%;
  max-width: 500rpx;
  margin-bottom: 80rpx;

  .login-btn {
    height: 96rpx;
    border-radius: 48rpx;
    font-size: 36rpx;
    font-weight: 600;
    background: $-color-theme;
    color: #fff;
    border: none;
    box-shadow: 0 8rpx 32rpx rgba($-color-theme, 0.3);
    transition: all 0.3s ease;

    &.btn-inactive {
      background: rgba($-color-theme, 0.6);
      box-shadow: 0 4rpx 16rpx rgba($-color-theme, 0.2);
      opacity: 0.8;
    }

    &:disabled {
      background: #e0e0e0;
      color: #999;
      box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.1);
    }
  }
}

.privacy-section {
  transition: all 0.3s ease;

  .agreement-row {
    display: flex;
    align-items: flex-start;
    justify-content: center;
    margin-bottom: 30rpx;
    padding: 20rpx;
    border-radius: 12rpx;
    transition: all 0.3s ease;

    .agreement-checkbox {
      margin-right: 15rpx;
      margin-top: 5rpx;
    }

    .agreement-text {
      font-size: 26rpx;
      color: #666;
      line-height: 1.6;
      text-align: left;
      flex: 1;

      .link-text {
        color: $-color-theme;
        text-decoration: underline;
        font-weight: 500;

        &:active {
          opacity: 0.7;
        }
      }
    }
  }

  &.shake-error {
    .agreement-row {
      border: 2rpx solid #ff4757;
      background-color: rgba(255, 71, 87, 0.05);
      animation: shake 0.6s ease-in-out;
    }
  }
}

@keyframes shake {
  0%,
  100% {
    transform: translateX(0);
  }

  10%,
  30%,
  50%,
  70%,
  90% {
    transform: translateX(-10rpx);
  }

  20%,
  40%,
  60%,
  80% {
    transform: translateX(10rpx);
  }
}

.userinfo-popup {
  padding: 20rpx;

  .popup-title {
    font-weight: bold;
    margin-bottom: 20rpx;
    text-align: center;
    padding-bottom: 20rpx;
    border-bottom: 1px solid #f5f5f5;
  }

  .avatar-wrapper {
    width: 120rpx;
    height: 120rpx;
    background-color: #999;
    border-radius: 50%;
    margin-bottom: 60rpx;

    .avatar {
      width: 100%;
      height: 100%;
    }
  }

  .nickname-input {
    padding: 20rpx;
    border-bottom: 1px solid #f5f5f5;
  }

  .btn-wrap {
    position: fixed;
    left: 30rpx;
    right: 30rpx;
    bottom: 30rpx;
    margin-top: 40rpx;
    padding-bottom: env(safe-area-inset-bottom);
  }
}
</style>
