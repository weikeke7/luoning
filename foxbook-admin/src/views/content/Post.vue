<template>
  <div class="posts-container">
    <div class="mb10">
      <SearchForm :searchFields="searchFields" :maxFirstRowItems="4" @search="handleSearch" @reset="handleReset" />
    </div>

    <div class="mb10 table-operations">
      <a-button type="primary" danger :disabled="!hasSelected" @click="handleBatchDelete">
        <DeleteOutlined /> 批量删除
      </a-button>
      <span v-if="hasSelected" class="selected-count">已选择 {{ selectedRowKeys.length }} 项</span>
    </div>

    <div class="card-wrap">
      <DataList
        ref="dataListRef"
        api="post/getListByPage"
        deleteApi="post/deletePost"
        :columns="columns"
        :rowSelection="rowSelection"
         @action="handleAction"
       >
         <template #moderation_status="{ record }"><ContentModeration type="post" :id="record.id" :status="record.moderation_status" @done="dataListRef.refreshData()" /></template>
        <template #status="{ record }">
          <a-tag :color="record.status === 1 ? 'green' : 'red'">{{ record.status === 1 ? '上架' : '下架' }}</a-tag>
        </template>
        <template #content="{ record }">
          <div class="post-content-wrapper">
            <div class="post-text">{{ getSummary(record.content) }}</div>
            <div v-if="record.media && record.media.length > 0" class="media-tip">
              含 {{ record.media.length }} 个媒体文件
            </div>
            <div v-if="record.poll" class="poll-tip">含投票：{{ record.poll.question }}</div>
          </div>
        </template>

        <template #user="{ record }">
          <div class="user-info">
            <a-avatar :src="getImageUrl(record.user?.avatar)" size="small">
              {{ record.user?.nickname?.charAt(0) }}
            </a-avatar>
            <div class="user-details">
              <div>{{ record.user?.nickname || '未知用户' }}</div>
              <div class="user-tags">
                <a-tag v-for="tag in record.user?.auth_tags || []" :key="tag.id" :color="tag.color || 'blue'">
                  {{ tag.name }}
                </a-tag>
              </div>
            </div>
          </div>
        </template>

        <template #is_top="{ record }">
          <a-switch
            :checked="record.is_top === 1"
            :loading="topLoadingMap[record.id] === true"
            :disabled="record.status !== 1"
            checked-children="已置顶"
            un-checked-children="未置顶"
            @change="(checked) => toggleTop(record, checked)"
          />
        </template>

        <template #created_at="{ record }">
          <div>{{ dayjs.unix(record.created_at).format('YYYY-MM-DD HH:mm:ss') }}</div>
        </template>
      </DataList>
    </div>

    <a-modal v-model:open="detailModalVisible" title="帖子详情" width="860px" :footer="null">
      <div v-if="currentPost" class="post-detail">
        <a-descriptions :column="2" bordered>
          <a-descriptions-item label="标题" :span="2">{{ currentPost.title || '-' }}</a-descriptions-item>
          <a-descriptions-item label="置顶状态">
            {{ currentPost.is_top === 1 ? '已置顶' : '未置顶' }}
          </a-descriptions-item>
          <a-descriptions-item label="上架状态">
            {{ currentPost.status === 1 ? '上架' : '下架' }}
          </a-descriptions-item>
          <a-descriptions-item label="作者">
            {{ currentPost.user?.nickname || '未知用户' }}
          </a-descriptions-item>
          <a-descriptions-item label="浏览数">{{ currentPost.view_count || 0 }}</a-descriptions-item>
          <a-descriptions-item label="点赞数">{{ currentPost.like_count || 0 }}</a-descriptions-item>
          <a-descriptions-item label="收藏数">{{ currentPost.favorite_count || 0 }}</a-descriptions-item>
          <a-descriptions-item label="评论数">{{ currentPost.comment_count || 0 }}</a-descriptions-item>
          <a-descriptions-item label="创建时间">
            {{ dayjs.unix(currentPost.created_at).format('YYYY-MM-DD HH:mm:ss') }}
          </a-descriptions-item>
          <a-descriptions-item label="更新时间">
            {{ dayjs.unix(currentPost.updated_at).format('YYYY-MM-DD HH:mm:ss') }}
          </a-descriptions-item>
          <a-descriptions-item label="内容" :span="2">
            <div class="post-content-detail">{{ currentPost.content || '-' }}</div>
          </a-descriptions-item>
        </a-descriptions>

        <section v-if="currentPost.poll" class="poll-detail">
          <div class="poll-head">
            <div>
              <a-tag color="blue">投票</a-tag>
              <strong>{{ currentPost.poll.question }}</strong>
            </div>
            <a-button
              v-if="currentPost.poll.status === 'active'"
              danger
              :loading="pollClosing"
              @click="closePoll"
            >
              关闭投票
            </a-button>
          </div>
          <div class="poll-meta">
            <span>{{ currentPost.poll.status_text }}</span>
            <span>{{ currentPost.poll.participant_count }} 人参与</span>
            <span>{{ currentPost.poll.selection_hint }}</span>
          </div>
          <div class="poll-options">
            <div v-for="option in currentPost.poll.options" :key="option.id" class="poll-option">
              <a-image v-if="option.image" :src="getImageUrl(option.image)" :width="72" :height="72" />
              <div class="poll-option-main">
                <div class="poll-option-line">
                  <strong>{{ option.content }}</strong>
                  <span>{{ option.vote_count || 0 }} 票 · {{ option.percentage || 0 }}%</span>
                </div>
                <a-progress :percent="Number(option.percentage || 0)" :show-info="false" />
              </div>
            </div>
          </div>
        </section>
      </div>
    </a-modal>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { message, Modal } from 'ant-design-vue'
import { DeleteOutlined } from '@ant-design/icons-vue'
import dayjs from 'dayjs'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import { baseAPI } from '@/api/api.js'
import { getImageUrl } from '@/utils/utils'
import ContentModeration from '@/components/ContentModeration.vue'

const dataListRef = ref()
const selectedRowKeys = ref([])
const detailModalVisible = ref(false)
const currentPost = ref(null)
const topLoadingMap = ref({})
const pollClosing = ref(false)

const searchFields = [
  {
    label: '帖子标题',
    prop: 'title',
    type: 'input',
    placeholder: '请输入帖子标题'
  },
  {
    label: '帖子内容',
    prop: 'content',
    type: 'input',
    placeholder: '请输入帖子内容关键词'
  },
  {
    label: '审核状态',
    prop: 'moderation_status',
    type: 'select',
    placeholder: '请选择审核状态',
    options: [
      { label: '检测中', value: 0 },
      { label: '已通过', value: 1 },
      { label: '待人工复核', value: 2 },
      { label: '已驳回', value: 3 },
      { label: '检测异常', value: 4 }
    ]
  },
  {
    label: '上架状态',
    prop: 'status',
    type: 'select',
    placeholder: '请选择上架状态',
    options: [
      { label: '上架', value: 1 },
      { label: '下架', value: 0 }
    ]
  },
  {
    label: '作者ID',
    prop: 'user_id',
    type: 'input',
    placeholder: '请输入作者ID'
  },
  {
    label: '置顶状态',
    prop: 'is_top',
    type: 'select',
    placeholder: '请选择置顶状态',
    options: [
      { label: '已置顶', value: 1 },
      { label: '未置顶', value: 0 }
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
  { title: '审核状态', dataIndex: 'moderation_status', width: 150, slot: true },
  { title: '上架状态', dataIndex: 'status', width: 100, slot: true },
  {
    title: '内容',
    dataIndex: 'content',
    width: 260,
    slot: true
  },
  {
    title: '置顶',
    dataIndex: 'is_top',
    width: 140,
    slot: true
  },
  {
    title: '作者',
    dataIndex: 'user',
    width: 220,
    slot: true
  },
  {
    title: '创建时间',
    dataIndex: 'created_at',
    width: 180,
    slot: true
  },
  {
    title: '操作',
    key: 'action',
    type: 'action',
    width: 220,
    options: [
      { title: '查看', key: 'view' },
      { title: '上架/下架', key: 'toggleStatus' },
      { title: '删除', key: 'delete', type: 'delete' }
    ]
  }
]

const rowSelection = {
  selectedRowKeys,
  onChange: (keys) => {
    selectedRowKeys.value = keys
  }
}

const hasSelected = computed(() => selectedRowKeys.value.length > 0)

function handleSearch(params) {
  dataListRef.value.search({ queryForm: params })
}

function handleReset() {
  dataListRef.value.reset()
}

function handleAction(action, record) {
  if (action.key === 'view') {
    viewDetail(record)
  } else if (action.key === 'toggleStatus') {
    toggleStatus(record)
  }
}

function toggleStatus(record) {
  const targetStatus = record.status === 1 ? 0 : 1
  const actionText = targetStatus === 1 ? '上架' : '下架'
  Modal.confirm({
    title: `确认${actionText}`,
    content: targetStatus === 0
      ? '下架后帖子将从用户端隐藏，内容不会被删除，之后可以重新上架。'
      : '上架后，审核通过的帖子会重新在用户端展示。',
    onOk() {
      return baseAPI.post('post/setStatus', { id: record.id, status: targetStatus }).then((res) => {
        if (res.code === 200) {
          message.success(res.message || `${actionText}成功`)
          dataListRef.value.refreshData()
        } else {
          message.error(res.message || `${actionText}失败`)
        }
      })
    }
  })
}

function viewDetail(record) {
  baseAPI.get('post/getPostDetail', { id: record.id }).then((response) => {
    if (response.code === 200) {
      currentPost.value = response.result
      detailModalVisible.value = true
    } else {
      message.error(response.message || '获取详情失败')
    }
  })
}

function toggleTop(record, checked) {
  topLoadingMap.value = {
    ...topLoadingMap.value,
    [record.id]: true
  }

  baseAPI.post('post/setTop', {
    id: record.id,
    is_top: checked ? 1 : 0
  }).then((res) => {
    if (res.code === 200) {
      message.success(res.message || '操作成功')
      dataListRef.value.refreshData()
    } else {
      message.error(res.message || '操作失败')
    }
  }).finally(() => {
    topLoadingMap.value = {
      ...topLoadingMap.value,
      [record.id]: false
    }
  })
}

function handleBatchDelete() {
  if (selectedRowKeys.value.length === 0) {
    message.warning('请选择要删除的帖子')
    return
  }

  Modal.confirm({
    title: '确认删除',
    content: `确定要删除选中的 ${selectedRowKeys.value.length} 个帖子吗？`,
    onOk() {
      return baseAPI.post('post/batchDeletePosts', { ids: selectedRowKeys.value }).then((res) => {
        if (res.code === 200) {
          message.success('批量删除成功')
          selectedRowKeys.value = []
          dataListRef.value.refreshData()
        } else {
          message.error(res.message || '批量删除失败')
        }
      })
    }
  })
}

function closePoll() {
  if (!currentPost.value?.poll || pollClosing.value) {
    return
  }

  Modal.confirm({
    title: '确认关闭投票',
    content: '关闭后用户将不能继续投票，此操作不可恢复。',
    onOk() {
      pollClosing.value = true
      return baseAPI.post('poll/close', {
        poll_id: currentPost.value.poll.id
      }).then((res) => {
        if (res.code !== 200) {
          throw new Error(res.message || '关闭投票失败')
        }

        currentPost.value.poll = res.result
        message.success('投票已关闭')
        dataListRef.value.refreshData()
      }).catch((error) => {
        message.error(error.message || '关闭投票失败')
      }).finally(() => {
        pollClosing.value = false
      })
    }
  })
}

function getSummary(content) {
  if (!content) {
    return '无内容'
  }

  return content.length > 120 ? `${content.slice(0, 120)}...` : content
}
</script>

<style scoped>
.posts-container {
  padding: 24px;
}

.table-operations {
  display: flex;
  align-items: center;
  gap: 8px;
}

.selected-count {
  color: #666;
}

.post-content-wrapper {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.post-text {
  color: #666;
  white-space: pre-wrap;
  word-break: break-word;
}

.media-tip {
  color: #999;
  font-size: 12px;
}

.poll-tip {
  color: #1677ff;
  font-size: 12px;
}

.user-info {
  display: flex;
  align-items: flex-start;
  gap: 8px;
}

.user-details {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.user-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.post-content-detail {
  white-space: pre-wrap;
  word-break: break-word;
  line-height: 1.7;
  max-height: 320px;
  overflow-y: auto;
}

.poll-detail {
  margin-top: 20px;
  padding: 18px;
  border: 1px solid #e6eef8;
  border-radius: 12px;
  background: #f8fbff;
}

.poll-head,
.poll-head > div,
.poll-meta,
.poll-option,
.poll-option-line {
  display: flex;
  align-items: center;
}

.poll-head,
.poll-option-line {
  justify-content: space-between;
}

.poll-head > div,
.poll-meta {
  gap: 10px;
}

.poll-meta {
  flex-wrap: wrap;
  margin: 12px 0;
  color: #777;
  font-size: 13px;
}

.poll-options {
  display: grid;
  gap: 10px;
}

.poll-option {
  gap: 12px;
  padding: 10px;
  border-radius: 10px;
  background: #fff;
}

.poll-option-main {
  flex: 1;
  min-width: 0;
}
</style>
