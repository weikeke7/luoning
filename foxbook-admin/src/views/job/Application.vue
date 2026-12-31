<template>
  <div class="job-application-container">
    <div class="mb10">
      <SearchForm
        :searchFields="searchFields"
        :maxFirstRowItems="4"
        @search="handleSearch"
        @reset="handleReset"
      />
    </div>

    <div class="card-wrap">
      <DataList
        ref="dataListRef"
        api="jobApplication/getListByPage"
        :columns="columns"
      >
        <template #job="{ record }">
          <div class="item-cell">
            <a-image
              v-if="record.job?.images && record.job.images.length"
              :src="getImageUrl(record.job.images[0])"
              :width="44"
              :height="44"
              :preview="false"
            />
            <span>{{ record.job?.title || '（招聘信息已删除）' }}</span>
          </div>
        </template>

        <template #name="{ record }">
          <div class="applicant-cell">
            <a-avatar :src="getImageUrl(record.user?.avatar)" size="small">
              {{ record.name?.slice(0, 1) || '?' }}
            </a-avatar>
            <span>{{ record.name }}</span>
          </div>
        </template>

        <template #intro="{ record }">
          <div class="message-content">{{ record.intro || '—' }}</div>
        </template>

        <template #status="{ record }">
          <a-tag :color="statusColorMap[record.status] || 'default'">
            {{ statusMap[record.status] || record.status }}
          </a-tag>
        </template>

        <template #employer="{ record }">
          {{ record.employer?.nickname || record.employer_id }}
        </template>

        <template #action="{ record }">
          <a-popconfirm title="确认删除这条报名记录？岗位报名数会同步减少。" @confirm="handleDelete(record)">
            <a-button type="link" size="small" danger>
              删除
            </a-button>
          </a-popconfirm>
        </template>
      </DataList>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { message } from 'ant-design-vue'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import { baseAPI } from '@/api/api.js'
import { getImageUrl } from '@/utils/utils'

const dataListRef = ref()

const statusMap = {
  0: '待处理',
  1: '合适',
  2: '不合适'
}
const statusColorMap = {
  0: 'orange',
  1: 'green',
  2: 'red'
}
const statusOptions = Object.entries(statusMap).map(([value, label]) => ({
  label,
  value: Number(value)
}))

const searchFields = [
  { label: '报名人姓名', prop: 'name', type: 'input', placeholder: '请输入报名人姓名' },
  { label: '处理状态', prop: 'status', type: 'select', options: statusOptions },
  { label: '招聘ID', prop: 'job_id', type: 'input', placeholder: '请输入招聘信息ID' },
  { label: '报名用户ID', prop: 'user_id', type: 'input', placeholder: '请输入报名用户ID' },
  { label: '招聘方ID', prop: 'employer_id', type: 'input', placeholder: '请输入招聘方用户ID' },
  { label: '创建时间', prop: 'created_at', type: 'daterange' }
]

const columns = [
  { title: '招聘信息', dataIndex: 'job', width: 240, slot: true },
  { title: '报名人', dataIndex: 'name', width: 150, slot: true },
  { title: '联系电话', dataIndex: 'phone', width: 140 },
  { title: '自我介绍', dataIndex: 'intro', width: 300, slot: true },
  { title: '处理状态', dataIndex: 'status', width: 100, slot: true },
  { title: '招聘方', dataIndex: 'employer', width: 140, slot: true },
  { title: '报名时间', dataIndex: 'created_at', width: 170 },
  { title: '操作', dataIndex: 'action', width: 100, slot: true, fixed: 'right' }
]

function handleSearch(params) {
  dataListRef.value.search({ queryForm: params })
}

function handleReset() {
  dataListRef.value.reset()
}

function handleDelete(record) {
  baseAPI.post('jobApplication/deleteApplication', { id: record.id })
    .then(() => {
      message.success('删除成功')
      dataListRef.value.refreshData()
    })
    .catch((error) => {
      message.error(`删除失败：${error?.message || '请稍后重试'}`)
    })
}
</script>

<style scoped>
.job-application-container {
  padding: 24px;
}

.item-cell {
  display: flex;
  align-items: center;
  gap: 8px;
}

.applicant-cell {
  display: flex;
  align-items: center;
  gap: 8px;
}

.message-content {
  white-space: pre-wrap;
  word-break: break-word;
}
</style>