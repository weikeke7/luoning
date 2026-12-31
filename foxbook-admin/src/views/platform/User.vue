<template>
  <div class="page-container">
    <div class="mb10">
      <SearchForm :searchFields="searchFields" :maxFirstRowItems="4" @search="handleSearch" @reset="handleReset" />
    </div>

    <div class="card-wrap animate-on-enter">
      <DataList ref="dataListRef" api="user/getListByPage" :columns="tableColumns" @action="handleAction">
        <template #auth_tags="{ record }">
          <a-space wrap>
            <a-tag v-for="tag in record.auth_tags || []" :key="tag.id" :color="tag.color || 'blue'">
              {{ tag.name }}
            </a-tag>
            <span v-if="!record.auth_tags || record.auth_tags.length === 0" class="muted-text">未认证</span>
          </a-space>
        </template>

        <template #level="{ record }">
          <a-tag :color="record.user_level?.color || '#8c8c8c'">
            Lv{{ record.user_level?.level || 1 }} {{ record.user_level?.name || '萌新' }}
          </a-tag>
        </template>

        <template #status="{ record }">
          <a-switch
            :checked="record.status == 1"
            checked-children="正常"
            un-checked-children="禁用"
            @change="(checked) => handleStatusChange(record, checked)"
          />
        </template>
      </DataList>
    </div>

    <a-modal
      v-model:open="tagModalVisible"
      title="设置认证标签"
      :confirm-loading="tagSaving"
      @ok="saveAuthTags"
    >
      <a-form layout="vertical">
        <a-form-item label="用户">
          <a-input :value="currentUser?.nickname || '-'" disabled />
        </a-form-item>
        <a-form-item label="认证标签">
          <a-select
            v-model:value="selectedTagIds"
            mode="multiple"
            placeholder="请选择认证标签"
            :options="tagOptions"
            :field-names="{ label: 'name', value: 'id' }"
          />
        </a-form-item>
      </a-form>
    </a-modal>

    <a-modal v-model:open="adjustModalVisible" title="调整用户成长值" :confirm-loading="adjustSaving" @ok="saveExperienceAdjustment">
      <a-form layout="vertical">
        <a-form-item label="用户">
          <a-input :value="currentUser?.nickname || '-'" disabled />
        </a-form-item>
        <a-form-item label="当前成长值">
          <a-input :value="String(currentUser?.experience || 0)" disabled />
        </a-form-item>
        <a-form-item label="调整数量" required>
          <a-input-number v-model:value="adjustForm.change_value" :min="-1000000" :max="1000000" style="width: 100%" />
          <div class="form-tip">正数增加，负数扣减，用户成长值最低为 0。</div>
        </a-form-item>
        <a-form-item label="调整原因" required>
          <a-textarea v-model:value="adjustForm.remark" :maxlength="100" :rows="3" />
        </a-form-item>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue'
import { message, Modal } from 'ant-design-vue'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import { baseAPI } from '@/api/api.js'

const dataListRef = ref()
const tagModalVisible = ref(false)
const tagSaving = ref(false)
const currentUser = ref(null)
const selectedTagIds = ref([])
const tagOptions = ref([])
const adjustModalVisible = ref(false)
const adjustSaving = ref(false)
const adjustForm = reactive({ change_value: 0, remark: '' })

const searchFields = [
  {
    label: '昵称',
    prop: 'nickname',
    type: 'input',
    placeholder: '请输入昵称'
  },
  {
    label: '用户名',
    prop: 'username',
    type: 'input',
    placeholder: '请输入用户名'
  },
  {
    label: '邮箱',
    prop: 'email',
    type: 'input',
    placeholder: '请输入邮箱'
  },
  {
    label: '手机号',
    prop: 'phone',
    type: 'input',
    placeholder: '请输入手机号'
  },
  {
    label: '状态',
    prop: 'status',
    type: 'select',
    placeholder: '请选择状态',
    options: [
      { label: '正常', value: 1 },
      { label: '禁用', value: 0 }
    ]
  }
]

const tableColumns = [
  {
    title: '昵称',
    dataIndex: 'nickname'
  },
  {
    title: '用户名',
    dataIndex: 'username'
  },
  {
    title: '认证标签',
    dataIndex: 'auth_tags',
    slot: true,
    width: 220
  },
  {
    title: '用户等级',
    dataIndex: 'level',
    slot: true,
    width: 150
  },
  {
    title: '成长值',
    dataIndex: 'experience',
    width: 90
  },
  {
    title: '邮箱',
    dataIndex: 'email',
    customRender: ({ record }) => record.email || '-'
  },
  {
    title: '性别',
    dataIndex: 'gender',
    customRender: ({ record }) => ({ 0: '未知', 1: '男', 2: '女' }[record.gender] || '未知')
  },
  {
    title: '状态',
    dataIndex: 'status',
    slot: true,
    align: 'center'
  },
  {
    title: '最后登录时间',
    dataIndex: 'last_login_time',
    customRender: ({ record }) => record.last_login_time || '-'
  },
  {
    title: '创建时间',
    dataIndex: 'created_at'
  },
  {
    title: '操作',
    key: 'action',
    width: 180,
    type: 'action',
    options: [
      {
        title: '设置认证',
        key: 'setAuth'
      },
      {
        title: '调整成长值',
        key: 'adjustExperience'
      }
    ]
  }
]

onMounted(() => {
  loadTagOptions()
})

function handleSearch(params) {
  dataListRef.value.search({ queryForm: params })
}

function handleReset() {
  dataListRef.value.reset()
}

function loadTagOptions() {
  return baseAPI.get('authTag/getList').then((res) => {
    if (res.code === 200) {
      tagOptions.value = (res.result || []).filter((item) => item.status === 1)
    }
  })
}

function handleAction(action, record) {
  if (action.key === 'adjustExperience') {
    currentUser.value = record
    Object.assign(adjustForm, { change_value: 0, remark: '' })
    adjustModalVisible.value = true
    return
  }

  if (action.key !== 'setAuth') return

  currentUser.value = record
  selectedTagIds.value = (record.auth_tags || []).map((tag) => tag.id)
  tagModalVisible.value = true
}

function saveExperienceAdjustment() {
  if (!currentUser.value?.id || adjustForm.change_value === 0 || !adjustForm.remark.trim()) {
    message.warning('请填写非 0 调整数量和调整原因')
    return
  }

  adjustSaving.value = true
  baseAPI.post('userLevel/adjustExperience', {
    user_id: currentUser.value.id,
    change_value: adjustForm.change_value,
    remark: adjustForm.remark.trim()
  }).then((res) => {
    if (res.code !== 200) {
      message.error(res.message || '成长值调整失败')
      return
    }
    message.success('成长值调整成功')
    adjustModalVisible.value = false
    dataListRef.value.refreshData()
  }).finally(() => {
    adjustSaving.value = false
  })
}

function saveAuthTags() {
  if (!currentUser.value?.id) {
    return
  }

  tagSaving.value = true
  baseAPI.post('user/setAuthTags', {
    id: currentUser.value.id,
    tag_ids: selectedTagIds.value
  }).then((res) => {
    if (res.code === 200) {
      message.success('认证标签设置成功')
      tagModalVisible.value = false
      dataListRef.value.refreshData()
    } else {
      message.error(res.message || '设置失败')
    }
  }).catch(() => {
    message.error('设置失败')
  }).finally(() => {
    tagSaving.value = false
  })
}

function handleStatusChange(record, checked) {
  const newStatus = checked ? 1 : 0
  const actionText = checked ? '启用' : '禁用'

  Modal.confirm({
    title: '确认操作',
    content: `确定要${actionText}“${record.nickname}”吗？`,
    onOk() {
      return baseAPI.post('user/toggleUserStatus', {
        id: record.id,
        status: newStatus
      })
        .then((result) => {
          if (result.code === 200) {
            message.success(result.message)
            dataListRef.value.refreshData()
          } else {
            message.error(result.message || '操作失败')
          }
        })
        .catch(() => {
          message.error('操作失败')
        })
    }
  })
}
</script>

<style scoped>
.page-container {
  padding: 24px;
}

.muted-text {
  color: #999;
}

.form-tip {
  margin-top: 6px;
  color: #999;
  font-size: 12px;
}
</style>
