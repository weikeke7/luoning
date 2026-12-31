<template>
  <div class="site-config-page">
    <div class="card-wrap mb10 animate-on-enter">
      <a-space wrap>
        <a-button :icon="h(ReloadOutlined)" @click="loadConfig" :loading="loading">
          刷新
        </a-button>
      </a-space>
    </div>

    <div class="card-wrap mb10 animate-on-enter animate-delay-1">
      <a-alert message="站点标题、Logo、描述和备案号会供前台统一读取。" type="info" show-icon />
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
          <a-form-item label="网站标题" :name="['value', 'title']">
            <a-input v-model:value="formState.value.title" placeholder="请输入网站标题" />
          </a-form-item>

          <a-form-item label="站点副标题" :name="['value', 'subtitle']">
            <a-input v-model:value="formState.value.subtitle" placeholder="请输入站点副标题" />
          </a-form-item>

          <a-form-item label="站点描述" :name="['value', 'description']">
            <a-textarea
              v-model:value="formState.value.description"
              :rows="4"
              placeholder="请输入站点描述"
              show-count
              :maxlength="120"
            />
          </a-form-item>

          <a-form-item label="Logo 地址" :name="['value', 'logo']">
            <a-input v-model:value="formState.value.logo" placeholder="可填写完整 URL、/logo.png 或 OSS 文件路径" />
          </a-form-item>

          <a-form-item v-if="logoPreviewUrl" label="Logo 预览">
            <a-image :src="logoPreviewUrl" :width="64" :height="64" style="object-fit: contain;" />
          </a-form-item>

          <a-form-item label="备案号" :name="['value', 'icp']">
            <a-input v-model:value="formState.value.icp" placeholder="请输入备案号" />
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
import { computed, h, onMounted, reactive, ref } from 'vue'
import { message } from 'ant-design-vue'
import { ReloadOutlined, SaveOutlined } from '@ant-design/icons-vue'
import { baseAPI } from '@/api/api.js'

const formRef = ref()
const loading = ref(false)
const saveLoading = ref(false)

const formState = reactive({
  id: '',
  name: '站点配置',
  key: 'site_settings',
  value: {
    title: '',
    subtitle: '',
    description: '',
    logo: '',
    icp: ''
  }
})

const rules = {
  value: {
    title: [{ required: true, message: '请输入网站标题', trigger: 'blur' }]
  }
}

const logoPreviewUrl = computed(() => {
  const logo = (formState.value.logo || '').trim()
  if (!logo) {
    return ''
  }

  if (logo.startsWith('http://') || logo.startsWith('https://') || logo.startsWith('/')) {
    return logo
  }

  const ossBaseUrl = import.meta.env.VITE_OSS_BASE_URL || ''
  return ossBaseUrl ? `${ossBaseUrl}/${logo}` : ''
})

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
    key: 'site_settings'
  })
    .then((response) => {
      if (response.code === 200 && response.result) {
        const config = response.result
        const value = normalizeValue(config.value)

        Object.assign(formState, {
          id: config.id || '',
          name: config.name || '站点配置',
          key: config.key || 'site_settings',
          value: {
            title: value.title || '',
            subtitle: value.subtitle || '',
            description: value.description || '',
            logo: value.logo || '',
            icp: value.icp || ''
          }
        })
      }
    })
    .catch((error) => {
      console.error('加载站点配置失败:', error)
      message.error('加载站点配置失败')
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
      console.error('保存站点配置失败:', error)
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
.site-config-page {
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
