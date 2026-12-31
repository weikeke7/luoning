<template>
  <div>
    <a-form
      ref="formRef"
      name="advanced_search"
      class="ant-advanced-search-form"
      :model="formData"
      @finish="handleSearch"
    >
      <a-row :gutter="24">
        <template v-for="(field, index) in fields" :key="field.prop">
          <a-col v-show="isExpanded || index < maxFirstRowItems" :span="field.span || 8">
            <a-form-item :name="field.prop" :label="field.label">
              <a-select
                v-if="field.type === 'select'"
                v-model:value="formData[field.prop]"
                :placeholder="field.placeholder || '请选择'"
                allow-clear
                v-bind="field.componentProps || {}"
              >
                <a-select-option
                  v-for="option in field.options || []"
                  :key="option.value"
                  :value="option.value"
                >
                  {{ option.label }}
                </a-select-option>
              </a-select>

              <a-range-picker
                v-else-if="field.type === 'daterange'"
                v-model:value="formData[field.prop]"
                format="YYYY-MM-DD"
                value-format="YYYY-MM-DD"
                v-bind="field.componentProps || {}"
              />

              <a-input
                v-else
                v-model:value="formData[field.prop]"
                :placeholder="field.placeholder || '请输入'"
                allow-clear
                v-bind="field.componentProps || {}"
              />
            </a-form-item>
          </a-col>
        </template>
      </a-row>
      <a-row>
        <a-col :span="24" style="text-align: right">
          <a-button type="primary" html-type="submit" :loading="loading">
            搜索
          </a-button>
          <a-button style="margin: 0 8px" @click="handleReset">
            重置
          </a-button>
          <a v-if="hasExpandableFields" style="font-size: 12px" @click="toggleExpand">
            <template v-if="isExpanded">
              <UpOutlined />
            </template>
            <template v-else>
              <DownOutlined />
            </template>
            {{ isExpanded ? '收起' : '展开' }}
          </a>
        </a-col>
      </a-row>
    </a-form>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { DownOutlined, UpOutlined } from '@ant-design/icons-vue'

const props = defineProps({
  searchForm: {
    type: Object,
    default: () => ({})
  },
  searchFields: {
    type: Array,
    default: () => []
  },
  loading: {
    type: Boolean,
    default: false
  },
  maxFirstRowItems: {
    type: Number,
    default: 6
  }
})

const emit = defineEmits(['search', 'reset'])

const isExpanded = ref(false)
const formRef = ref()
const formData = ref({})

const fields = computed(() => props.searchFields)
const hasExpandableFields = computed(() => props.searchFields.length > props.maxFirstRowItems)

watch(
  [() => props.searchForm, () => props.searchFields],
  () => {
    formData.value = createFormData()
  },
  { deep: true, immediate: true }
)

function createFormData() {
  const nextFormData = {}

  props.searchFields.forEach((field) => {
    if (Object.prototype.hasOwnProperty.call(props.searchForm, field.prop)) {
      nextFormData[field.prop] = cloneValue(props.searchForm[field.prop])
      return
    }

    nextFormData[field.prop] = resolveDefaultValue(field)
  })

  return nextFormData
}

function resolveDefaultValue(field) {
  if (Object.prototype.hasOwnProperty.call(field, 'defaultValue')) {
    return cloneValue(field.defaultValue)
  }

  if (field.type === 'daterange') {
    return []
  }

  if (field.type === 'select') {
    return undefined
  }

  return ''
}

function cloneValue(value) {
  return Array.isArray(value) ? [...value] : value
}

function cleanFormData(source) {
  const payload = {}

  Object.entries(source).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '') {
      return
    }

    if (Array.isArray(value) && value.length === 0) {
      return
    }

    payload[key] = Array.isArray(value) ? [...value] : value
  })

  return payload
}

function handleSearch() {
  emit('search', cleanFormData(formData.value))
}

function handleReset() {
  formRef.value?.resetFields()
  const resetData = createFormData()
  formData.value = resetData
  emit('reset', cleanFormData(resetData))
}

function toggleExpand() {
  isExpanded.value = !isExpanded.value
}
</script>

<style scoped>
.ant-advanced-search-form {
  max-width: none;
  background: #fff;
  padding: 24px;
  border-radius: 8px;
  box-shadow: 2px 0 8px #f5f5f5;
  margin-bottom: 16px;
}

[data-theme='dark'] .ant-advanced-search-form {
  background: rgba(255, 255, 255, 0.04);
  border: 1px solid #434343;
  padding: 24px;
  border-radius: 2px;
}
</style>
