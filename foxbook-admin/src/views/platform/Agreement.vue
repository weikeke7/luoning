<template>
    <a-tabs v-model:activeKey="activeId" @change="handleAgreementChange">
        <a-tab-pane key="1" tab="用户协议"></a-tab-pane>
        <a-tab-pane key="2" tab="隐私政策"></a-tab-pane>
    </a-tabs>
    <a-input style="margin-bottom: 20px;" v-model:value="title" placeholder="请填写协议标题"></a-input>
    <a-spin :spinning="loading">
        <div style="border: 1px solid #ccc">
            <Toolbar style="border-bottom: 1px solid #ccc" :editor="editorRef" :defaultConfig="toolbarConfig"
                :mode="mode" />
            <Editor style="height: 500px; overflow-y: hidden;" v-model="valueHtml" :defaultConfig="editorConfig"
                :mode="mode" @onCreated="handleCreated" />
        </div>
        <a-button type="primary" style="margin-top: 20px;" :loading="saveLoading" :disabled="loading"
            @click="onSubmit">保存</a-button>
    </a-spin>
</template>
<script setup>
import '@wangeditor/editor/dist/css/style.css' // 引入 css
import { onBeforeUnmount, ref, shallowRef, onMounted } from 'vue'
import { Editor, Toolbar } from '@wangeditor/editor-for-vue'
import { baseAPI } from '@/api/api.js'
import { message } from 'ant-design-vue'

// 编辑器实例，必须用 shallowRef
const editorRef = shallowRef()

// 内容 HTML
const valueHtml = ref('')
const title = ref('')
const id = ref('')
const activeId = ref('1')
const saveLoading = ref(false)
const loading = ref(false)

function loadAgreement() {
    const requestedId = activeId.value
    id.value = requestedId
    title.value = ''
    valueHtml.value = ''
    loading.value = true
    baseAPI.get('agreement/getAgreement', {
        id: requestedId
    }).then(function (response) {
        // 快速切换标签时丢弃旧请求的响应，避免协议内容串页
        if (requestedId !== activeId.value) return
        if (response && response.result) {
            const data = response.result
            id.value = data.id || requestedId
            title.value = data.title || ''
            valueHtml.value = data.content || ''
        }
    })
        .catch(function (error) {
            message.error('加载失败：' + (error?.message || '未知错误'))
        })
        .finally(function () {
            loading.value = false
        })
}

function handleAgreementChange() {
    loadAgreement()
}

const toolbarConfig = {}
const editorConfig = { placeholder: '请输入内容...' }
const mode = 'default'

// 组件销毁时，也及时销毁编辑器
onBeforeUnmount(() => {
    const editor = editorRef.value
    if (editor == null) return
    editor.destroy()
})

const handleCreated = (editor) => {
    editorRef.value = editor // 记录 editor 实例，重要！
}

function onSubmit() {
    if (!title.value || !title.value.trim()) {
        message.warning('请填写标题')
        return
    }
    if (!valueHtml.value || !valueHtml.value.trim()) {
        message.warning('请填写内容')
        return
    }

    saveLoading.value = true
    const payload = {
        id: activeId.value,
        title: title.value.trim(),
        content: valueHtml.value
    }

    baseAPI.post('agreement/saveAgreement', payload)
        .then(function (response) {
            if (response.code === 200) {
                message.success('保存成功')
            }
        }).finally(function () {
            saveLoading.value = false
        })
}

onMounted(() => {
    loadAgreement()
})
</script>
