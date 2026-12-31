<template>
  <div class="page-container">
    <div class="mb10">
      <SearchForm :searchFields="searchFields" :maxFirstRowItems="4" @search="handleSearch" @reset="handleReset" />
    </div>

    <div class="mb10 table-operations">
      <a-button type="primary" @click="openCreateModal">新建消息</a-button>
    </div>

    <div class="card-wrap animate-on-enter">
      <DataList ref="dataListRef" api="activityMessage/getListByPage" :columns="columns" @loaded="handleLoaded">
        <template #creator="{ record }">
          <span>{{ record.creator?.real_name || record.creator?.username || '-' }}</span>
        </template>
        <template #status_text="{ record }">
          <a-tag :color="statusColorMap[record.status] || 'default'">{{ record.status_text }}</a-tag>
        </template>
        <template #summary="{ record }">
          <div class="summary-cell">{{ record.summary || '-' }}</div>
        </template>
        <template #actions="{ record }">
          <div class="action-buttons">
            <a-button type="link" size="small" @click="handleView(record)">查看</a-button>
            <a-popconfirm
              v-if="record.status === 1"
              title="下架后用户将看不到这条活动消息，确认下架？"
              ok-text="确认"
              cancel-text="取消"
              @confirm="handleOffline(record)"
            >
              <a-button type="link" size="small">下架</a-button>
            </a-popconfirm>
            <a-popconfirm
              v-if="record.status === 3"
              title="上架后用户将重新看到这条活动消息，确认上架？"
              ok-text="确认"
              cancel-text="取消"
              @confirm="handleOnline(record)"
            >
              <a-button type="link" size="small">上架</a-button>
            </a-popconfirm>
            <a-popconfirm
              :title="deleteConfirmTitle(record)"
              ok-text="确认"
              cancel-text="取消"
              @confirm="handleDelete(record)"
            >
              <a-button type="link" size="small" danger>删除</a-button>
            </a-popconfirm>
          </div>
        </template>
      </DataList>
    </div>

    <a-modal
      v-model:open="createVisible"
      title="发送活动消息"
      width="980px"
      :confirm-loading="submitLoading"
      @ok="handleSubmit"
      @cancel="handleCancel"
    >
      <a-form layout="vertical">
        <a-form-item label="活动标题" required>
          <a-input v-model:value="formState.title" maxlength="100" placeholder="请输入活动标题" />
        </a-form-item>

        <a-form-item label="活动封面" required>
          <div class="cover-upload">
            <div class="cover-upload-box" :class="{ 'has-image': formState.cover }" @click="triggerFileInput">
              <img v-if="formState.cover" :src="getImageUrl(formState.cover)" alt="活动封面" class="cover-upload-image">
              <div v-else class="cover-upload-placeholder">
                <div class="cover-upload-text">点击上传封面图片</div>
                <div class="cover-upload-hint">建议使用 16:9 比例图片</div>
              </div>
            </div>
            <input ref="fileInputRef" type="file" accept="image/*" style="display: none" @change="handleFileSelect">
            <div v-if="formState.cover" class="cover-upload-actions">
              <a-button size="small" @click="triggerFileInput">重新上传</a-button>
              <a-button size="small" danger @click="removeCover">删除封面</a-button>
            </div>
            <div v-if="uploading" class="cover-upload-progress">
              <a-progress :percent="uploadProgress" size="small" />
            </div>
          </div>
        </a-form-item>

        <div class="form-grid">
          <a-form-item label="推送范围" required>
            <a-radio-group v-model:value="formState.target_type">
              <a-radio :value="1">全部用户</a-radio>
              <a-radio :value="2">指定用户</a-radio>
            </a-radio-group>
          </a-form-item>

          <a-form-item label="内容类型" required>
            <a-radio-group v-model:value="formState.content_type">
              <a-radio :value="1">URL 地址</a-radio>
              <a-radio :value="2">富文本</a-radio>
            </a-radio-group>
          </a-form-item>
        </div>

        <a-form-item v-if="formState.target_type === 2" label="推送用户" required>
          <a-select
            v-model:value="formState.user_ids"
            mode="multiple"
            show-search
            :filter-option="false"
            :options="userOptions"
            :field-names="{ label: 'label', value: 'id' }"
            placeholder="请输入昵称或用户名搜索"
            @search="handleUserSearch"
          />
        </a-form-item>

        <a-form-item v-if="formState.content_type === 1" label="活动地址" required>
          <a-input v-model:value="formState.url" placeholder="请输入完整的 http(s):// 地址" />
        </a-form-item>

        <a-form-item v-else label="活动内容" required>
          <div class="editor-shell">
            <Toolbar style="border-bottom: 1px solid #f0f0f0" :editor="editorRef" :defaultConfig="toolbarConfig" :mode="mode" />
            <Editor
              style="height: 360px; overflow-y: hidden"
              v-model="formState.content"
              :defaultConfig="editorConfig"
              :mode="mode"
              @onCreated="handleCreated"
            />
          </div>
        </a-form-item>
      </a-form>
    </a-modal>

    <a-modal v-model:open="detailVisible" title="活动消息详情" width="900px" :footer="null">
      <a-descriptions v-if="currentRecord" bordered :column="2">
        <a-descriptions-item label="标题" :span="2">{{ currentRecord.title }}</a-descriptions-item>
        <a-descriptions-item label="推送范围">{{ currentRecord.target_type_text }}</a-descriptions-item>
        <a-descriptions-item label="内容类型">{{ currentRecord.content_type_text }}</a-descriptions-item>
        <a-descriptions-item label="发送状态">{{ currentRecord.status_text }}</a-descriptions-item>
        <a-descriptions-item label="接收人数">{{ currentRecord.recipient_count || 0 }}</a-descriptions-item>
        <a-descriptions-item label="创建人">
          {{ currentRecord.creator?.real_name || currentRecord.creator?.username || '-' }}
        </a-descriptions-item>
        <a-descriptions-item label="发送时间">{{ formatDateTime(currentRecord.sent_at) }}</a-descriptions-item>
        <a-descriptions-item label="创建时间">{{ formatDateTime(currentRecord.created_at) }}</a-descriptions-item>
        <a-descriptions-item v-if="currentRecord.cover" label="活动封面" :span="2">
          <img :src="getImageUrl(currentRecord.cover)" alt="活动封面" class="detail-cover">
        </a-descriptions-item>
        <a-descriptions-item v-if="currentRecord.url" label="活动地址" :span="2">
          <a :href="currentRecord.url" target="_blank">{{ currentRecord.url }}</a>
        </a-descriptions-item>
        <a-descriptions-item label="摘要" :span="2">{{ currentRecord.summary || '-' }}</a-descriptions-item>
        <a-descriptions-item v-if="currentRecord.failed_reason" label="失败原因" :span="2">
          <span class="danger-text">{{ currentRecord.failed_reason }}</span>
        </a-descriptions-item>
        <a-descriptions-item v-if="currentRecord.content_type === 2" label="富文本内容" :span="2">
          <div class="detail-html" v-html="currentRecord.content || ''"></div>
        </a-descriptions-item>
      </a-descriptions>
    </a-modal>
  </div>
</template>

<script setup>
import '@wangeditor/editor/dist/css/style.css'
import { onBeforeUnmount, onMounted, reactive, ref, shallowRef } from 'vue'
import { message } from 'ant-design-vue'
import { Editor, Toolbar } from '@wangeditor/editor-for-vue'
import dayjs from 'dayjs'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import { baseAPI } from '@/api/api.js'
import { uploadFile } from '@/utils/ossUpload'
import { getImageUrl } from '@/utils/utils'

const dataListRef = ref()
const createVisible = ref(false)
const detailVisible = ref(false)
const submitLoading = ref(false)
const currentRecord = ref(null)
const userOptions = ref([])
const editorRef = shallowRef()
const fileInputRef = ref()
const uploading = ref(false)
const uploadProgress = ref(0)

const mode = 'default'
const toolbarConfig = {}
const editorConfig = {
  placeholder: '请输入活动富文本内容...'
}

const statusColorMap = {
  0: 'gold',
  1: 'green',
  2: 'red',
  3: 'default'
}

const formState = reactive({
  title: '',
  cover: '',
  target_type: 1,
  content_type: 1,
  user_ids: [],
  url: '',
  content: ''
})

const searchFields = [
  {
    label: '标题',
    prop: 'title',
    type: 'input',
    placeholder: '请输入活动标题'
  },
  {
    label: '发送状态',
    prop: 'status',
    type: 'select',
    placeholder: '请选择发送状态',
    options: [
      { label: '待发送', value: 0 },
      { label: '已发送', value: 1 },
      { label: '发送失败', value: 2 },
      { label: '已下架', value: 3 }
    ]
  },
  {
    label: '推送范围',
    prop: 'target_type',
    type: 'select',
    placeholder: '请选择推送范围',
    options: [
      { label: '全部用户', value: 1 },
      { label: '指定用户', value: 2 }
    ]
  },
  {
    label: '内容类型',
    prop: 'content_type',
    type: 'select',
    placeholder: '请选择内容类型',
    options: [
      { label: '链接跳转', value: 1 },
      { label: '富文本', value: 2 }
    ]
  },
  {
    label: '创建时间',
    prop: 'created_at',
    type: 'daterange',
    span: 8
  }
]

const columns = [
  {
    title: '标题',
    dataIndex: 'title',
    width: 220
  },
  {
    title: '摘要',
    dataIndex: 'summary',
    slot: true,
    width: 280
  },
  {
    title: '内容类型',
    dataIndex: 'content_type_text',
    width: 120
  },
  {
    title: '推送范围',
    dataIndex: 'target_type_text',
    width: 120
  },
  {
    title: '接收人数',
    dataIndex: 'recipient_count',
    width: 100
  },
  {
    title: '状态',
    dataIndex: 'status_text',
    slot: true,
    width: 120
  },
  {
    title: '创建人',
    dataIndex: 'creator',
    slot: true,
    width: 140
  },
  {
    title: '发送时间',
    dataIndex: 'sent_at',
    customRender: ({ record }) => formatDateTime(record.sent_at),
    width: 180
  },
  {
    title: '创建时间',
    dataIndex: 'created_at',
    customRender: ({ record }) => formatDateTime(record.created_at),
    width: 180
  },
  {
    title: '操作',
    key: 'action',
    dataIndex: 'actions',
    slot: true,
    width: 220
  }
]

function handleSearch(params) {
  dataListRef.value.search({ queryForm: params })
}

function handleReset() {
  dataListRef.value.reset()
}

function openCreateModal() {
  resetForm()
  createVisible.value = true
  loadUsers('')
}

function handleCancel() {
  createVisible.value = false
}

function resetForm() {
  formState.title = ''
  formState.cover = ''
  formState.target_type = 1
  formState.content_type = 1
  formState.user_ids = []
  formState.url = ''
  formState.content = ''
  userOptions.value = []
}

function handleCreated(editor) {
  editorRef.value = editor
}

function handleSubmit() {
  if (!formState.title.trim()) {
    message.warning('请填写活动标题')
    return
  }

  if (!formState.cover.trim()) {
    message.warning('请上传活动封面')
    return
  }

  if (formState.target_type === 2 && formState.user_ids.length === 0) {
    message.warning('请选择推送用户')
    return
  }

  if (formState.content_type === 1 && !formState.url.trim()) {
    message.warning('请填写活动地址')
    return
  }

  if (formState.content_type === 2 && !formState.content.trim()) {
    message.warning('请填写活动内容')
    return
  }

  submitLoading.value = true
  baseAPI.post('activityMessage/save', {
    title: formState.title.trim(),
    cover: formState.cover.trim(),
    target_type: formState.target_type,
    content_type: formState.content_type,
    user_ids: formState.user_ids,
    url: formState.url.trim(),
    content: formState.content
  }).then((res) => {
    if (res.code === 200) {
      message.success(res.message || '发送成功')
      createVisible.value = false
      dataListRef.value.refreshData()
      resetForm()
    } else {
      message.error(res.message || '发送失败')
    }
  }).catch((error) => {
    message.error(error?.message || '发送失败')
  }).finally(() => {
    submitLoading.value = false
  })
}

function handleView(record) {
  baseAPI.get('activityMessage/getDetail', { id: record.id }).then((res) => {
    if (res.code === 200) {
      currentRecord.value = res.result
      detailVisible.value = true
    } else {
      message.error(res.message || '加载详情失败')
    }
  })
}

function handleOffline(record) {
  changeOnlineStatus('activityMessage/takeOffline', record)
}

function handleOnline(record) {
  changeOnlineStatus('activityMessage/putOnline', record)
}

function changeOnlineStatus(api, record) {
  baseAPI.post(api, { id: record.id }).then((res) => {
    if (res.code === 200) {
      message.success(res.message || '操作成功')
      dataListRef.value?.reload()
    } else {
      message.error(res.message || '操作失败')
    }
  }).catch((error) => {
    message.error(error?.message || '操作失败')
  })
}

function deleteConfirmTitle(record) {
  if (record.status === 1 || record.status === 3) {
    return '删除后已投递的用户消息也会移除，确认删除？'
  }
  return '确认删除该活动消息？'
}

function handleDelete(record) {
  baseAPI.post('activityMessage/deleteActivity', { id: record.id }).then((res) => {
    if (res.code === 200) {
      message.success(res.message || '删除成功')
      dataListRef.value?.refreshData()
    } else {
      message.error(res.message || '删除失败')
    }
  }).catch((error) => {
    message.error(error?.message || '删除失败')
  })
}

let statusPollTimer = null

function handleLoaded(records) {
  const hasPending = Array.isArray(records) && records.some((record) => Number(record.status) === 0)
  if (hasPending && statusPollTimer === null) {
    statusPollTimer = window.setInterval(() => {
      dataListRef.value?.reload()
    }, 2000)
  } else if (!hasPending) {
    stopStatusPoll()
  }
}

function stopStatusPoll() {
  if (statusPollTimer !== null) {
    window.clearInterval(statusPollTimer)
    statusPollTimer = null
  }
}

function handleUserSearch(keyword) {
  loadUsers(keyword)
}

function triggerFileInput() {
  fileInputRef.value?.click()
}

function handleFileSelect(event) {
  const file = event.target.files?.[0]
  if (!file) {
    return
  }

  if (!file.type.startsWith('image/')) {
    message.error('只能上传图片文件')
    event.target.value = ''
    return
  }

  if (file.size > 10 * 1024 * 1024) {
    message.error('图片大小不能超过 10MB')
    event.target.value = ''
    return
  }

  uploading.value = true
  uploadProgress.value = 30

  uploadFile(file).then((result) => {
    uploadProgress.value = 100
    formState.cover = result.url
    message.success('封面上传成功')
  }).catch((error) => {
    message.error(error?.message || '封面上传失败')
  }).finally(() => {
    uploading.value = false
    uploadProgress.value = 0
    event.target.value = ''
  })
}

function removeCover() {
  formState.cover = ''
}

function loadUsers(keyword = '') {
  return baseAPI.get('activityMessage/searchUsers', {
    keyword,
    limit: 20
  }).then((res) => {
    if (res.code === 200) {
      userOptions.value = res.result || []
    }
  })
}

function formatDateTime(value) {
  if (!value) {
    return '-'
  }

  return dayjs.unix(value).format('YYYY-MM-DD HH:mm:ss')
}

onMounted(() => {
  loadUsers('')
})

onBeforeUnmount(() => {
  stopStatusPoll()
  const editor = editorRef.value
  if (editor) {
    editor.destroy()
  }
})
</script>

<style scoped>
.page-container {
  padding: 24px;
}

.table-operations {
  display: flex;
  align-items: center;
  gap: 12px;
}

.action-buttons {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
}

.form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}

.editor-shell {
  border: 1px solid #d9d9d9;
  border-radius: 8px;
  overflow: hidden;
}

.cover-upload {
  display: grid;
  gap: 10px;
}

.cover-upload-box {
  width: 320px;
  height: 180px;
  border: 1px dashed #d9d9d9;
  border-radius: 10px;
  overflow: hidden;
  cursor: pointer;
  background: #fafafa;
  transition: border-color 0.2s ease;
}

.cover-upload-box:hover {
  border-color: #1677ff;
}

.cover-upload-box.has-image {
  border-style: solid;
}

.cover-upload-image,
.detail-cover {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.cover-upload-placeholder {
  height: 100%;
  display: grid;
  place-items: center;
  text-align: center;
  color: #8c8c8c;
  padding: 12px;
}

.cover-upload-text {
  font-size: 14px;
  color: #595959;
}

.cover-upload-hint {
  font-size: 12px;
}

.cover-upload-actions {
  display: flex;
  gap: 8px;
}

.cover-upload-progress {
  max-width: 320px;
}

.summary-cell {
  color: #666;
  line-height: 1.6;
  white-space: normal;
}

.detail-html {
  max-height: 420px;
  overflow-y: auto;
  line-height: 1.8;
}

.detail-cover {
  max-width: 320px;
  height: 180px;
  border-radius: 10px;
}

.danger-text {
  color: #ff4d4f;
}
</style>
