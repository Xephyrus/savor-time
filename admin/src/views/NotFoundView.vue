<script setup lang="ts">
import { ElButton } from 'element-plus'
</script>

<template>
  <div class="not-found">
    <p class="eyebrow">404 · Lost in SavorTime</p>
    <h1>这桌没有这道菜。</h1>
    <p class="muted">你访问的页面不存在，回到工作台继续吧。</p>
    <el-button type="primary" @click="$router.push('/dashboard')">
      返回项目概览
    </el-button>
  </div>
</template>

<style scoped>
.not-found {
  display: grid;
  min-height: 100vh;
  place-content: center;
  justify-items: start;
  gap: var(--space-3);
  padding: var(--space-8);
}

h1 {
  margin: 0;
  font-family: var(--font-sans);
  font-size: clamp(32px, 5vw, 64px);
}

.muted {
  margin: 0 0 var(--space-3);
}
</style>
