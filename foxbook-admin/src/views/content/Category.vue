<template>
  <div class="categories-container">
    <div class="mb10">
      <SearchForm :searchFields="searchFields" :maxFirstRowItems="3" @search="handleSearch" @reset="handleReset" />
    </div>

    <div class="mb10">
      <div class="table-operations">
        <a-button type="primary" @click="addCategory">
          <PlusOutlined /> 新增类目
        </a-button>
        <a-button type="primary" danger :disabled="!hasSelected" @click="handleBatchDelete">
          <DeleteOutlined /> 批量删除
        </a-button>
        <span v-if="hasSelected" style="margin-left: 8px;">
          已选择 {{ selectedRowKeys.length }} 项
        </span>
      </div>
    </div>

    <div class="card-wrap">
      <DataList
        ref="dataListRef"
        api="category/getListByPage"
        deleteApi="category/deleteCategory"
        :columns="columns"
        :rowSelection="rowSelection"
        @action="onAction"
      >
        <template #name="{ record }">
          <div class="category-name">
            <div class="name-text">{{ record.name }}</div>
          </div>
        </template>

        <template #action="{ record }">
          <a-space>
            <a-button type="link" size="small" @click="editCategory(record)">
              编辑
            </a-button>
            <a-popconfirm title="确定要删除这个类目吗？" @confirm="handleDelete(record.id)">
              <a-button type="link" size="small" danger>
                删除
              </a-button>
            </a-popconfirm>
          </a-space>
        </template>
      </DataList>
    </div>

    <a-modal
      v-model:open="editModalVisible"
      :title="editForm.id ? '编辑类目' : '新增类目'"
      width="600px"
      :confirm-loading="saveLoading"
      @ok="handleSave"
    >
      <a-form ref="formRef" :model="editForm" :rules="editRules" layout="vertical">
        <a-form-item label="类目名称" name="name">
          <a-input v-model:value="editForm.name" placeholder="请输入类目名称" />
        </a-form-item>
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
  name: ''
})

const editRules = {
  name: [
    { required: true, message: '请输入类目名称', trigger: 'blur' },
    { max: 50, message: '类目名称不能超过50个字符', trigger: 'blur' }
  ]
}

const searchFields = [
  {
    label: '类目名称',
    prop: 'name',
    type: 'input',
    placeholder: '请输入类目名称'
  },
  {
    label: '创建时间',
    prop: 'created_at',
    type: 'daterange'
  }
]

const columns = [
  {
    title: '类目名称',
    dataIndex: 'name',
    width: 220,
    slot: true
  },
  {
    title: '创建时间',
    dataIndex: 'created_at',
    width: 180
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
    editCategory(record)
  }
}

function handleSearch(params) {
  dataListRef.value.search({ queryForm: params })
}

function handleReset() {
  dataListRef.value.reset()
}

function addCategory() {
  Object.assign(editForm, {
    id: null,
    name: ''
  })
  editModalVisible.value = true
}

function editCategory(record) {
  Object.assign(editForm, {
    id: record.id,
    name: record.name
  })
  editModalVisible.value = true
}

function handleDelete(id) {
  return baseAPI.post('category/deleteCategory', { id })
    .then(() => {
      message.success('删除成功')
      dataListRef.value.refreshData()
    })
    .catch((error) => {
      message.error(`删除失败：${error.message}`)
    })
}

function handleBatchDelete() {
  if (selectedRowKeys.value.length === 0) {
    message.warning('请选择要删除的类目')
    return
  }

  Modal.confirm({
    title: '确认删除',
    content: `确定要删除选中的 ${selectedRowKeys.value.length} 个类目吗？`,
    onOk() {
      return baseAPI.post('category/batchDeleteCategories', { ids: selectedRowKeys.value })
        .then(() => {
          message.success('批量删除成功')
          selectedRowKeys.value = []
          dataListRef.value.refreshData()
        })
        .catch((error) => {
          message.error(`批量删除失败：${error.message}`)
        })
    }
  })
}

function handleSave() {
  formRef.value.validate()
    .then(() => {
      saveLoading.value = true
      const request = editForm.id
        ? baseAPI.post('category/updateCategory', editForm)
        : baseAPI.post('category/createCategory', editForm)

      return request.then(() => {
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
.categories-container {
  padding: 24px;
}

.category-name {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.name-text {
  font-weight: 500;
  color: #1890ff;
  cursor: pointer;
}

.table-operations {
  display: flex;
  align-items: center;
  gap: 8px;
}
</style>
