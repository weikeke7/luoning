<template>
  <div class="discuss-page">
    <SearchForm :searchFields="searchFields" @search="search" @reset="reset" />
    <div class="card-wrap">
      <div class="toolbar">
        <a-button type="primary" @click="openCreate">新增话题</a-button>
      </div>
      <DataList ref="list" api="discuss/getListByPage" :columns="columns">
        <template #author="{ record }">
          <div class="author-cell">
            <a-avatar v-if="record.user?.avatar" :src="getImageUrl(record.user.avatar)" size="small" />
            <span>{{ record.user?.nickname || record.user?.username || '-' }}</span>
          </div>
        </template>
        <template #content="{ record }">
          <span class="ellipsis-text" :title="record.content">{{ record.content || '-' }}</span>
        </template>
        <template #moderation_status="{ record }">
          <ContentModeration type="discuss" :id="record.id" :status="record.moderation_status" @done="list.refreshData()" />
        </template>
        <template #created_at="{ record }">
          {{ record.created_at ? dayjs.unix(record.created_at).format('YYYY-MM-DD HH:mm:ss') : '-' }}
        </template>
        <template #actions="{ record }">
          <a-button type="link" size="small" @click="openEdit(record)">编辑</a-button>
          <a-button type="link" size="small" danger @click="askDelete(record)">删除</a-button>
        </template>
      </DataList>
    </div>

    <a-modal
      v-model:open="formVisible"
      :title="formState.id ? '编辑话题' : '新增话题'"
      width="760px"
      :confirm-loading="saving"
      :mask-closable="!saving"
      :closable="!saving"
      ok-text="保存"
      @ok="submitForm"
      @cancel="closeForm"
    >
      <a-form layout="vertical">
        <a-form-item label="话题标题" required>
          <a-input v-model:value="formState.title" :maxlength="30" show-count placeholder="请输入话题标题" />
        </a-form-item>
        <a-form-item label="话题作者" required>
          <a-select
            v-model:value="formState.user_id"
            show-search
            :filter-option="false"
            :options="userOptions"
            :field-names="{ label: 'label', value: 'id' }"
            placeholder="请输入昵称或用户名搜索"
            @search="loadUsers"
          />
        </a-form-item>
        <a-form-item label="话题内容" required>
          <a-textarea v-model:value="formState.content" :rows="6" placeholder="请输入话题内容" />
        </a-form-item>
        <a-form-item label="话题图片">
          <div class="media-grid">
            <div v-for="(key, index) in formState.media" :key="key" class="media-item">
              <img :src="getImageUrl(key)" alt="话题图片" />
              <a-button class="media-remove" size="small" danger :disabled="uploading" @click="removeMedia(index)">移除</a-button>
            </div>
            <div v-if="formState.media.length < 9" class="media-add" :class="{ disabled: uploading }" @click="chooseFiles">
              <span>{{ uploading ? '上传中…' : '添加图片' }}</span>
              <small>{{ formState.media.length }}/9</small>
            </div>
          </div>
          <input ref="fileInput" type="file" accept="image/*" multiple style="display: none" @change="handleFileSelect" />
          <div class="upload-tip">最多上传 9 张图片，单张不超过 10MB。</div>
        </a-form-item>
      </a-form>
    </a-modal>

    <a-modal
      v-model:open="deleteVisible"
      title="删除话题"
      :confirm-loading="deleting"
      ok-text="确认删除"
      ok-type="danger"
      @ok="confirmDelete"
      @cancel="deleteVisible = false"
    >
      <p>确认删除话题「{{ deletingRecord?.title }}」吗？</p>
      <p v-if="deletingRecord?.linked_post_count > 0">
        该话题下有 <strong>{{ deletingRecord.linked_post_count }}</strong> 条帖子。删除话题后帖子会保留，但不再归属这个话题。
      </p>
      <p v-else>当前没有帖子归属该话题，删除后无法恢复。</p>
    </a-modal>
  </div>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { message } from 'ant-design-vue'
import dayjs from 'dayjs'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import ContentModeration from '@/components/ContentModeration.vue'
import { baseAPI } from '@/api/api.js'
import { uploadFile } from '@/utils/ossUpload'
import { getImageUrl } from '@/utils/utils'

const list = ref()
const fileInput = ref()
const formVisible = ref(false)
const deleteVisible = ref(false)
const saving = ref(false)
const deleting = ref(false)
const uploading = ref(false)
const deletingRecord = ref(null)
const userOptions = ref([])

const formState = reactive({
  id: '',
  title: '',
  user_id: undefined,
  content: '',
  media: []
})

const searchFields = [
  { label: '标题', prop: 'title', type: 'input' },
  { label: '用户ID', prop: 'user_id', type: 'input' },
  {
    label: '审核状态',
    prop: 'moderation_status',
    type: 'select',
    options: [
      { label: '检测中', value: 0 },
      { label: '通过', value: 1 },
      { label: '待人工', value: 2 },
      { label: '驳回', value: 3 },
      { label: '异常', value: 4 }
    ]
  }
]

const columns = [
  { title: '标题', dataIndex: 'title' },
  { title: '作者', dataIndex: 'author', slot: true },
  { title: '话题内容', dataIndex: 'content', slot: true },
  { title: '帖子数', dataIndex: 'linked_post_count', width: 90 },
  { title: '浏览', dataIndex: 'view_count', width: 80 },
  { title: '审核状态', dataIndex: 'moderation_status', slot: true },
  { title: '创建时间', dataIndex: 'created_at', slot: true, width: 170 },
  { title: '操作', dataIndex: 'actions', slot: true, width: 130, fixed: 'right' }
]

function search(params) {
  list.value.search({ queryForm: params })
}

function reset() {
  list.value.reset()
}

function authorOption(user, fallbackId) {
  const id = String(user?.id || fallbackId || '')
  if (!id) return null
  return {
    id,
    label: user?.nickname || user?.username || `用户 ${id}`,
    nickname: user?.nickname || '',
    username: user?.username || '',
    avatar: user?.avatar || ''
  }
}

function mergeOption(option) {
  if (!option || userOptions.value.some((item) => item.id === option.id)) return
  userOptions.value = [option, ...userOptions.value]
}

function loadUsers(keyword = '') {
  return baseAPI.get('discuss/searchUsers', { keyword: keyword.trim(), limit: 20 }).then((res) => {
    if (res.code === 200) {
      const selected = userOptions.value.find((item) => item.id === formState.user_id)
      userOptions.value = res.result || []
      mergeOption(selected)
      mergeOption(authorOption(null, formState.user_id))
    }
  })
}

function resetForm() {
  Object.assign(formState, { id: '', title: '', user_id: undefined, content: '', media: [] })
  userOptions.value = []
}

async function openCreate() {
  resetForm()
  formVisible.value = true
  loadUsers('')
}

function openEdit(record) {
  resetForm()
  Object.assign(formState, {
    id: record.id,
    title: record.title || '',
    user_id: record.user_id,
    content: record.content || '',
    media: Array.isArray(record.media) ? [...record.media] : []
  })
  mergeOption(authorOption(record.user, record.user_id))
  formVisible.value = true
  loadUsers('')
}

function closeForm() {
  if (saving.value || uploading.value) return
  formVisible.value = false
}

function chooseFiles() {
  if (uploading.value || formState.media.length >= 9) return
  fileInput.value?.click()
}

function removeMedia(index) {
  if (uploading.value) return
  formState.media.splice(index, 1)
}

async function handleFileSelect(event) {
  const files = Array.from(event.target.files || [])
  event.target.value = ''
  if (!files.length || uploading.value) return
  if (files.length > 9 - formState.media.length) {
    message.warning('最多上传 9 张图片')
    return
  }
  if (files.some((file) => !file.type.startsWith('image/') || file.size > 10 * 1024 * 1024)) {
    message.error('只能上传不超过 10MB 的图片')
    return
  }
  uploading.value = true
  try {
    for (const file of files) {
      if (formState.media.length >= 9) break
      const result = await uploadFile(file)
      if (result?.key && !formState.media.includes(result.key)) {
        formState.media.push(result.key)
      }
    }
  } catch (error) {
    message.error(error?.message || '图片上传失败')
  } finally {
    uploading.value = false
  }
}

async function submitForm() {
  if (saving.value || uploading.value) {
    if (uploading.value) message.warning('图片仍在上传，请稍候')
    return
  }
  if (!formState.title.trim()) {
    message.warning('请填写话题标题')
    return
  }
  if (!formState.user_id) {
    message.warning('请选择话题作者')
    return
  }
  if (!formState.content.trim()) {
    message.warning('请填写话题内容')
    return
  }
  saving.value = true
  try {
    const res = await baseAPI.post('discuss/save', {
      id: formState.id,
      title: formState.title.trim(),
      user_id: formState.user_id,
      content: formState.content.trim(),
      media: [...formState.media]
    })
    if (res.code === 200) {
      message.success(res.message || '保存成功')
      formVisible.value = false
      list.value.refreshData()
    }
  } finally {
    saving.value = false
  }
}

function askDelete(record) {
  deletingRecord.value = record
  deleteVisible.value = true
}

async function confirmDelete() {
  if (!deletingRecord.value || deleting.value) return
  deleting.value = true
  try {
    const res = await baseAPI.post('discuss/deleteDiscuss', { id: deletingRecord.value.id })
    if (res.code === 200) {
      const detached = Number(res.result?.detached_posts || 0)
      message.success(detached > 0 ? `话题已删除，${detached} 条帖子已保留并解除归属` : '话题已删除')
      deleteVisible.value = false
      list.value.refreshData()
    }
  } finally {
    deleting.value = false
  }
}
</script>

<style scoped>
.discuss-page {
  padding: 24px;
}
.toolbar {
  display: flex;
  justify-content: flex-end;
  margin-bottom: 16px;
}
.author-cell {
  display: flex;
  align-items: center;
  gap: 8px;
}
.ellipsis-text {
  display: inline-block;
  max-width: 260px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  vertical-align: bottom;
}
.media-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}
.media-item {
  position: relative;
  width: 104px;
  height: 104px;
  overflow: hidden;
  border-radius: 6px;
  border: 1px solid #f0f0f0;
}
.media-item img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.media-remove {
  position: absolute;
  right: 4px;
  bottom: 4px;
}
.media-add {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  width: 104px;
  height: 104px;
  border: 1px dashed #d9d9d9;
  border-radius: 6px;
  color: #666;
  cursor: pointer;
  background: #fafafa;
}
.media-add:hover {
  border-color: #1677ff;
  color: #1677ff;
}
.media-add.disabled {
  cursor: not-allowed;
  opacity: 0.65;
}
.media-add small {
  margin-top: 4px;
  color: #999;
}
.upload-tip {
  margin-top: 8px;
  color: #999;
  font-size: 12px;
}
</style>