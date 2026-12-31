<template>
  <div class="reply-container">
    <div class="mb10">
      <SearchForm :searchFields="searchFields" :maxFirstRowItems="3" @search="handleSearch" @reset="handleReset" />
    </div>

    <div class="mb10">
      <div class="table-operations">
        <a-button type="primary" danger :disabled="!hasSelected" @click="handleBatchDelete">
          批量删除
        </a-button>
        <span v-if="hasSelected" style="margin-left: 8px;">
          已选择 {{ selectedRowKeys.length }} 项
        </span>
      </div>
    </div>

    <div class="card-wrap">
      <DataList
        ref="dataListRef"
        api="comment/getListByPage"
        deleteApi="comment/deleteComment"
        :columns="columns"
        :rowSelection="rowSelection"
         @action="onAction"
       >
         <template #moderation_status="{ record }"><ContentModeration type="comment" :id="record.id" :status="record.moderation_status" @done="dataListRef.refreshData()" /></template>
        <template #user="{ record }">
          <div v-if="record.user" class="user-cell">
            <a-avatar :size="32" :src="record.user.avatar ? getImageUrl(record.user.avatar) : undefined">
              {{ record.user.nickname ? record.user.nickname.charAt(0) : (record.user.username ? record.user.username.charAt(0) : 'U') }}
            </a-avatar>
            <div style="margin-left: 5px;">{{ record.user.nickname || record.user.username }}</div>
          </div>
          <div v-else class="text-gray-400">用户已删除</div>
        </template>

        <template #post="{ record }">
          <div v-if="record.post">
            <div class="content-cell" :title="record.post.content">{{ record.post.content || '无内容' }}</div>
          </div>
          <div v-else class="text-gray-400">帖子已删除</div>
        </template>
      </DataList>
    </div>

    <a-modal v-model:open="detailModalVisible" title="评论详情" :footer="null" width="600px">
      <div v-if="currentComment">
        <a-descriptions :column="1" bordered>
          <a-descriptions-item label="评论用户">
            <div v-if="currentComment.user">
              {{ currentComment.user.nickname || currentComment.user.username }}
              <span class="text-gray-500">(ID: {{ currentComment.user.id }})</span>
            </div>
            <span v-else class="text-gray-400">用户已删除</span>
          </a-descriptions-item>
          <a-descriptions-item label="评论内容">
            <div class="whitespace-pre-wrap">{{ currentComment.content }}</div>
          </a-descriptions-item>
          <a-descriptions-item label="所属帖子">
            <div v-if="currentComment.post">
              <div class="whitespace-pre-wrap">{{ currentComment.post.content || '无内容' }}</div>
              <span class="text-gray-500">(ID: {{ currentComment.post.id }})</span>
            </div>
            <span v-else class="text-gray-400">帖子已删除</span>
          </a-descriptions-item>
          <a-descriptions-item v-if="currentComment.to_user" label="回复用户">
            <div v-if="currentComment.to_user">
              {{ currentComment.to_user.nickname || currentComment.to_user.username }}
              <span class="text-gray-500">(ID: {{ currentComment.to_user.id }})</span>
            </div>
          </a-descriptions-item>
          <a-descriptions-item label="创建时间">
            {{ dayjs.unix(currentComment.created_at).format('YYYY-MM-DD HH:mm:ss') }}
          </a-descriptions-item>
          <a-descriptions-item label="更新时间">
            {{ dayjs.unix(currentComment.updated_at || currentComment.created_at).format('YYYY-MM-DD HH:mm:ss') }}
          </a-descriptions-item>
        </a-descriptions>
      </div>
    </a-modal>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { message, Modal } from 'ant-design-vue'
import dayjs from 'dayjs'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import { baseAPI } from '@/api/api.js'
import { getImageUrl } from '@/utils/utils'
import ContentModeration from '@/components/ContentModeration.vue'

const dataListRef = ref()
const selectedRowKeys = ref([])
const detailModalVisible = ref(false)
const currentComment = ref(null)

const searchFields = [
  {
    label: '评论内容',
    prop: 'content',
    type: 'input',
    placeholder: '请输入评论内容'
  },
  {
    label: '评论用户ID',
    prop: 'user_id',
    type: 'input',
    placeholder: '请输入用户ID'
  },
  {
    label: '帖子ID',
    prop: 'post_id',
    type: 'input',
    placeholder: '请输入帖子ID'
  },
  {
    label: '创建时间',
    prop: 'created_at',
    type: 'daterange'
  }
]

const hasSelected = computed(() => selectedRowKeys.value.length > 0)

const rowSelection = {
  selectedRowKeys,
  onChange: (keys) => {
    selectedRowKeys.value = keys
  }
}

const columns = [
  { title: '审核状态', dataIndex: 'moderation_status', width: 150, slot: true },
  {
    title: '用户',
    dataIndex: 'user',
    width: 180,
    slot: true
  },
  {
    title: '评论内容',
    dataIndex: 'content'
  },
  {
    title: '帖子',
    dataIndex: 'post',
    width: 240,
    slot: true
  },
  {
    title: '点赞数',
    dataIndex: 'like_count',
    width: 100
  },
  {
    title: '回复数',
    dataIndex: 'reply_count',
    width: 100
  },
  {
    title: '创建时间',
    dataIndex: 'created_at',
    width: 180
  },
  {
    title: '操作',
    key: 'action',
    width: 200,
    type: 'action',
    options: [
      { title: '查看', key: 'view' }
    ]
  }
]

function handleSearch(params) {
  dataListRef.value.search({ queryForm: params })
}

function handleReset() {
  dataListRef.value.reset()
}

function onAction(action, record) {
  if (action.key === 'view') {
    currentComment.value = record
    detailModalVisible.value = true
  }
}

function handleBatchDelete() {
  if (selectedRowKeys.value.length === 0) {
    message.warning('请选择要删除的评论')
    return
  }

  Modal.confirm({
    title: '确认批量删除',
    content: `确定要删除选中的 ${selectedRowKeys.value.length} 条评论吗？`,
    onOk() {
      return baseAPI.post('comment/batchDeleteComments', { ids: selectedRowKeys.value })
        .then(() => {
          message.success('批量删除成功')
          selectedRowKeys.value = []
          dataListRef.value.refreshData()
        })
        .catch(() => {
          message.error('批量删除失败')
        })
    }
  })
}
</script>

<style scoped>
.reply-container {
  padding: 20px;
}

.table-operations {
  display: flex;
  align-items: center;
}

.user-cell {
  display: flex;
  align-items: center;
}

.content-cell {
  max-width: 220px;
  word-break: break-all;
}

.text-gray-500 {
  color: #6b7280;
}

.text-gray-400 {
  color: #9ca3af;
}

.whitespace-pre-wrap {
  white-space: pre-wrap;
}
</style>
