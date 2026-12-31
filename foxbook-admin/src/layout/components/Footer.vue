<template>
  <div class="footer">
    <p>© 2025-{{ currentYear }} 云喵软件开发工作室 版权所有</p>
  </div>
</template>

<script setup>
// Footer组件 - 全局页脚
const currentYear = new Date().getFullYear()
</script>

<style lang="less" scoped>
.footer {
  padding: 24px;
  text-align: center;
  border-top: 1px solid #e8e8e8;
  margin-top: 32px;
  
  p {
    margin: 0;
    font-size: 14px;
    color: #8c8c8c;
    line-height: 1.5;
  }
}
</style>
