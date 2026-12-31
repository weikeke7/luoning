<template>
  <div class="page-container">
    <div class="mb10">
      <SearchForm :searchFields="searchFields" :maxFirstRowItems="3" @search="handleSearch" @reset="handleReset" />
    </div>

    <div class="card-wrap mb10 animate-on-enter">
      <a-space wrap>
        <a-button type="primary" :icon="h(PlusCircleOutlined)" @click="onAddRole">新增</a-button>
      </a-space>
    </div>

    <div class="card-wrap animate-on-enter animate-delay-1">
      <DataList ref="dataListRef" :columns="columns" api="auth/getRoles" :delete-api="deleteRoleApi" @action="onAction" />
    </div>

    <a-modal v-model:open="openRoleModal" :title="formState.id ? '编辑角色' : '新增角色'" :footer="false">
      <a-form ref="formRef" :model="formState" :rules="rules" :label-col="{ span: 4 }" :wrapper-col="{ span: 20 }" @finish="onRoleSubmit">
        <a-form-item label="角色名称" name="name">
          <a-input v-model:value="formState.name" placeholder="请填写角色名称" />
        </a-form-item>
        <a-form-item label="角色描述" name="description">
          <a-textarea v-model:value="formState.description" placeholder="请填写角色描述" :rows="3" />
        </a-form-item>
        <a-form-item label="状态" name="status">
          <a-radio-group v-model:value="formState.status">
            <a-radio :value="1">启用</a-radio>
            <a-radio :value="0">禁用</a-radio>
          </a-radio-group>
        </a-form-item>
        <a-form-item :wrapper-col="{ span: 14, offset: 4 }">
          <a-button type="primary" html-type="submit">保存</a-button>
          <a-button style="margin-left: 10px" @click="openRoleModal = false">取消</a-button>
        </a-form-item>
      </a-form>
    </a-modal>

    <a-modal v-model:open="openPermissionModal" title="设置权限" width="600px" :footer="null">
      <div
        v-if="currentRole && currentRole.is_founder === 1"
        class="founder-tips"
      >
        <div class="tips-title">系统创建人分组</div>
        <div class="tips-content">
          该角色为系统创建人分组，拥有系统最高权限，无需进行权限分配。
        </div>
      </div>

      <div v-else class="permission-tips">
        <div class="tips-title">权限设置说明</div>
        <div class="tips-content">
          勾选菜单项表示该角色拥有对应的访问权限。父级菜单被勾选时，子级菜单会自动继承权限。
        </div>
      </div>

      <a-tree
        v-if="!currentRole || currentRole.is_founder !== 1"
        v-model:checkedKeys="checkedMenus"
        :tree-data="menuTreeData"
        checkable
        checkStrictly
        :default-expand-all="true"
        :field-names="{ children: 'children', title: 'title', key: 'id' }"
      />

      <a-space v-if="currentRole?.is_founder !== 1" style="margin-top: 40px;">
        <a-button type="primary" @click="onPermissionSubmit">确定</a-button>
        <a-button @click="openPermissionModal = false">取消</a-button>
      </a-space>
    </a-modal>
  </div>
</template>

<script setup>
import { h, onMounted, reactive, ref } from 'vue'
import { message } from 'ant-design-vue'
import { PlusCircleOutlined } from '@ant-design/icons-vue'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import { baseAPI } from '@/api/api.js'

const dataListRef = ref()
const formRef = ref()
const openRoleModal = ref(false)
const openPermissionModal = ref(false)
const menuTreeData = ref([])
const checkedMenus = ref([])
const currentRole = ref(null)

const searchFields = [
  {
    label: '角色名称',
    prop: 'name',
    type: 'input',
    placeholder: '请输入角色名称'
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
  }
]

const columns = [
  {
    title: '角色名称',
    dataIndex: 'name'
  },
  {
    title: '角色描述',
    dataIndex: 'description'
  },
  {
    title: '状态',
    dataIndex: 'status'
  },
  {
    title: '创建时间',
    dataIndex: 'created_at'
  },
  {
    title: '操作',
    type: 'action',
    options: [
      { title: '编辑', type: 'edit' },
      { title: '设置权限', type: 'permission' },
      { title: '删除', type: 'delete' }
    ]
  }
]

const formState = reactive({
  id: '',
  name: '',
  description: '',
  status: 1
})

const rules = {
  name: [
    {
      required: true,
      message: '请填写角色名称',
      trigger: 'change'
    }
  ]
}

onMounted(() => {
  getMenus()
})

function handleSearch(params) {
  dataListRef.value.search({ queryForm: params })
}

function handleReset() {
  dataListRef.value.reset()
}

const deleteRoleApi = (record) => {
  return baseAPI.post('auth/deleteRole', { id: record.id })
}

function getMenus() {
  baseAPI.get('auth/getAllMenus').then((res) => {
    if (res.code === 200) {
      menuTreeData.value = res.result
    }
  })
}

function onAddRole() {
  Object.assign(formState, {
    id: '',
    name: '',
    description: '',
    status: 1
  })
  openRoleModal.value = true
}

function onAction(item, record) {
  if (item.type === 'edit') {
    Object.assign(formState, record)
    openRoleModal.value = true
  } else if (item.type === 'permission') {
    handleSetPermission(record)
  }
}

function handleSetPermission(record) {
  currentRole.value = record
  baseAPI.get('auth/getRoleMenus', { role_id: record.id }).then((res) => {
    if (res.code === 200) {
      checkedMenus.value = res.result
    }

    openPermissionModal.value = true
  })
}

function onRoleSubmit() {
  baseAPI.post('auth/saveRole', formState).then((res) => {
    if (res.code === 200) {
      message.success('保存成功')
      openRoleModal.value = false
      dataListRef.value.refreshData()
    }
  })
}

function onPermissionSubmit() {
  const params = {
    id: currentRole.value.id,
    menu_ids: checkedMenus.value.checked
  }

  baseAPI.post('auth/saveRolePermission', params).then((res) => {
    if (res.code === 200) {
      message.success('权限设置成功')
      openPermissionModal.value = false
    }
  })
}
</script>

<style scoped>
.page-container {
  padding: 24px;
}

.founder-tips {
  margin-bottom: 16px;
  padding: 16px;
  background-color: #fff7e6;
  border: 1px solid #ffd591;
  border-radius: 6px;
  color: #d46b08;
}

.permission-tips {
  margin-bottom: 16px;
  padding: 12px;
  background-color: #f6f8fa;
  border-radius: 6px;
  color: #666;
}

.tips-title {
  font-size: 14px;
  margin-bottom: 8px;
  font-weight: 500;
}

.tips-content {
  font-size: 13px;
  line-height: 1.5;
}
</style>
