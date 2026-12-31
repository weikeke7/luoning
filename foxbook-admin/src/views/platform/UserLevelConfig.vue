<template>
  <div class="page-container">
    <a-alert
      class="mb16"
      type="info"
      show-icon
      message="等级由累计成长值自动计算"
      description="修改门槛后会重新计算全部用户等级；经验规则只影响后续新行为，不追溯历史流水。"
    />

    <a-tabs v-model:active-key="activeTab">
      <a-tab-pane key="levels" tab="等级配置">
        <div class="operations">
          <a-button type="primary" @click="openCreateLevel">新增等级</a-button>
          <a-button :loading="levelLoading" @click="loadLevels">刷新</a-button>
        </div>
        <a-table :columns="levelColumns" :data-source="levels" :loading="levelLoading" row-key="id" :pagination="false">
          <template #bodyCell="{ column, record, index }">
            <template v-if="column.key === 'level'">
              <a-tag :color="record.color || '#8c8c8c'">Lv{{ record.level }}</a-tag>
            </template>
            <template v-else-if="column.key === 'identity'">
              <div class="identity-cell">
                <img v-if="record.icon" :src="getImageUrl(record.icon)" alt="" />
                <span v-else class="level-dot" :style="{ backgroundColor: record.color || '#8c8c8c' }" />
                <div><strong>{{ record.name }}</strong><span>{{ record.description || '暂无说明' }}</span></div>
              </div>
            </template>
            <template v-else-if="column.key === 'range'">{{ formatRange(record, index) }}</template>
            <template v-else-if="column.key === 'action'">
              <a-space>
                <a-button type="link" @click="openEditLevel(record, index)">编辑</a-button>
                <a-popconfirm
                  v-if="canDeleteLevel(record)"
                  title="删除最高等级后，相关用户会自动降到新的最高等级。确认继续吗？"
                  @confirm="deleteLevel(record)"
                >
                  <a-button type="link" danger>删除</a-button>
                </a-popconfirm>
              </a-space>
            </template>
          </template>
        </a-table>
      </a-tab-pane>

      <a-tab-pane key="rules" tab="经验规则">
        <a-table :columns="ruleColumns" :data-source="rules" :loading="ruleLoading" row-key="id" :pagination="false">
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'limit'">
              每日 {{ record.daily_limit_count || '不限' }} 次 / {{ record.daily_limit_experience || '不限' }} 成长值
            </template>
            <template v-else-if="column.key === 'status'">
              <a-tag :color="record.status === 1 ? 'green' : 'default'">{{ record.status === 1 ? '启用' : '停用' }}</a-tag>
            </template>
            <template v-else-if="column.key === 'action'">
              <a-button type="link" @click="openRuleEditor(record)">编辑</a-button>
            </template>
          </template>
        </a-table>
      </a-tab-pane>

      <a-tab-pane key="logs" tab="成长流水">
        <div class="mb10">
          <SearchForm :searchFields="logSearchFields" @search="searchLogs" @reset="resetLogs" />
        </div>
        <DataList ref="logListRef" api="userLevel/getExperienceLogList" :columns="logColumns">
          <template #user="{ record }">{{ record.user?.nickname || record.user_id }}</template>
          <template #scene="{ record }">{{ record.rule?.name || sceneText(record.scene) }}</template>
          <template #change_value="{ record }">
            <span :class="record.change_value >= 0 ? 'positive' : 'negative'">
              {{ record.change_value > 0 ? '+' : '' }}{{ record.change_value }}
            </span>
          </template>
        </DataList>
      </a-tab-pane>
    </a-tabs>

    <a-modal v-model:open="levelModalVisible" :title="levelForm.id ? '编辑等级' : '新增等级'" :confirm-loading="levelSaving" @ok="saveLevel">
      <a-form ref="levelFormRef" :model="levelForm" :rules="levelRules" layout="vertical">
        <a-form-item label="等级"><a-input :value="`Lv${levelForm.level}`" disabled /></a-form-item>
        <a-form-item label="等级名称" name="name"><a-input v-model:value="levelForm.name" :maxlength="20" /></a-form-item>
        <a-form-item label="起始成长值" name="min_experience">
          <a-input-number v-model:value="levelForm.min_experience" :min="thresholdMin" :max="thresholdMax" :disabled="levelForm.level === 1" style="width: 100%" />
          <div class="form-tip">{{ thresholdHint }}</div>
        </a-form-item>
        <a-form-item label="标识颜色" name="color">
          <div class="color-field"><input v-model="levelForm.color" type="color" /><a-input v-model:value="levelForm.color" /></div>
        </a-form-item>
        <a-form-item label="图标地址"><a-input v-model:value="levelForm.icon" :maxlength="255" placeholder="OSS object key 或完整图片地址" /></a-form-item>
        <a-form-item label="等级说明"><a-textarea v-model:value="levelForm.description" :maxlength="255" :rows="3" /></a-form-item>
      </a-form>
    </a-modal>

    <a-modal v-model:open="ruleModalVisible" title="编辑经验规则" :confirm-loading="ruleSaving" @ok="saveRule">
      <a-form ref="ruleFormRef" :model="ruleForm" :rules="ruleRules" layout="vertical">
        <a-form-item label="规则"><a-input :value="ruleForm.name" disabled /></a-form-item>
        <a-form-item label="单次奖励" name="experience"><a-input-number v-model:value="ruleForm.experience" :min="1" :max="10000" style="width: 100%" /></a-form-item>
        <a-form-item label="每日奖励次数上限" name="daily_limit_count">
          <a-input-number v-model:value="ruleForm.daily_limit_count" :min="0" :max="10000" style="width: 100%" />
          <div class="form-tip">0 表示不限制。</div>
        </a-form-item>
        <a-form-item label="每日奖励成长值上限" name="daily_limit_experience">
          <a-input-number v-model:value="ruleForm.daily_limit_experience" :min="0" :max="1000000" style="width: 100%" />
          <div class="form-tip">0 表示不限制。</div>
        </a-form-item>
        <a-form-item label="状态" name="status">
          <a-radio-group v-model:value="ruleForm.status"><a-radio :value="1">启用</a-radio><a-radio :value="0">停用</a-radio></a-radio-group>
        </a-form-item>
        <a-form-item label="规则说明"><a-textarea v-model:value="ruleForm.description" :maxlength="255" :rows="3" /></a-form-item>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { message } from 'ant-design-vue'
import DataList from '@/components/DataList.vue'
import SearchForm from '@/components/SearchForm.vue'
import { baseAPI } from '@/api/api.js'
import { getImageUrl } from '@/utils/utils.js'

const activeTab = ref('levels')
const levels = ref([])
const rules = ref([])
const levelLoading = ref(false)
const ruleLoading = ref(false)
const levelSaving = ref(false)
const ruleSaving = ref(false)
const levelModalVisible = ref(false)
const ruleModalVisible = ref(false)
const editingLevelIndex = ref(-1)
const levelFormRef = ref()
const ruleFormRef = ref()
const logListRef = ref()
const levelForm = reactive({ id: '', level: 1, name: '', min_experience: 0, color: '#8c8c8c', icon: '', description: '' })
const ruleForm = reactive({ id: '', name: '', experience: 1, daily_limit_count: 0, daily_limit_experience: 0, status: 1, description: '' })

const levelColumns = [
  { title: '等级', key: 'level', width: 100 },
  { title: '等级标识', key: 'identity' },
  { title: '成长值区间', key: 'range', width: 220 },
  { title: '操作', key: 'action', width: 150 }
]
const ruleColumns = [
  { title: '行为', dataIndex: 'name' },
  { title: '场景编码', dataIndex: 'scene' },
  { title: '单次奖励', dataIndex: 'experience', width: 110 },
  { title: '每日限制', key: 'limit', width: 260 },
  { title: '状态', key: 'status', width: 90 },
  { title: '操作', key: 'action', width: 90 }
]
const logColumns = [
  { title: '用户', dataIndex: 'user', slot: true },
  { title: '变动原因', dataIndex: 'scene', slot: true },
  { title: '变动值', dataIndex: 'change_value', slot: true, width: 100 },
  { title: '变动前', dataIndex: 'before_value', width: 90 },
  { title: '变动后', dataIndex: 'after_value', width: 90 },
  { title: '备注', dataIndex: 'remark' },
  { title: '创建时间', dataIndex: 'created_at', width: 180 }
]
const logSearchFields = [
  {
    label: '变动场景', prop: 'scene', type: 'select', options: [
      { label: '发布帖子', value: 'publish_post' }, { label: '发布评论', value: 'publish_comment' },
      { label: '收到点赞', value: 'receive_post_like' }, { label: '收到收藏', value: 'receive_post_favorite' },
      { label: '人工调整', value: 'admin_adjust' }
    ]
  },
  { label: '创建时间', prop: 'created_at', type: 'daterange' }
]
const previousLevel = computed(() => levels.value[editingLevelIndex.value - 1])
const nextLevel = computed(() => levels.value[editingLevelIndex.value + 1])
const thresholdMin = computed(() => levelForm.level === 1 ? 0 : (previousLevel.value?.min_experience ?? 0) + 1)
const thresholdMax = computed(() => nextLevel.value ? nextLevel.value.min_experience - 1 : 999999999)
const thresholdHint = computed(() => levelForm.level === 1
  ? '第 1 级固定从 0 成长值开始。'
  : nextLevel.value ? `可设置范围：${thresholdMin.value} ～ ${thresholdMax.value}` : `必须大于上一级门槛 ${previousLevel.value?.min_experience ?? 0}`)
const levelRules = {
  name: [{ required: true, message: '请输入等级名称' }],
  min_experience: [{ required: true, message: '请输入起始成长值' }],
  color: [{ required: true, pattern: /^#[0-9a-fA-F]{6}$/, message: '请输入有效的十六进制颜色' }]
}
const ruleRules = {
  experience: [{ required: true, message: '请输入单次奖励' }],
  daily_limit_count: [{ required: true, message: '请输入每日次数上限' }],
  daily_limit_experience: [{ required: true, message: '请输入每日成长值上限' }]
}

onMounted(() => { loadLevels(); loadRules() })

async function loadLevels() {
  levelLoading.value = true
  try {
    const res = await baseAPI.get('userLevel/getList')
    if (res.code === 200) levels.value = [...(res.result || [])].sort((a, b) => a.level - b.level)
    else message.error(res.message || '等级配置加载失败')
  } finally { levelLoading.value = false }
}

async function loadRules() {
  ruleLoading.value = true
  try {
    const res = await baseAPI.get('userLevel/getRuleList')
    if (res.code === 200) rules.value = res.result || []
    else message.error(res.message || '经验规则加载失败')
  } finally { ruleLoading.value = false }
}

function openCreateLevel() {
  const highest = levels.value[levels.value.length - 1]
  editingLevelIndex.value = levels.value.length
  Object.assign(levelForm, { id: '', level: highest ? highest.level + 1 : 1, name: '', min_experience: highest ? highest.min_experience + 1 : 0, color: '#1677ff', icon: '', description: '' })
  levelModalVisible.value = true
}

function openEditLevel(record, index) {
  editingLevelIndex.value = index
  Object.assign(levelForm, { id: record.id, level: record.level, name: record.name, min_experience: record.min_experience, color: record.color || '#8c8c8c', icon: record.icon || '', description: record.description || '' })
  levelModalVisible.value = true
}

async function saveLevel() {
  await levelFormRef.value.validate()
  levelSaving.value = true
  try {
    const res = await baseAPI.post('userLevel/save', { ...levelForm })
    if (res.code !== 200) return message.error(res.message || '等级保存失败')
    message.success('等级配置已保存'); levelModalVisible.value = false; await loadLevels()
  } finally { levelSaving.value = false }
}

function canDeleteLevel(record) { return record.level > 1 && record.id === levels.value[levels.value.length - 1]?.id }
async function deleteLevel(record) {
  const res = await baseAPI.post('userLevel/deleteLevel', { id: record.id })
  if (res.code !== 200) return message.error(res.message || '等级删除失败')
  message.success('等级已删除'); await loadLevels()
}

function openRuleEditor(record) { Object.assign(ruleForm, record); ruleModalVisible.value = true }
async function saveRule() {
  await ruleFormRef.value.validate()
  ruleSaving.value = true
  try {
    const res = await baseAPI.post('userLevel/saveRule', { ...ruleForm })
    if (res.code !== 200) return message.error(res.message || '规则保存失败')
    message.success('经验规则已保存'); ruleModalVisible.value = false; await loadRules()
  } finally { ruleSaving.value = false }
}

function formatRange(record, index) { const next = levels.value[index + 1]; return next ? `${record.min_experience} ～ ${next.min_experience - 1}` : `${record.min_experience} 以上` }
function sceneText(scene) { return scene === 'admin_adjust' ? '人工调整' : scene }
function searchLogs(params) { logListRef.value.search({ queryForm: params }) }
function resetLogs() { logListRef.value.reset() }
</script>

<style scoped>
.page-container { padding: 24px; }
.mb16 { margin-bottom: 16px; }
.operations { display: flex; gap: 10px; margin-bottom: 14px; }
.identity-cell { display: flex; align-items: center; gap: 12px; }
.identity-cell img, .level-dot { width: 34px; height: 34px; flex: none; border-radius: 50%; object-fit: cover; }
.identity-cell strong, .identity-cell span { display: block; }
.identity-cell span { margin-top: 3px; color: #8c8c8c; font-size: 12px; }
.form-tip { margin-top: 6px; color: #8c8c8c; font-size: 12px; }
.color-field { display: grid; grid-template-columns: 42px 1fr; gap: 10px; }
.color-field input[type='color'] { width: 42px; height: 32px; padding: 2px; border: 1px solid #d9d9d9; border-radius: 6px; background: #fff; }
.positive { color: #389e0d; font-weight: 600; }
.negative { color: #cf1322; font-weight: 600; }
</style>
