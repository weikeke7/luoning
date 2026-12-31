<template>
  <div class="content-breadcrumb">
    <a-breadcrumb class="breadcrumb">
      <a-breadcrumb-item><home-outlined /></a-breadcrumb-item>
      <template v-for="(item, index) in route.matched" key="index">
        <a-breadcrumb-item v-if="item.name != 'Layout'">{{ item.meta.title }}</a-breadcrumb-item>
      </template>
    </a-breadcrumb>
  </div>
</template>

<script setup>
import { useRoute } from 'vue-router'
import { HomeOutlined } from '@ant-design/icons-vue'

const route = useRoute()

</script>

<style lang="less" scoped>
.content-breadcrumb {
  margin-bottom: 20px;
}

.breadcrumb {
  :deep(.ant-breadcrumb-link) {
    color: #616161;

    &:hover {
      color: @primary-color;
    }
  }

  :deep(.ant-breadcrumb-separator) {
    color: #8c8c8c;
  }
}
</style>