<template>
  <div class="secondhand-message-container">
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
        api="secondhandMessage/getListByPage"
        :columns="columns"
      >
        <template #item="{ record }">
          <div class="item-cell">
            <a-image
              v-if="record.item?.images && record.item.images.length"
              :src="getImageUrl(record.item.images[0])"
              :width="44"
              :height="44"
              :preview="false"
            />
            <span>{{ record.item?.title || '（闲置已删除）' }}</span>
          </div>
        </template>

        <template #fromUser="{ record }">
          {{ record.fromUser?.nickname || record.from_user_id }}
        </template>

        <template #toUser="{ record }">
          {{ record.toUser?.nickname || record.to_user_id }}
        </template>

        <template #content="{ record }">
          <div class="message-content">{{ record.content }}</div>
        </template>
        <template #moderation_status="{ record }"><ContentModeration type="secondhand_message" :id="record.id" :status="record.moderation_status" @done="dataListRef.refreshData()" /></template>

        <template #is_read="{ record }">
          <a-tag :color="record.is_read === 1 ? 'green' : 'orange'">
            {{ record.is_read === 1 ? '已读' : '未读' }}
          </a-tag>
        </template>

        <template #action="{ record }">
          <a-popconfirm title="确认删除这条留言？" @confirm="handleDelete(record)">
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
import ContentModeration from '@/components/ContentModeration.vue'

const dataListRef = ref()

const searchFields = [
  { label: '留言内容', prop: 'content', type: 'input', placeholder: '请输入留言关键字' },
  { label: '审核状态', prop: 'moderation_status', type: 'select', options: [{ label: '检测中', value: 0 }, { label: '已通过', value: 1 }, { label: '待人工', value: 2 }, { label: '已驳回', value: 3 }, { label: '检测异常', value: 4 }] },
  { label: '闲置ID', prop: 'item_id', type: 'input', placeholder: '请输入闲置ID' },
  { label: '发送用户ID', prop: 'from_user_id', type: 'input', placeholder: '请输入用户ID' },
  {
    label: '是否已读',
    prop: 'is_read',
    type: 'select',
    placeholder: '请选择',
    options: [
      { label: '未读', value: 0 },
      { label: '已读', value: 1 }
    ]
  },
  { label: '创建时间', prop: 'created_at', type: 'daterange' }
]

const columns = [
  { title: '审核状态', dataIndex: 'moderation_status', width: 150, slot: true },
  { title: '闲置信息', dataIndex: 'item', width: 240, slot: true },
  { title: '发送者', dataIndex: 'fromUser', width: 130, slot: true },
  { title: '接收者', dataIndex: 'toUser', width: 130, slot: true },
  { title: '留言内容', dataIndex: 'content', width: 320, slot: true },
  { title: '是否已读', dataIndex: 'is_read', width: 100, slot: true },
  { title: '时间', dataIndex: 'created_at', width: 170 },
  { title: '操作', dataIndex: 'action', width: 100, slot: true, fixed: 'right' }
]

function handleSearch(params) {
  dataListRef.value.search({ queryForm: params })
}

function handleReset() {
  dataListRef.value.reset()
}

function handleDelete(record) {
  baseAPI.post('secondhandMessage/deleteMessage', { id: record.id })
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
.secondhand-message-container {
  padding: 24px;
}

.item-cell {
  display: flex;
  align-items: center;
  gap: 8px;
}

.message-content {
  white-space: pre-wrap;
  word-break: break-word;
}
</style>
