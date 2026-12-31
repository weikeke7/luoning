<template>
  <div class="page-container">
    <div class="mb10">
      <SearchForm :searchFields="searchItems" :maxFirstRowItems="3" @search="handleSearch" @reset="handleReset" />
    </div>

    <div class="mb10 table-operations">
      <a-button type="primary" @click="openCreateModal">新增敏感词</a-button>
    </div>

    <div class="card-wrap">
      <DataList ref="dataListRef" api="sensitiveWord/getListByPage" :columns="columns" @action="handleAction">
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

    <a-modal v-model:open="modalVisible" :title="formState.id ? '编辑敏感词' : '新增敏感词'" :confirm-loading="saving" @ok="saveWord">
      <a-form ref="formRef" :model="formState" :rules="rules" layout="vertical">
        <a-form-item label="敏感词" name="word">
          <a-input v-model:value="formState.word" placeholder="请输入敏感词" />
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
  word: '',
  status: 1
})

const rules = {
  word: [{ required: true, message: '请输入敏感词', trigger: 'blur' }]
}

const searchItems = [
  {
    label: '敏感词',
    prop: 'word',
    type: 'input',
    placeholder: '请输入敏感词'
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
    title: '敏感词',
    dataIndex: 'word'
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
    word: '',
    status: 1
  })
  modalVisible.value = true
}

function handleAction(action, record) {
  if (action.key === 'edit') {
    Object.assign(formState, {
      id: record.id,
      word: record.word,
      status: record.status
    })
    modalVisible.value = true
    return
  }

  if (action.key === 'delete') {
    Modal.confirm({
      title: '确认删除',
      content: `确定删除敏感词「${record.word}」吗？`,
      onOk: () => baseAPI.post('sensitiveWord/deleteWord', { id: record.id }).then((res) => {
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

function saveWord() {
  formRef.value.validate().then(() => {
    saving.value = true
    baseAPI.post('sensitiveWord/save', formState).then((res) => {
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
  baseAPI.post('sensitiveWord/toggleStatus', {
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
