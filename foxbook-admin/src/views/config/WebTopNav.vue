<template>
  <div class="web-top-nav-page">
    <div class="mb10">
      <SearchForm :searchFields="searchFields" :maxFirstRowItems="4" @search="handleSearch" @reset="handleReset" />
    </div>

    <div class="mb10">
      <div class="table-operations">
        <a-button type="primary" @click="addNav">
          <PlusOutlined /> 新增菜单
        </a-button>
        <a-button type="primary" danger :disabled="!hasSelected" @click="handleBatchDelete">
          <DeleteOutlined /> 批量删除
        </a-button>
        <span v-if="hasSelected">已选择 {{ selectedRowKeys.length }} 项</span>
      </div>
    </div>

    <div class="card-wrap">
      <a-alert
        class="mb16"
        message="这里配置的是 PC Web 顶部导航。导航标识可选，用来匹配前台页面高亮；例如首页用 home，话题用 discuss。"
        type="info"
        show-icon
      />

      <DataList
        ref="dataListRef"
        api="webTopNav/getListByPage"
        deleteApi="webTopNav/deleteNav"
        :columns="columns"
        :rowSelection="rowSelection"
        @action="onAction"
      >
        <template #title="{ record }">
          <div class="nav-title-cell">
            <strong>{{ record.title }}</strong>
            <span>{{ record.nav_key || '未设置高亮标识' }}</span>
          </div>
        </template>

        <template #url="{ record }">
          <a-typography-text copyable>{{ record.url }}</a-typography-text>
        </template>

        <template #target="{ record }">
          <a-tag :color="record.target === 2 ? 'orange' : 'blue'">
            {{ record.target === 2 ? '新窗口' : '当前窗口' }}
          </a-tag>
        </template>

        <template #status="{ record }">
          <a-tag :color="record.status === 1 ? 'green' : 'default'">
            {{ record.status === 1 ? '显示' : '隐藏' }}
          </a-tag>
        </template>
      </DataList>
    </div>

    <a-modal
      v-model:open="editModalVisible"
      :title="editForm.id ? '编辑顶部菜单' : '新增顶部菜单'"
      width="640px"
      :confirm-loading="saveLoading"
      @ok="handleSave"
    >
      <a-form ref="formRef" :model="editForm" :rules="rules" layout="vertical">
        <a-form-item label="菜单名称" name="title">
          <a-input v-model:value="editForm.title" placeholder="如：首页、产品、话题" />
        </a-form-item>

        <a-form-item label="跳转地址" name="url">
          <a-input v-model:value="editForm.url" placeholder="如：/、/discuss、https://example.com" />
        </a-form-item>

        <a-form-item label="导航标识" name="nav_key">
          <a-input v-model:value="editForm.nav_key" placeholder="可留空；用于前台高亮匹配，如 home、discuss" />
        </a-form-item>

        <a-row :gutter="16">
          <a-col :span="8">
            <a-form-item label="打开方式" name="target">
              <a-select v-model:value="editForm.target">
                <a-select-option :value="1">当前窗口</a-select-option>
                <a-select-option :value="2">新窗口</a-select-option>
              </a-select>
            </a-form-item>
          </a-col>
          <a-col :span="8">
            <a-form-item label="排序" name="sort">
              <a-input-number v-model:value="editForm.sort" :min="0" :max="9999" style="width: 100%;" />
            </a-form-item>
          </a-col>
          <a-col :span="8">
            <a-form-item label="状态" name="status">
              <a-select v-model:value="editForm.status">
                <a-select-option :value="1">显示</a-select-option>
                <a-select-option :value="0">隐藏</a-select-option>
              </a-select>
            </a-form-item>
          </a-col>
        </a-row>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { message, Modal } from 'ant-design-vue'
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons-vue'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import { baseAPI } from '@/api/api.js'

const dataListRef = ref()
const formRef = ref()
const selectedRowKeys = ref([])
const editModalVisible = ref(false)
const saveLoading = ref(false)

const editForm = reactive({
  id: null,
  title: '',
  url: '',
  nav_key: '',
  target: 1,
  sort: 0,
  status: 1
})

const rules = {
  title: [
    { required: true, message: '请输入菜单名称', trigger: 'blur' },
    { max: 12, message: '菜单名称不能超过 12 个字符', trigger: 'blur' }
  ],
  url: [
    { required: true, message: '请输入跳转地址', trigger: 'blur' },
    { max: 255, message: '跳转地址不能超过 255 个字符', trigger: 'blur' }
  ],
  nav_key: [
    { max: 50, message: '导航标识不能超过 50 个字符', trigger: 'blur' }
  ]
}

const searchFields = [
  {
    label: '菜单名称',
    prop: 'title',
    type: 'input',
    placeholder: '请输入菜单名称'
  },
  {
    label: '跳转地址',
    prop: 'url',
    type: 'input',
    placeholder: '请输入跳转地址'
  },
  {
    label: '状态',
    prop: 'status',
    type: 'select',
    placeholder: '请选择状态',
    options: [
      { label: '显示', value: 1 },
      { label: '隐藏', value: 0 }
    ]
  },
  {
    label: '创建时间',
    prop: 'created_at',
    type: 'daterange'
  }
]

const columns = [
  {
    title: '菜单',
    dataIndex: 'title',
    width: 180,
    slot: true
  },
  {
    title: '跳转地址',
    dataIndex: 'url',
    width: 260,
    slot: true
  },
  {
    title: '打开方式',
    dataIndex: 'target',
    width: 120,
    slot: true
  },
  {
    title: '排序',
    dataIndex: 'sort',
    width: 90
  },
  {
    title: '状态',
    dataIndex: 'status',
    width: 100,
    slot: true
  },
  {
    title: '更新时间',
    dataIndex: 'updated_at',
    width: 180
  },
  {
    title: '操作',
    key: 'action',
    width: 150,
    type: 'action',
    options: [
      { title: '编辑', key: 'edit' },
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

function onAction(item, record) {
  if (item.key === 'edit') {
    editNav(record)
  }
}

function handleSearch(params) {
  dataListRef.value.search({ queryForm: params })
}

function handleReset() {
  dataListRef.value.reset()
}

function resetEditForm() {
  Object.assign(editForm, {
    id: null,
    title: '',
    url: '',
    nav_key: '',
    target: 1,
    sort: 0,
    status: 1
  })
}

function addNav() {
  resetEditForm()
  editModalVisible.value = true
}

function editNav(record) {
  Object.assign(editForm, {
    id: record.id,
    title: record.title || '',
    url: record.url || '',
    nav_key: record.nav_key || '',
    target: Number(record.target || 1),
    sort: Number(record.sort || 0),
    status: Number(record.status ?? 1)
  })
  editModalVisible.value = true
}

function handleDelete(id) {
  return baseAPI.post('webTopNav/deleteNav', { id })
    .then(() => {
      message.success('删除成功')
      dataListRef.value.refreshData()
    })
    .catch((error) => {
      message.error(`删除失败：${error.message || '请稍后重试'}`)
    })
}

function handleBatchDelete() {
  if (!selectedRowKeys.value.length) {
    message.warning('请选择要删除的菜单')
    return
  }

  Modal.confirm({
    title: '确认删除',
    content: `确定要删除选中的 ${selectedRowKeys.value.length} 个菜单吗？`,
    onOk() {
      return baseAPI.post('webTopNav/batchDeleteNavs', { ids: selectedRowKeys.value })
        .then(() => {
          message.success('批量删除成功')
          selectedRowKeys.value = []
          dataListRef.value.refreshData()
        })
        .catch((error) => {
          message.error(`批量删除失败：${error.message || '请稍后重试'}`)
        })
    }
  })
}

function handleSave() {
  formRef.value.validate()
    .then(() => {
      saveLoading.value = true
      const api = editForm.id ? 'webTopNav/updateNav' : 'webTopNav/createNav'

      return baseAPI.post(api, editForm).then(() => {
        message.success(editForm.id ? '更新成功' : '创建成功')
        editModalVisible.value = false
        dataListRef.value.refreshData()
      })
    })
    .catch((error) => {
      if (error?.message) {
        message.error(`保存失败：${error.message}`)
      }
    })
    .finally(() => {
      saveLoading.value = false
    })
}
</script>

<style scoped>
.web-top-nav-page {
  padding: 24px;
}

.card-wrap {
  background: #fff;
  border-radius: 8px;
  padding: 24px;
}

.table-operations {
  display: flex;
  align-items: center;
  gap: 8px;
}

.mb10 {
  margin-bottom: 16px;
}

.mb16 {
  margin-bottom: 16px;
}

.nav-title-cell {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.nav-title-cell strong {
  color: #1677ff;
}

.nav-title-cell span {
  color: #999;
  font-size: 12px;
}
</style>
