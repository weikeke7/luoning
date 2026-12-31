<template>
  <div class="announcement-config-page">
    <div class="card-wrap mb10 animate-on-enter">
      <a-space wrap>
        <a-button :icon="h(ReloadOutlined)" @click="loadConfig" :loading="loading">
          刷新
        </a-button>
      </a-space>
    </div>

    <div class="card-wrap mb10 animate-on-enter animate-delay-1">
      <a-alert message="开启并保存后，小程序首页会展示公告入口，用户点击可查看完整内容。" type="info" show-icon />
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
          <a-form-item label="启用公告" :name="['value', 'enabled']">
            <a-switch
              v-model:checked="formState.value.enabled"
              checked-children="启用"
              un-checked-children="停用"
            />
            <span class="form-tip">
              {{ formState.value.enabled ? '保存后小程序首页将展示公告' : '关闭后小程序不展示公告' }}
            </span>
          </a-form-item>

          <a-form-item label="公告标题" :name="['value', 'title']">
            <a-input
              v-model:value="formState.value.title"
              placeholder="请输入公告标题"
              :maxlength="50"
              allow-clear
            />
          </a-form-item>

          <a-form-item label="公告内容" :name="['value', 'content']">
            <a-textarea
              v-model:value="formState.value.content"
              :rows="8"
              placeholder="请输入公告内容，支持换行"
              show-count
              :maxlength="1000"
            />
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
  name: '公告配置',
  key: 'announcement',
  value: {
    enabled: false,
    title: '站点公告',
    content: ''
  }
})

function validateTitle(_, value) {
  const title = String(value || '').trim()
  if (formState.value.enabled && !title) {
    return Promise.reject(new Error('请输入公告标题'))
  }
  if (title.length > 50) {
    return Promise.reject(new Error('公告标题不能超过50个字'))
  }
  return Promise.resolve()
}

function validateContent(_, value) {
  const content = String(value || '').trim()
  if (formState.value.enabled && !content) {
    return Promise.reject(new Error('请输入公告内容'))
  }
  if (content.length > 1000) {
    return Promise.reject(new Error('公告内容不能超过1000个字'))
  }
  return Promise.resolve()
}

const rules = {
  value: {
    title: [{ validator: validateTitle, trigger: 'blur' }],
    content: [{ validator: validateContent, trigger: 'blur' }]
  }
}

function normalizeValue(value) {
  if (typeof value === 'string') {
    try {
      return JSON.parse(value)
    } catch (error) {
      console.error('解析公告配置失败:', error)
      return {}
    }
  }

  return value && typeof value === 'object' ? value : {}
}

function loadConfig() {
  loading.value = true

  return baseAPI.get('AnnouncementConfig/getConfig')
    .then((response) => {
      if (response.code === 200 && response.result) {
        const config = response.result
        const value = normalizeValue(config.value)

        Object.assign(formState, {
          id: config.id || '',
          name: config.name || '公告配置',
          key: config.key || 'announcement',
          value: {
            enabled: value.enabled === true || value.enabled === 1 || value.enabled === '1',
            title: value.title ?? '站点公告',
            content: value.content ?? ''
          }
        })
      } else if (response.code !== 200) {
        message.error(response.message || '加载公告配置失败')
      }
    })
    .catch((error) => {
      console.error('加载公告配置失败:', error)
      message.error('加载公告配置失败')
    })
    .finally(() => {
      loading.value = false
    })
}

function onSubmit(values) {
  saveLoading.value = true

  return baseAPI.post('AnnouncementConfig/saveConfig', {
    value: {
      enabled: !!values.value.enabled,
      title: String(values.value.title || '').trim(),
      content: String(values.value.content || '').trim()
    }
  })
    .then((response) => {
      if (response.code === 200) {
        message.success('公告配置保存成功')
        return loadConfig()
      }

      if (response.code !== 400 && response.code !== 403) {
        message.error(response.message || '保存失败')
      }
    })
    .catch((error) => {
      console.error('保存公告配置失败:', error)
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
.announcement-config-page .card-wrap {
  background: #fff;
  border-radius: 8px;
  padding: 24px;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.announcement-config-page .mb10 {
  margin-bottom: 16px;
}

.announcement-config-page .form-tip {
  margin-left: 12px;
  color: #999;
  font-size: 13px;
}

.announcement-config-page .animate-on-enter {
  animation: fadeInUp 0.6s ease-out;
}

.announcement-config-page .animate-delay-1 {
  animation-delay: 0.1s;
}

.announcement-config-page .animate-delay-2 {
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
</style>