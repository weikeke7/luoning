<template>
  <div class="level-page">
    <section class="page-heading animate-on-enter">
      <div>
        <div class="eyebrow">COMMUNITY GROWTH</div>
        <h1>用户等级</h1>
        <p>等级由社区活跃成长值自动计算。修改名称、颜色或门槛后，会立即影响所有用户的等级展示。</p>
      </div>
      <a-space>
        <a-button :loading="loading" @click="loadLevels">刷新配置</a-button>
        <a-button type="primary" :disabled="loading" @click="openCreator">添加等级</a-button>
      </a-space>
    </section>

    <section class="table-card animate-on-enter">
      <a-table
        :columns="columns"
        :data-source="levels"
        :loading="loading"
        :pagination="false"
        row-key="id"
        :scroll="{ x: 880 }"
      >
        <template #bodyCell="{ column, record, index }">
          <template v-if="column.key === 'level'">
            <span class="level-number">Lv{{ record.level }}</span>
          </template>
          <template v-else-if="column.key === 'identity'">
            <div class="identity-cell">
              <img v-if="record.icon" :src="record.icon" alt="" />
              <span v-else class="level-dot" :style="{ backgroundColor: record.color }" />
              <div>
                <strong>{{ record.name }}</strong>
                <span :style="{ color: record.color }">Lv{{ record.level }} · {{ record.color }}</span>
              </div>
            </div>
          </template>
          <template v-else-if="column.key === 'range'">
            <span>{{ formatRange(record, index) }}</span>
          </template>
          <template v-else-if="column.key === 'updated_at'">
            <span>{{ formatTime(record.updated_at) }}</span>
          </template>
          <template v-else-if="column.key === 'action'">
            <a-space :size="0">
              <a-button type="link" @click="openEditor(record, index)">编辑</a-button>
              <a-popconfirm
                v-if="canDeleteLevel(record)"
                :title="`确定删除 ${record.name}（Lv${record.level}）吗？`"
                description="删除后，更高等级会自动前移编号，用户将按成长值重新匹配等级。"
                ok-text="确认删除"
                cancel-text="取消"
                @confirm="deleteLevel(record)"
              >
                <a-button type="link" danger :loading="deletingID === record.id">删除</a-button>
              </a-popconfirm>
            </a-space>
          </template>
        </template>
      </a-table>
    </section>

    <a-modal
      v-model:open="editorVisible"
      :title="modalTitle"
      :confirm-loading="saving"
      :ok-text="editorMode === 'create' ? '确认添加' : '保存配置'"
      @ok="saveLevel"
    >
      <a-form layout="vertical" class="editor-form">
        <a-form-item label="等级">
          <a-input :value="`Lv${form.level}`" disabled />
        </a-form-item>
        <a-form-item label="等级名称" required>
          <a-input v-model:value="form.name" :maxlength="20" show-count placeholder="例如：活跃成员" />
        </a-form-item>
        <a-form-item label="起始成长值" required>
          <a-input-number
            v-model:value="form.min_experience"
            :min="thresholdMin"
            :max="thresholdMax"
            :disabled="form.level === 1"
            style="width: 100%"
          />
          <div class="form-tip">{{ thresholdHint }}</div>
        </a-form-item>
        <a-form-item label="标识颜色" required>
          <div class="color-field">
            <input v-model="form.color" type="color" class="native-color" />
            <a-input v-model:value="form.color" placeholder="#1677ff" />
          </div>
          <div class="preset-colors">
            <button
              v-for="color in presetColors"
              :key="color"
              type="button"
              :style="{ backgroundColor: color }"
              :class="{ active: form.color === color }"
              @click="form.color = color"
            />
          </div>
        </a-form-item>
        <a-form-item label="图标地址（可选）">
          <a-input v-model:value="form.icon" :maxlength="255" placeholder="https://..." />
          <div class="form-tip">留空时使用颜色圆点作为等级标识。</div>
        </a-form-item>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { message } from 'ant-design-vue'
import dayjs from 'dayjs'
import { baseAPI } from '@/api/api.js'

const loading = ref(false)
const saving = ref(false)
const deletingID = ref('')
const editorVisible = ref(false)
const editorMode = ref('edit')
const editingIndex = ref(-1)
const levels = ref([])
const form = reactive({ id: '', level: 1, name: '', min_experience: 0, color: '#8c8c8c', icon: '' })

const presetColors = ['#8c8c8c', '#52c41a', '#1677ff', '#13c2c2', '#722ed1', '#eb2f96', '#fa8c16', '#f5222d']
const columns = [
  { title: '等级', key: 'level', width: 100 },
  { title: '社区称谓', key: 'identity', width: 240 },
  { title: '成长值区间', key: 'range', width: 210 },
  { title: '最后更新', key: 'updated_at', width: 190 },
  { title: '操作', key: 'action', width: 140, fixed: 'right' }
]

const highestLevel = computed(() => levels.value[levels.value.length - 1])
const modalTitle = computed(() => editorMode.value === 'create' ? '添加等级' : '编辑等级')
const previousLevel = computed(() => levels.value[editingIndex.value - 1])
const nextLevel = computed(() => levels.value[editingIndex.value + 1])
const thresholdMin = computed(() => form.level === 1 ? 0 : (previousLevel.value?.min_experience || 0) + 1)
const thresholdMax = computed(() => nextLevel.value ? nextLevel.value.min_experience - 1 : 999999999)
const thresholdHint = computed(() => {
  if (form.level === 1) return '第 1 级固定从 0 成长值开始。'
  if (nextLevel.value) return `可设置范围：${thresholdMin.value} ～ ${thresholdMax.value}`
  return `必须大于上一级门槛 ${previousLevel.value?.min_experience || 0}`
})

onMounted(loadLevels)

async function loadLevels() {
  loading.value = true
  try {
    const res = await baseAPI.get('/admin/user-levels')
    if (!baseAPI.isSuccess(res)) {
      message.error(res.message || '等级配置加载失败')
      return
    }
    levels.value = [...(res.data || [])].sort((a, b) => a.level - b.level)
  } catch {
    message.error('等级配置加载失败')
  } finally {
    loading.value = false
  }
}

function openEditor(record, index) {
  editorMode.value = 'edit'
  editingIndex.value = index
  Object.assign(form, {
    id: record.id,
    level: record.level,
    name: record.name,
    min_experience: record.min_experience,
    color: record.color,
    icon: record.icon || ''
  })
  editorVisible.value = true
}

function openCreator() {
  const highest = highestLevel.value
  editorMode.value = 'create'
  editingIndex.value = levels.value.length
  Object.assign(form, {
    id: '',
    level: highest ? highest.level + 1 : 1,
    name: '',
    min_experience: highest ? highest.min_experience + 1 : 0,
    color: presetColors[levels.value.length % presetColors.length],
    icon: ''
  })
  editorVisible.value = true
}

async function saveLevel() {
  const name = form.name.trim()
  const color = form.color.trim()
  if (!name) {
    message.warning('请输入等级名称')
    return
  }
  if (!/^#[0-9a-fA-F]{6}$/.test(color)) {
    message.warning('请输入有效的十六进制颜色')
    return
  }
  if (form.min_experience < thresholdMin.value || form.min_experience > thresholdMax.value) {
    message.warning(thresholdHint.value)
    return
  }

  saving.value = true
  try {
    const payload = {
      name,
      min_experience: form.min_experience,
      color,
      icon: form.icon.trim()
    }
    const res = editorMode.value === 'create'
      ? await baseAPI.post('/admin/user-levels', payload)
      : await baseAPI.patch(`/admin/user-levels/${form.id}`, payload)
    if (!baseAPI.isSuccess(res)) {
      message.error(res.message || '等级配置保存失败')
      return
    }
    message.success(editorMode.value === 'create' ? '等级已添加' : '等级配置已更新')
    editorVisible.value = false
    await loadLevels()
  } catch {
    message.error('等级配置保存失败')
  } finally {
    saving.value = false
  }
}

function canDeleteLevel(record) {
  return record.level > 2
}

async function deleteLevel(record) {
  deletingID.value = record.id
  try {
    const res = await baseAPI.delete(`/admin/user-levels/${record.id}`)
    if (!baseAPI.isSuccess(res)) {
      message.error(res.message || '等级删除失败')
      return
    }
    message.success('等级已删除')
    await loadLevels()
  } catch {
    message.error('等级删除失败')
  } finally {
    deletingID.value = ''
  }
}

function formatRange(record, index) {
  const next = levels.value[index + 1]
  return next ? `${record.min_experience} ～ ${next.min_experience - 1}` : `${record.min_experience} 以上`
}

function formatTime(value) {
  return value ? dayjs(value).format('YYYY-MM-DD HH:mm') : '-'
}
</script>

<style scoped>
.level-page { padding: 24px; }
.page-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 24px; margin-bottom: 20px; }
.eyebrow { margin-bottom: 8px; color: #1677ff; font-size: 12px; font-weight: 700; letter-spacing: .14em; }
h1, p { margin: 0; }
h1 { color: #1f2329; font-size: 28px; line-height: 1.25; }
.page-heading p { margin-top: 8px; color: #7b8495; line-height: 1.7; }
.table-card { overflow: hidden; border: 1px solid #edf0f5; border-radius: 14px; background: #fff; box-shadow: 0 8px 24px rgb(28 39 60 / 5%); }
.level-number { display: inline-flex; min-width: 50px; justify-content: center; padding: 5px 10px; border-radius: 999px; background: #f3f5f8; color: #4f5968; font-weight: 700; }
.identity-cell { display: flex; align-items: center; gap: 12px; }
.identity-cell img, .level-dot { width: 34px; height: 34px; flex: none; border-radius: 50%; object-fit: cover; }
.identity-cell strong, .identity-cell span { display: block; }
.identity-cell span { margin-top: 3px; font-size: 12px; }
.editor-form { padding-top: 8px; }
.form-tip { margin-top: 6px; color: #8c8c8c; font-size: 12px; }
.color-field { display: grid; grid-template-columns: 42px 1fr; gap: 10px; }
.native-color { width: 42px; height: 32px; padding: 2px; border: 1px solid #d9d9d9; border-radius: 6px; background: #fff; }
.preset-colors { display: flex; gap: 8px; margin-top: 10px; }
.preset-colors button { width: 22px; height: 22px; padding: 0; border: 2px solid transparent; border-radius: 50%; cursor: pointer; }
.preset-colors button.active { border-color: #fff; box-shadow: 0 0 0 2px #1677ff; }
@media (max-width: 767px) { .level-page { padding: 16px; } .page-heading { align-items: flex-start; flex-direction: column; } }
</style>
