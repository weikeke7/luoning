<template>
  <div class="page-container">
    <div class="mb10">
      <SearchForm :searchFields="searchItems" :maxFirstRowItems="3" @search="handleSearch" @reset="handleReset" />
    </div>

    <div class="mb10 table-operations">
      <a-button type="primary" @click="openCreateModal">新增标签</a-button>
    </div>

    <div class="card-wrap">
      <DataList ref="dataListRef" api="authTag/getListByPage" :columns="columns" @action="handleAction">
        <template #color="{ record }">
          <a-tag :color="record.color || '#1677ff'">{{ record.color || '#1677ff' }}</a-tag>
        </template>

        <template #status="{ record }">
          <a-switch
            :checked="record.status === 1"
            checked-children="启用"
            un-checked-children="停用"
            @change="(checked) => toggleStatus(record, checked)"
          />
        </template>
      </DataList>
    </div>

    <a-modal v-model:open="modalVisible" :title="formState.id ? '编辑认证标签' : '新增认证标签'" :confirm-loading="saving" @ok="saveTag">
      <a-form ref="formRef" :model="formState" :rules="rules" layout="vertical">
        <a-form-item label="标签名称" name="name">
          <a-input v-model:value="formState.name" placeholder="请输入标签名称" />
        </a-form-item>
        <a-form-item label="标签颜色" name="color">
          <a-input v-model:value="formState.color" placeholder="例如 #1677ff" />
        </a-form-item>
        <a-form-item label="排序" name="sort">
          <a-input-number v-model:value="formState.sort" :min="0" style="width: 100%" />
        </a-form-item>
        <a-form-item label="状态" name="status">
          <a-radio-group v-model:value="formState.status">
            <a-radio :value="1">启用</a-radio>
            <a-radio :value="0">停用</a-radio>
          </a-radio-group>
        </a-form-item>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { message, Modal } from 'ant-design-vue'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import { baseAPI } from '@/api/api.js'

const dataListRef = ref()
const formRef = ref()
const modalVisible = ref(false)
const saving = ref(false)

const formState = reactive({
  id: '',
  name: '',
  color: '#1677ff',
  sort: 0,
  status: 1
})

const rules = {
  name: [{ required: true, message: '请输入标签名称', trigger: 'blur' }]
}

const searchItems = [
  {
    label: '标签名称',
    prop: 'name',
    type: 'input',
    placeholder: '请输入标签名称'
  },
  {
    label: '状态',
    prop: 'status',
    type: 'select',
    placeholder: '请选择状态',
    options: [
      { label: '启用', value: 1 },
      { label: '停用', value: 0 }
    ]
  }
]

const columns = [
  {
    title: '标签名称',
    dataIndex: 'name'
  },
  {
    title: '颜色',
    dataIndex: 'color',
    slot: true
  },
  {
    title: '排序',
    dataIndex: 'sort'
  },
  {
    title: '状态',
    dataIndex: 'status',
    slot: true
  },
  {
    title: '创建时间',
    dataIndex: 'created_at'
  },
  {
    title: '操作',
    key: 'action',
    type: 'action',
    width: 180,
    options: [
      { title: '编辑', key: 'edit' },
      { title: '删除', key: 'delete' }
    ]
  }
]

function handleSearch(params) {
  dataListRef.value.search({ queryForm: params })
}

function handleReset() {
  dataListRef.value.reset()
}

function openCreateModal() {
  Object.assign(formState, {
    id: '',
    name: '',
    color: '#1677ff',
    sort: 0,
    status: 1
  })
  modalVisible.value = true
}

function handleAction(action, record) {
  if (action.key === 'edit') {
    Object.assign(formState, {
      id: record.id,
      name: record.name,
      color: record.color || '#1677ff',
      sort: record.sort || 0,
      status: record.status
    })
    modalVisible.value = true
    return
  }

  if (action.key === 'delete') {
    Modal.confirm({
      title: '确认删除',
      content: `确定删除标签「${record.name}」吗？`,
      onOk: () => baseAPI.post('authTag/deleteTag', { id: record.id }).then((res) => {
        if (res.code === 200) {
          message.success('删除成功')
          dataListRef.value.refreshData()
        } else {
          message.error(res.message || '删除失败')
        }
      })
    })
  }
}

function saveTag() {
  formRef.value.validate().then(() => {
    saving.value = true
    baseAPI.post('authTag/save', formState).then((res) => {
      if (res.code === 200) {
        message.success('保存成功')
        modalVisible.value = false
        dataListRef.value.refreshData()
      } else {
        message.error(res.message || '保存失败')
      }
    }).finally(() => {
      saving.value = false
    })
  })
}

function toggleStatus(record, checked) {
  baseAPI.post('authTag/toggleStatus', {
    id: record.id,
    status: checked ? 1 : 0
  }).then((res) => {
    if (res.code === 200) {
      message.success('状态更新成功')
      dataListRef.value.refreshData()
    } else {
      message.error(res.message || '状态更新失败')
    }
  })
}
</script>

<style scoped>
.page-container {
  padding: 24px;
}

.table-operations {
  display: flex;
  align-items: center;
}
</style>
