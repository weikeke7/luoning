<template>
  <div class="wechat-mnp-config">
    <div class="card-wrap mb10 animate-on-enter">
      <a-space wrap>
        <a-button :icon="h(ReloadOutlined)" @click="onRefresh" :loading="loading">
          刷新
        </a-button>
      </a-space>
    </div>

    <div class="card-wrap mb10 animate-on-enter animate-delay-1">
      <a-alert :message="formState.description" type="info" show-icon />
    </div>

    <div class="card-wrap animate-on-enter animate-delay-2">
      <a-spin :spinning="loading">
        <a-form
          ref="formRef"
          :model="formState"
          :label-col="{ span: 4 }"
          :wrapper-col="{ span: 16 }"
          :rules="rules"
          @finish="onSubmit"
        >
          <a-form-item label="AppID" :name="['value', 'app_id']">
            <a-input v-model:value="formState.value.app_id" placeholder="请输入微信小程序 AppID" />
          </a-form-item>

          <a-form-item label="AppSecret" :name="['value', 'secret']">
            <a-input v-model:value="formState.value.secret" placeholder="请输入微信小程序 AppSecret" />
          </a-form-item>

          <a-form-item label="Token" :name="['value', 'token']">
            <a-input v-model:value="formState.value.token" placeholder="请输入消息推送 Token" />
          </a-form-item>

          <a-form-item label="EncodingAESKey" :name="['value', 'aes_key']">
            <a-input v-model:value="formState.value.aes_key" placeholder="请输入消息加解密密钥" />
          </a-form-item>

          <a-form-item :wrapper-col="{ offset: 4, span: 16 }">
            <a-button type="primary" :icon="h(SaveOutlined)" html-type="submit" :loading="saveLoading">
              保存配置
            </a-button>
          </a-form-item>
        </a-form>
      </a-spin>
    </div>
  </div>
</template>

<script setup>
import { h, onMounted, reactive, ref } from 'vue'
import { message } from 'ant-design-vue'
import { ReloadOutlined, SaveOutlined } from '@ant-design/icons-vue'
import { baseAPI } from '@/api/api.js'

const formRef = ref()
const loading = ref(false)
const saveLoading = ref(false)

const formState = reactive({
  id: '',
  name: '微信小程序配置',
  key: 'wechat_mnp',
  value: {
    app_id: '',
    secret: '',
    token: '',
    aes_key: ''
  },
  description: '用于微信小程序登录、消息推送等能力的基础配置。'
})

const rules = {
  value: {
    app_id: [{ required: true, message: '请输入微信小程序 AppID', trigger: 'change' }],
    secret: [{ required: true, message: '请输入微信小程序 AppSecret', trigger: 'change' }],
    token: [{ required: true, message: '请输入消息推送 Token', trigger: 'change' }],
    aes_key: [{ required: true, message: '请输入消息加解密密钥', trigger: 'change' }]
  }
}

function normalizeValue(value) {
  if (typeof value === 'string') {
    try {
      return JSON.parse(value)
    } catch (error) {
      console.error('解析配置失败:', error)
      return {}
    }
  }

  return value || {}
}

function loadConfig() {
  loading.value = true

  return baseAPI.get('PlatformConfig/getPlatformConfig', {
    key: 'wechat_mnp'
  })
    .then((response) => {
      if (response.code === 200 && response.result) {
        const config = response.result
        const value = normalizeValue(config.value)

        Object.assign(formState, {
          id: config.id || '',
          name: config.name || '微信小程序配置',
          key: config.key || 'wechat_mnp',
          value: {
            app_id: value.app_id || '',
            secret: value.secret || '',
            token: value.token || '',
            aes_key: value.aes_key || ''
          }
        })
      }
    })
    .catch((error) => {
      console.error('加载配置失败:', error)
      message.error('加载配置失败')
    })
    .finally(() => {
      loading.value = false
    })
}

function onSubmit(values) {
  saveLoading.value = true

  return baseAPI.post('PlatformConfig/saveConfig', {
    name: formState.name,
    key: formState.key,
    value: values.value
  })
    .then((response) => {
      if (response.code === 200) {
        message.success('保存成功')
        return loadConfig()
      }

      message.error(response.message || '保存失败')
    })
    .catch((error) => {
      console.error('保存失败:', error)
      message.error('保存失败')
    })
    .finally(() => {
      saveLoading.value = false
    })
}

function onRefresh() {
  loadConfig()
}

onMounted(() => {
  loadConfig()
})
</script>

<style scoped>
.wechat-mnp-config {
  .card-wrap {
    background: #fff;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
  }

  .mb10 {
    margin-bottom: 16px;
  }

  .animate-on-enter {
    animation: fadeInUp 0.6s ease-out;
  }

  .animate-delay-1 {
    animation-delay: 0.1s;
  }

  .animate-delay-2 {
    animation-delay: 0.2s;
  }

  @keyframes fadeInUp {
    from {
      opacity: 0;
      transform: translateY(20px);
    }

    to {
      opacity: 1;
      transform: translateY(0);
    }
  }
}
</style>
