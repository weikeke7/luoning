<template>
  <div class="logs-container">
    <div class="mb10">
      <a-row :gutter="16">
        <a-col :span="6">
          <a-card class="animate-on-enter">
            <a-statistic title="总请求数" :value="statistics.total_requests" :value-style="{ color: '#1890ff' }" />
          </a-card>
        </a-col>
        <a-col :span="6">
          <a-card class="animate-on-enter animate-delay-1">
            <a-statistic title="成功请求" :value="statistics.success_requests" :value-style="{ color: '#52c41a' }" />
          </a-card>
        </a-col>
        <a-col :span="6">
          <a-card class="animate-on-enter animate-delay-2">
            <a-statistic title="失败请求" :value="statistics.failed_requests" :value-style="{ color: '#ff4d4f' }" />
          </a-card>
        </a-col>
        <a-col :span="6">
          <a-card class="animate-on-enter animate-delay-3">
            <a-statistic title="成功率" :value="statistics.success_rate" suffix="%" :value-style="{ color: '#722ed1' }" />
          </a-card>
        </a-col>
      </a-row>
    </div>

    <div class="mb10 animate-on-enter animate-delay-4">
      <SearchForm :searchFields="searchFields" :maxFirstRowItems="4" @search="handleSearch" @reset="handleReset" />
    </div>

    <div class="mb10 animate-on-enter animate-delay-5">
      <a-space>
        <a-button type="primary" danger @click="showClearModal">
          <DeleteOutlined /> 清理日志
        </a-button>
        <a-button @click="refreshData">
          <ReloadOutlined /> 刷新
        </a-button>
      </a-space>
    </div>

    <div class="card-wrap animate-on-enter animate-delay-6">
      <DataList ref="DataListRef" api="operationLog/getListByPage" :columns="tableColumns">
        <template #user="{ record }">
          <div v-if="record.user" style="display: flex; align-items: center;">
            <a-avatar :src="getImageUrl(record.user.avatar)"></a-avatar>
            <div style="margin-left: 5px;">{{ record.user.nickname }}</div>
          </div>
          <div v-else-if="record.admin" style="display: flex; align-items: center;">
            <a-avatar>{{ record.admin.real_name?.charAt(0) || 'A' }}</a-avatar>
            <div style="margin-left: 5px;">{{ record.admin.real_name || record.admin.username }}</div>
          </div>
          <div v-else>访客</div>
        </template>

        <template #is_success="{ record }">
          <a-tag :color="record.is_success ? 'success' : 'error'">
            {{ record.is_success ? '成功' : '失败' }}
          </a-tag>
        </template>

        <template #duration="{ record }">
          <span :class="{ 'slow-request': record.duration > 1000 }">
            {{ record.duration }}ms
          </span>
        </template>

        <template #action="{ record }">
          <a-button type="link" size="small" @click="showDetail(record)">
            <EyeOutlined /> 详情
          </a-button>
        </template>
      </DataList>
    </div>

    <a-modal v-model:open="detailVisible" title="日志详情" width="800px" :footer="null">
      <div v-if="currentLog" class="log-detail">
        <a-descriptions :column="2" bordered>
          <a-descriptions-item label="用户">
            {{ currentLog.user ? currentLog.user.nickname : (currentLog.admin ? (currentLog.admin.real_name || currentLog.admin.username) : '访客') }}
          </a-descriptions-item>
          <a-descriptions-item label="请求 URI">{{ currentLog.uri }}</a-descriptions-item>
          <a-descriptions-item label="状态">
            <a-tag :color="currentLog.is_success ? 'success' : 'error'">
              {{ currentLog.is_success ? '成功' : '失败' }}
            </a-tag>
          </a-descriptions-item>
          <a-descriptions-item label="响应时间">{{ currentLog.duration }}ms</a-descriptions-item>
          <a-descriptions-item label="IP 地址">{{ currentLog.ip }}</a-descriptions-item>
          <a-descriptions-item label="操作时间">{{ currentLog.created_at }}</a-descriptions-item>
        </a-descriptions>

        <div v-if="currentLog.request_data && Object.keys(currentLog.request_data).length > 0" class="request-data">
          <h4>请求参数</h4>
          <pre>{{ JSON.stringify(currentLog.request_data, null, 2) }}</pre>
        </div>

        <div v-if="currentLog.user_agent" class="user-agent">
          <h4>用户代理</h4>
          <p>{{ currentLog.user_agent }}</p>
        </div>
      </div>
    </a-modal>

    <a-modal v-model:open="clearVisible" title="清理日志" :confirm-loading="clearLoading" @ok="handleClearLogs">
      <a-radio-group v-model:value="clearType" style="margin-bottom: 16px">
        <a-radio :value="'days'">按天数清理</a-radio>
        <a-radio :value="'all'">清理全部</a-radio>
      </a-radio-group>

      <template v-if="clearType === 'days'">
        <p>请选择要清理多少天前的日志：</p>
        <a-input-number v-model:value="clearDays" :min="1" :max="365" style="width: 200px" /> 天
      </template>

      <template v-else>
        <p>将清理所有日志记录。</p>
      </template>

      <p style="margin-top: 16px; color: #ff4d4f;">
        <ExclamationCircleOutlined /> 此操作不可恢复，请谨慎操作。
      </p>
    </a-modal>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { message } from 'ant-design-vue'
import {
  DeleteOutlined,
  ExclamationCircleOutlined,
  EyeOutlined,
  ReloadOutlined
} from '@ant-design/icons-vue'
import { baseAPI } from '@/api/api.js'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import { getImageUrl } from '@/utils/utils'

const DataListRef = ref()
const statistics = ref({
  total_requests: 0,
  success_requests: 0,
  failed_requests: 0,
  success_rate: 0
})

const searchFields = [
  {
    label: '请求状态',
    prop: 'is_success',
    type: 'select',
    placeholder: '请选择状态',
    options: [
      { value: 1, label: '成功' },
      { value: 0, label: '失败' }
    ]
  },
  {
    label: '访问类型',
    prop: 'user_type',
    type: 'select',
    placeholder: '请选择访问类型',
    options: [
      { value: 'admin', label: '管理员' },
      { value: 'user', label: '用户' },
      { value: 'guest', label: '访客' }
    ]
  },
  {
    label: '请求方法',
    prop: 'method',
    type: 'select',
    placeholder: '请选择请求方法',
    options: [
      { value: 'GET', label: 'GET' },
      { value: 'POST', label: 'POST' },
      { value: 'PUT', label: 'PUT' },
      { value: 'DELETE', label: 'DELETE' }
    ]
  },
  {
    label: 'IP 地址',
    prop: 'ip',
    type: 'input',
    placeholder: '请输入 IP 地址'
  },
  {
    label: '请求 URI',
    prop: 'uri',
    type: 'input',
    placeholder: '请输入请求 URI'
  },
  {
    label: '访问时间',
    prop: 'created_at',
    type: 'daterange'
  }
]

const detailVisible = ref(false)
const currentLog = ref(null)

const clearVisible = ref(false)
const clearLoading = ref(false)
const clearDays = ref(30)
const clearType = ref('days')

const tableColumns = [
  {
    title: '用户',
    dataIndex: 'user',
    slot: true
  },
  {
    title: '状态',
    dataIndex: 'is_success',
    slot: true,
    align: 'center'
  },
  {
    title: '响应时间',
    dataIndex: 'duration',
    slot: true
  },
  {
    title: 'IP 地址',
    dataIndex: 'ip'
  },
  {
    title: '访问时间',
    dataIndex: 'created_at'
  },
  {
    title: '操作',
    dataIndex: 'action',
    slot: true,
    align: 'center'
  }
]

onMounted(() => {
  fetchStatistics()
})

function handleSearch(params) {
  DataListRef.value.search({ queryForm: params })
}

function handleReset() {
  DataListRef.value.reset()
}

function fetchStatistics() {
  baseAPI.get('operationLog/getStatistics', { days: 7 })
    .then((response) => {
      if (response.code === 200) {
        statistics.value = response.result
      }
    })
    .catch((error) => {
      console.error('获取统计数据失败:', error)
    })
}

function showDetail(record) {
  baseAPI.get('operationLog/getLogDetail', { id: record.id })
    .then((response) => {
      if (response.code === 200) {
        currentLog.value = response.result
        detailVisible.value = true
      }
    })
    .catch(() => {
      message.error('获取日志详情失败')
    })
}

function showClearModal() {
  clearVisible.value = true
}

function handleClearLogs() {
  clearLoading.value = true
  const params = clearType.value === 'all' ? { all: true } : { days: clearDays.value }
  baseAPI.post('operationLog/clearLogs', params)
    .then((response) => {
      if (response.code === 200) {
        message.success(response.message)
        clearVisible.value = false
        refreshData()
      }
    })
    .catch(() => {
      message.error('清理日志失败')
    })
    .finally(() => {
      clearLoading.value = false
    })
}

function refreshData() {
  DataListRef.value.refreshData()
  fetchStatistics()
}
</script>

<style lang="less" scoped>
.logs-container {
  padding: 24px;

  .log-detail {
    .request-data {
      margin-top: 16px;

      h4 {
        margin-bottom: 8px;
        color: #1890ff;
      }

      pre {
        background: #f5f5f5;
        padding: 12px;
        border-radius: 4px;
        max-height: 200px;
        overflow-y: auto;
      }
    }

    .user-agent {
      margin-top: 16px;

      h4 {
        margin-bottom: 8px;
        color: #1890ff;
      }

      p {
        background: #f5f5f5;
        padding: 8px;
        border-radius: 4px;
        word-break: break-all;
      }
    }
  }

  .slow-request {
    color: #ff4d4f;
    font-weight: bold;
  }
}
</style>
