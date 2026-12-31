<template>
  <div class="email-config-page">
    <div class="card-wrap mb10 animate-on-enter">
      <a-space wrap>
        <a-button :icon="h(ReloadOutlined)" @click="loadConfig" :loading="loading">
          刷新
        </a-button>
      </a-space>
    </div>

    <div class="card-wrap mb10 animate-on-enter animate-delay-1">
      <a-alert message="用于阿里云邮件推送验证码发送，保存后用户注册/登录验证码会读取这组配置。" type="info" show-icon />
    </div>

    <div class="card-wrap animate-on-enter animate-delay-2">
      <a-spin :spinning="loading">
        <a-form
          ref="formRef"
          :model="formState"
          :label-col="{ span: 5 }"
          :wrapper-col="{ span: 15 }"
          :rules="rules"
          @finish="onSubmit"
        >
          <a-form-item label="AccessKey ID" :name="['value', 'access_key_id']">
            <a-input v-model:value="formState.value.access_key_id" placeholder="请输入阿里云 AccessKey ID" />
          </a-form-item>

          <a-form-item label="AccessKey Secret" :name="['value', 'access_key_secret']">
            <a-input-password
              v-model:value="formState.value.access_key_secret"
              placeholder="请输入阿里云 AccessKey Secret"
            />
          </a-form-item>

          <a-form-item label="发信地址" :name="['value', 'account_name']">
            <a-input v-model:value="formState.value.account_name" placeholder="请输入发信地址，如 no-reply@example.com" />
          </a-form-item>

          <a-form-item label="发信别名" :name="['value', 'from_alias']">
            <a-input v-model:value="formState.value.from_alias" placeholder="请输入发信别名" />
          </a-form-item>

          <a-form-item label="Reply-To">
            <a-switch v-model:checked="formState.value.reply_to_address" />
            <span class="switch-copy">允许收件人回复到发信地址</span>
          </a-form-item>

          <a-form-item label="SSL 校验">
            <a-switch v-model:checked="formState.value.ssl_verify" />
            <span class="switch-copy">生产环境建议开启</span>
          </a-form-item>

          <a-form-item :wrapper-col="{ offset: 5, span: 15 }">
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
  name: '阿里云邮件推送配置',
  key: 'aliyun_direct_mail',
  value: {
    access_key_id: '',
    access_key_secret: '',
    account_name: '',
    from_alias: '',
    reply_to_address: false,
    ssl_verify: true
  }
})

const rules = {
  value: {
    access_key_id: [{ required: true, message: '请输入 AccessKey ID', trigger: 'blur' }],
    access_key_secret: [{ required: true, message: '请输入 AccessKey Secret', trigger: 'blur' }],
    account_name: [{ required: true, message: '请输入发信地址', trigger: 'blur' }],
    from_alias: [{ required: true, message: '请输入发信别名', trigger: 'blur' }]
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
    key: 'aliyun_direct_mail'
  })
    .then((response) => {
      if (response.code === 200 && response.result) {
        const config = response.result
        const value = normalizeValue(config.value)

        Object.assign(formState, {
          id: config.id || '',
          name: config.name || '阿里云邮件推送配置',
          key: config.key || 'aliyun_direct_mail',
          value: {
            access_key_id: value.access_key_id || '',
            access_key_secret: value.access_key_secret || '',
            account_name: value.account_name || '',
            from_alias: value.from_alias || '',
            reply_to_address: Boolean(value.reply_to_address),
            ssl_verify: value.ssl_verify !== false
          }
        })
      }
    })
    .catch((error) => {
      console.error('加载邮件配置失败:', error)
      message.error('加载邮件配置失败')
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
    value: {
      ...values.value,
      reply_to_address: formState.value.reply_to_address,
      ssl_verify: formState.value.ssl_verify
    }
  })
    .then((response) => {
      if (response.code === 200) {
        message.success('保存成功')
        return loadConfig()
      }

      message.error(response.message || '保存失败')
    })
    .catch((error) => {
      console.error('保存邮件配置失败:', error)
      message.error('保存失败')
    })
    .finally(() => {
      saveLoading.value = false
    })
}

onMounted(() => {
  loadConfig()
})
</script>

<style scoped>
.email-config-page {
  .card-wrap {
    background: #fff;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
  }

  .mb10 {
    margin-bottom: 16px;
  }

  .switch-copy {
    margin-left: 12px;
    color: #6b7280;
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
