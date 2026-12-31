<template>
  <div class="secondhand-item-container">
    <div class="mb10">
      <SearchForm
        :searchFields="searchFields"
        :maxFirstRowItems="4"
        @search="handleSearch"
        @reset="handleReset"
      />
    </div>

    <div class="mb10 table-operations">
      <a-button type="primary" danger :disabled="selectedRowKeys.length === 0" @click="handleBatchDelete">
        <DeleteOutlined /> 批量删除
      </a-button>
      <span v-if="selectedRowKeys.length > 0" class="selected-tip">
        已选择 {{ selectedRowKeys.length }} 项
      </span>
    </div>

    <div class="card-wrap">
      <DataList
        ref="dataListRef"
        api="secondhandItem/getListByPage"
        :columns="columns"
        :rowSelection="rowSelection"
      >
        <template #title="{ record }">
          <div class="item-title-cell">
            <a-image
              v-if="record.images && record.images.length"
              :src="getImageUrl(record.images[0])"
              :width="56"
              :height="56"
              :preview="false"
            />
            <div v-else class="no-image">无图</div>
            <span class="title-text">{{ record.title }}</span>
          </div>
        </template>

        <template #price="{ record }">
          <span class="price-text">¥{{ record.price_yuan }}</span>
        </template>

        <template #category="{ record }">
          {{ record.category?.name || '—' }}
        </template>

        <template #condition_level="{ record }">
          {{ conditionMap[record.condition_level] || '—' }}
        </template>

        <template #trade_mode="{ record }">
          {{ tradeModeMap[record.trade_mode] || '—' }}
        </template>

        <template #user="{ record }">
          <div class="user-cell">
            <a-avatar :src="getImageUrl(record.user?.avatar)" size="small">
              {{ record.user?.nickname?.slice(0, 1) || '?' }}
            </a-avatar>
            <span>{{ record.user?.nickname || record.user_id }}</span>
          </div>
        </template>

        <template #status="{ record }">
          <a-tag :color="statusColorMap[record.status] || 'default'">
            {{ statusMap[record.status] || record.status }}
          </a-tag>
        </template>
        <template #moderation_status="{ record }"><ContentModeration type="secondhand" :id="record.id" :status="record.moderation_status" @done="dataListRef.refreshData()" /></template>

        <template #stats="{ record }">
          <span>{{ record.view_count ?? 0 }} / {{ record.favorite_count ?? 0 }} / {{ record.message_count ?? 0 }}</span>
        </template>

        <template #action="{ record }">
          <a-space>
            <a-button type="link" size="small" @click="openDetail(record)">
              详情
            </a-button>
            <a-button v-if="record.status === 10 || record.status === 20" type="link" size="small" @click="handleOffShelf(record)">
              下架
            </a-button>
            <a-popconfirm title="确认删除这条闲置信息？关联的收藏与留言会一并删除。" @confirm="handleDelete(record)">
              <a-button type="link" size="small" danger>
                删除
              </a-button>
            </a-popconfirm>
          </a-space>
        </template>
      </DataList>
    </div>

    <!-- 详情 -->
    <a-modal v-model:open="detailVisible" title="闲置详情" width="780px" :footer="null">
      <div v-if="detail" class="detail-wrap">
        <div class="detail-images">
          <a-image
            v-for="(image, index) in detail.images || []"
            :key="index"
            :src="getImageUrl(image)"
            :width="108"
            :height="108"
          />
        </div>
        <a-descriptions bordered :column="2" size="small" style="margin-top: 16px">
          <a-descriptions-item label="标题" :span="2">{{ detail.title }}</a-descriptions-item>
          <a-descriptions-item label="状态">
            <a-tag :color="statusColorMap[detail.status] || 'default'">
              {{ statusMap[detail.status] || detail.status }}
            </a-tag>
          </a-descriptions-item>
          <a-descriptions-item label="价格">¥{{ detail.price_yuan }}</a-descriptions-item>
          <a-descriptions-item label="分类">{{ detail.category?.name || '—' }}</a-descriptions-item>
          <a-descriptions-item label="成色">{{ conditionMap[detail.condition_level] || '—' }}</a-descriptions-item>
          <a-descriptions-item label="交易方式">{{ tradeModeMap[detail.trade_mode] || '—' }}</a-descriptions-item>
          <a-descriptions-item label="地区">{{ detail.region_text || '—' }}</a-descriptions-item>
          <a-descriptions-item label="联系方式">{{ detail.contact || '—' }}</a-descriptions-item>
          <a-descriptions-item label="发布者">
            {{ detail.user?.nickname || '—' }}（{{ detail.user_id }}）
          </a-descriptions-item>
          <a-descriptions-item label="发布时间">
            {{ detail.created_at ? dayjs.unix(detail.created_at).format('YYYY-MM-DD HH:mm:ss') : '—' }}
          </a-descriptions-item>
          <a-descriptions-item label="浏览 / 收藏 / 留言" :span="2">
            {{ detail.view_count ?? 0 }} / {{ detail.favorite_count ?? 0 }} / {{ detail.message_count ?? 0 }}
          </a-descriptions-item>
          <a-descriptions-item v-if="detail.reject_reason" label="驳回原因" :span="2">
            {{ detail.reject_reason }}
          </a-descriptions-item>
          <a-descriptions-item label="描述" :span="2">
            <div class="detail-content">{{ detail.content }}</div>
          </a-descriptions-item>
        </a-descriptions>
      </div>
    </a-modal>

    <!-- 审核 -->
    <a-modal
      v-model:open="auditVisible"
      title="审核闲置"
      width="560px"
      :confirm-loading="auditLoading"
      @ok="submitAudit"
    >
      <a-form layout="vertical">
        <a-form-item label="闲置标题">
          <div>{{ auditForm.title }}</div>
        </a-form-item>
        <a-form-item label="审核结果">
          <a-radio-group v-model:value="auditForm.status">
            <a-radio :value="20">审核通过</a-radio>
            <a-radio :value="60">驳回</a-radio>
          </a-radio-group>
        </a-form-item>
        <a-form-item v-if="auditForm.status === 60" label="驳回原因" required>
          <a-textarea
            v-model:value="auditForm.reject_reason"
            :maxlength="200"
            show-count
            :rows="4"
            placeholder="请填写驳回原因，发布者会在系统消息中看到"
          />
        </a-form-item>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { message } from 'ant-design-vue'
import { DeleteOutlined } from '@ant-design/icons-vue'
import dayjs from 'dayjs'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import { baseAPI } from '@/api/api.js'
import { getImageUrl } from '@/utils/utils'
import ContentModeration from '@/components/ContentModeration.vue'

const dataListRef = ref()
const selectedRowKeys = ref([])

const statusMap = {
  10: '待审核',
  20: '在售',
  30: '交易中',
  40: '已售出',
  50: '已下架',
  60: '已驳回'
}
const statusColorMap = {
  10: 'orange',
  20: 'green',
  30: 'blue',
  40: 'purple',
  50: 'default',
  60: 'red'
}
const conditionMap = {
  1: '全新',
  2: '几乎全新',
  3: '轻微使用',
  4: '明显使用'
}
const tradeModeMap = {
  1: '面交',
  2: '邮寄',
  3: '面交/邮寄'
}

const statusOptions = Object.entries(statusMap).map(([value, label]) => ({
  label,
  value: Number(value)
}))
const conditionOptions = Object.entries(conditionMap).map(([value, label]) => ({
  label,
  value: Number(value)
}))
const tradeModeOptions = Object.entries(tradeModeMap).map(([value, label]) => ({
  label,
  value: Number(value)
}))

const categoryOptions = ref([])

const searchFields = computed(() => [
  { label: '审核状态', prop: 'moderation_status', type: 'select', options: [{ label: '检测中', value: 0 }, { label: '已通过', value: 1 }, { label: '待人工', value: 2 }, { label: '已驳回', value: 3 }, { label: '检测异常', value: 4 }] },
  { label: '标题', prop: 'title', type: 'input', placeholder: '请输入标题关键字' },
  { label: '分类', prop: 'category_id', type: 'select', options: categoryOptions },
  { label: '状态', prop: 'status', type: 'select', options: statusOptions },
  { label: '成色', prop: 'condition_level', type: 'select', options: conditionOptions },
  { label: '交易方式', prop: 'trade_mode', type: 'select', options: tradeModeOptions },
  { label: '卖家用户ID', prop: 'user_id', type: 'input', placeholder: '请输入用户ID' },
  { label: '创建时间', prop: 'created_at', type: 'daterange' }
])

const columns = [
  { title: '审核状态', dataIndex: 'moderation_status', width: 150, slot: true },
  { title: '闲置信息', dataIndex: 'title', width: 280, slot: true },
  { title: '价格', dataIndex: 'price', width: 110, slot: true },
  { title: '分类', dataIndex: 'category', width: 120, slot: true },
  { title: '成色', dataIndex: 'condition_level', width: 110, slot: true },
  { title: '交易方式', dataIndex: 'trade_mode', width: 110, slot: true },
  { title: '卖家', dataIndex: 'user', width: 160, slot: true },
  { title: '状态', dataIndex: 'status', width: 100, slot: true },
  { title: '浏览/收藏/留言', dataIndex: 'stats', width: 140, slot: true },
  { title: '发布时间', dataIndex: 'created_at', width: 170 },
  { title: '操作', dataIndex: 'action', width: 230, slot: true, fixed: 'right' }
]

const rowSelection = {
  selectedRowKeys,
  onChange: (keys) => {
    selectedRowKeys.value = keys
  }
}

const detailVisible = ref(false)
const detail = ref(null)
const auditVisible = ref(false)
const auditLoading = ref(false)
const auditForm = reactive({
  id: '',
  title: '',
  status: 20,
  reject_reason: ''
})

onMounted(() => {
  loadCategoryOptions()
})

function loadCategoryOptions() {
  baseAPI.get('secondhandCategory/getCategoryOptions').then((res) => {
    if (res.code === 200) {
      categoryOptions.value = (res.result || []).map((item) => ({
        label: item.label,
        value: item.value
      }))
    }
  })
}

function handleSearch(params) {
  dataListRef.value.search({ queryForm: params })
}

function handleReset() {
  dataListRef.value.reset()
}

function openDetail(record) {
  baseAPI.get('secondhandItem/getItemDetail', { id: record.id })
    .then((res) => {
      if (res.code === 200) {
        detail.value = res.result
        detailVisible.value = true
      }
    })
    .catch((error) => {
      message.error(`获取详情失败：${error?.message || '请稍后重试'}`)
    })
}

function openAudit(record) {
  Object.assign(auditForm, {
    id: record.id,
    title: record.title,
    status: 20,
    reject_reason: ''
  })
  auditVisible.value = true
}

function submitAudit() {
  if (auditForm.status === 60 && !auditForm.reject_reason.trim()) {
    message.warning('请填写驳回原因')
    return
  }

  auditLoading.value = true
  baseAPI.post('secondhandItem/auditItem', {
    id: auditForm.id,
    status: auditForm.status,
    reject_reason: auditForm.status === 60 ? auditForm.reject_reason.trim() : ''
  })
    .then(() => {
      message.success(auditForm.status === 20 ? '审核通过' : '已驳回')
      auditVisible.value = false
      dataListRef.value.refreshData()
    })
    .catch((error) => {
      message.error(`审核失败：${error?.message || '请稍后重试'}`)
    })
    .finally(() => {
      auditLoading.value = false
    })
}

function handleOffShelf(record) {
  baseAPI.post('secondhandItem/offShelf', { id: record.id })
    .then(() => {
      message.success('已下架')
      dataListRef.value.refreshData()
    })
    .catch((error) => {
      message.error(`下架失败：${error?.message || '请稍后重试'}`)
    })
}

function handleDelete(record) {
  baseAPI.post('secondhandItem/deleteItem', { id: record.id })
    .then(() => {
      message.success('删除成功')
      dataListRef.value.refreshData()
    })
    .catch((error) => {
      message.error(`删除失败：${error?.message || '请稍后重试'}`)
    })
}

function handleBatchDelete() {
  if (selectedRowKeys.value.length === 0) {
    return
  }
  const ids = [...selectedRowKeys.value]
  baseAPI.post('secondhandItem/batchDeleteItems', { ids })
    .then(() => {
      message.success('批量删除成功')
      selectedRowKeys.value = []
      dataListRef.value.refreshData()
    })
    .catch((error) => {
      message.error(`批量删除失败：${error?.message || '请稍后重试'}`)
    })
}
</script>

<style scoped>
.secondhand-item-container {
  padding: 24px;
}

.table-operations {
  display: flex;
  align-items: center;
  gap: 8px;
}

.selected-tip {
  color: #666;
}

.item-title-cell {
  display: flex;
  align-items: center;
  gap: 10px;
}

.no-image {
  width: 56px;
  height: 56px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #f5f5f5;
  color: #999;
  font-size: 12px;
  border-radius: 4px;
}

.title-text {
  font-weight: 500;
}

.price-text {
  color: #f5222d;
  font-weight: 500;
}

.user-cell {
  display: flex;
  align-items: center;
  gap: 8px;
}

.detail-images {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}

.detail-content {
  white-space: pre-wrap;
  word-break: break-word;
}
</style>
