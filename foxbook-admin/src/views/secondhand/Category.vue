<template>
  <div class="secondhand-category-container">
    <div class="mb10">
      <SearchForm
        :searchFields="searchFields"
        :maxFirstRowItems="3"
        @search="handleSearch"
        @reset="handleReset"
      />
    </div>

    <div class="mb10">
      <a-button type="primary" @click="openCreate">
        <PlusOutlined /> 新增分类
      </a-button>
    </div>

    <div class="card-wrap">
      <DataList
        ref="dataListRef"
        api="secondhandCategory/getListByPage"
        deleteApi="secondhandCategory/deleteCategory"
        :columns="columns"
        @action="onAction"
      >
        <template #name="{ record }">
          <span class="category-name-text">{{ record.name }}</span>
        </template>

        <template #icon="{ record }">
          <span>{{ record.icon || '—' }}</span>
        </template>

        <template #status="{ record }">
          <a-tag :color="record.status === 1 ? 'green' : 'default'">
            {{ record.status === 1 ? '启用' : '禁用' }}
          </a-tag>
        </template>
      </DataList>
    </div>

    <a-modal
      v-model:open="editModalVisible"
      :title="editForm.id ? '编辑分类' : '新增分类'"
      width="560px"
      :confirm-loading="saveLoading"
      @ok="handleSave"
    >
      <a-form ref="formRef" :model="editForm" :rules="editRules" layout="vertical">
        <a-form-item label="分类名称" name="name">
          <a-input v-model:value="editForm.name" :maxlength="30" placeholder="请输入分类名称" />
        </a-form-item>
        <a-form-item label="图标" name="icon">
          <a-input v-model:value="editForm.icon" :maxlength="50" placeholder="可选，例如 📱 或图标名称" />
        </a-form-item>
        <a-form-item label="排序" name="sort">
          <a-input-number v-model:value="editForm.sort" :min="0" :max="9999" style="width: 100%" />
          <div class="form-tip">数值越小越靠前</div>
        </a-form-item>
        <a-form-item label="状态" name="status">
          <a-switch v-model:checked="editForm.status" :checked-value="1" :un-checked-value="0" />
          <span class="switch-text">{{ editForm.status === 1 ? '启用' : '禁用' }}</span>
        </a-form-item>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { message } from 'ant-design-vue'
import { PlusOutlined } from '@ant-design/icons-vue'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import { baseAPI } from '@/api/api.js'

const dataListRef = ref()
const formRef = ref()
const editModalVisible = ref(false)
const saveLoading = ref(false)

const editForm = reactive({
  id: null,
  name: '',
  icon: '',
  sort: 0,
  status: 1
})

const editRules = {
  name: [
    { required: true, message: '请输入分类名称', trigger: 'blur' },
    { max: 30, message: '分类名称不能超过30个字', trigger: 'blur' }
  ],
  sort: [
    { required: true, message: '请输入排序值', trigger: 'change' }
  ]
}

const searchFields = [
  {
    label: '分类名称',
    prop: 'name',
    type: 'input',
    placeholder: '请输入分类名称'
  },
  {
    label: '状态',
    prop: 'status',
    type: 'select',
    placeholder: '请选择状态',
    options: [
      { label: '启用', value: 1 },
      { label: '禁用', value: 0 }
    ]
  },
  {
    label: '创建时间',
    prop: 'created_at',
    type: 'daterange'
  }
]

const columns = [
  { title: '分类名称', dataIndex: 'name', width: 180, slot: true },
  { title: '图标', dataIndex: 'icon', width: 120, slot: true },
  { title: '排序', dataIndex: 'sort', width: 100 },
  { title: '状态', dataIndex: 'status', width: 100, slot: true },
  { title: '创建时间', dataIndex: 'created_at', width: 180 },
  { title: '更新时间', dataIndex: 'updated_at', width: 180 },
  {
    title: '操作',
    dataIndex: 'action',
    width: 180,
    type: 'action',
    options: [
      { title: '编辑', key: 'edit' },
      { title: '删除', key: 'delete', type: 'delete' }
    ]
  }
]

function handleSearch(params) {
  dataListRef.value.search({ queryForm: params })
}

function handleReset() {
  dataListRef.value.reset()
}

function onAction(item, record) {
  if (item.key === 'edit') {
    Object.assign(editForm, {
      id: record.id,
      name: record.name,
      icon: record.icon || '',
      sort: Number(record.sort) || 0,
      status: Number(record.status) === 0 ? 0 : 1
    })
    editModalVisible.value = true
  }
}

function openCreate() {
  Object.assign(editForm, {
    id: null,
    name: '',
    icon: '',
    sort: 0,
    status: 1
  })
  editModalVisible.value = true
}

function handleSave() {
  formRef.value.validate()
    .then(() => {
      saveLoading.value = true
      const request = editForm.id
        ? baseAPI.post('secondhandCategory/updateCategory', { ...editForm })
        : baseAPI.post('secondhandCategory/createCategory', { ...editForm })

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
.secondhand-category-container {
  padding: 24px;
}

.category-name-text {
  font-weight: 500;
}

.form-tip {
  margin-top: 4px;
  color: #999;
  font-size: 12px;
}

.switch-text {
  margin-left: 8px;
  color: #666;
}
</style>