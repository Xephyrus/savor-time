<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { cleanStoreTable, fetchStoreTables } from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type { StoreTable } from '@/types/admin'

const auth = useAuthStore()
const tables = ref<StoreTable[]>([])
const loading = ref(false)
const errorMessage = ref('')
const cleaningId = ref<number | null>(null)

const summary = computed(() => ({
  total: tables.value.length,
  free: tables.value.filter((table) => table.status === 0).length,
  occupied: tables.value.filter((table) => table.status === 1).length,
  cleaning: tables.value.filter((table) => table.status === 2).length,
}))

function tableTone(status: number): string {
  return status === 0 ? 'free' : status === 1 ? 'occupied' : 'cleaning'
}

async function load() {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    const result = await fetchStoreTables(storeId)
    tables.value = result.items
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '桌台列表加载失败'
  } finally {
    loading.value = false
  }
}

async function clean(table: StoreTable) {
  if (cleaningId.value !== null) {
    return
  }

  cleaningId.value = table.id

  try {
    await cleanStoreTable(table.id)
    ElMessage.success(`桌台 ${table.table_no} 已清台`)
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '清台失败，请稍后重试')
  } finally {
    cleaningId.value = null
  }
}

watch(
  () => auth.currentStoreId,
  () => {
    tables.value = []
    void load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="tables-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">Floor / TABLES</p>
        <h2>桌台管理</h2>
        <p class="heading-desc">查看桌台占用与待清台状态，用餐结束后及时清台。</p>
      </div>
      <el-button :loading="loading" @click="load">刷新桌台</el-button>
    </section>

    <section class="summary-strip">
      <div class="summary-cell">
        <span>全部桌台</span>
        <strong>{{ summary.total }}</strong>
      </div>
      <div class="summary-cell">
        <span><i class="dot free"></i>空闲</span>
        <strong>{{ summary.free }}</strong>
      </div>
      <div class="summary-cell">
        <span><i class="dot occupied"></i>占用</span>
        <strong>{{ summary.occupied }}</strong>
      </div>
      <div class="summary-cell">
        <span><i class="dot cleaning"></i>待清台</span>
        <strong>{{ summary.cleaning }}</strong>
      </div>
    </section>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <div v-if="loading && tables.length === 0" class="state-panel">正在读取桌台…</div>
    <div v-else-if="tables.length === 0" class="state-panel">
      <span class="state-mark">桌</span>
      <strong>当前门店还没有桌台</strong>
      <p>桌台基础数据准备好后，会在这里按状态展示。</p>
    </div>
    <div v-else v-loading="loading" class="table-grid">
      <article
        v-for="table in tables"
        :key="table.id"
        class="table-card"
        :class="tableTone(table.status)"
      >
        <header class="table-head">
          <span class="table-no">{{ table.table_no }}</span>
          <span class="table-pill">{{ table.status_label }}</span>
        </header>
        <div class="table-info">
          <span>{{ table.area_name || '未分区' }}</span>
          <span>{{ table.capacity }} 人桌</span>
        </div>
        <div class="table-action">
          <span v-if="table.status === 0" class="table-note">可接待新客人</span>
          <span v-else-if="table.status === 1" class="table-note">订单进行中</span>
          <span v-else class="table-note">餐具待清理</span>
          <el-button
            v-if="table.status === 2 && auth.can('tables.clean')"
            type="primary"
            size="small"
            :loading="cleaningId === table.id"
            @click="clean(table)"
          >
            清台
          </el-button>
        </div>
      </article>
    </div>
  </div>
</template>

<style scoped>
.tables-page {
  display: grid;
  gap: 20px;
}

.page-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 20px;
}

.page-heading h2 {
  margin: 0;
  font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;
  font-size: clamp(28px, 3vw, 38px);
  letter-spacing: -0.02em;
}

.heading-desc {
  margin: 10px 0 0;
  color: #887668;
  font-size: 13px;
}

.summary-strip {
  display: grid;
  overflow: hidden;
  border: 1px solid #e9ded2;
  border-radius: 14px;
  background: rgba(255, 253, 249, 0.88);
  grid-template-columns: repeat(4, minmax(0, 1fr));
}

.summary-cell {
  display: grid;
  gap: 10px;
  padding: 19px 23px;
  border-left: 1px solid #eee3d8;
}

.summary-cell:first-child {
  border-left: 0;
}

.summary-cell span {
  display: flex;
  align-items: center;
  gap: 6px;
  color: #897668;
  font-size: 12px;
}

.summary-cell strong {
  font-family: Georgia, serif;
  font-size: 27px;
  line-height: 1;
}

.dot {
  display: inline-block;
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #7ca08a;
}

.dot.occupied {
  background: #e2824d;
}

.dot.cleaning {
  background: #d6a72f;
}

.error-box {
  margin: 0;
  padding: 12px 16px;
  border: 1px solid #f0cabc;
  border-radius: 10px;
  color: #aa4627;
  background: #fff4ec;
  font-size: 13px;
}

.table-grid {
  display: grid;
  gap: 14px;
  grid-template-columns: repeat(auto-fill, minmax(226px, 1fr));
}

.table-card {
  display: flex;
  min-height: 157px;
  flex-direction: column;
  padding: 19px 20px 16px;
  border: 1px solid #e5d8ca;
  border-radius: 15px;
  background: #fffdf9;
  box-shadow: 0 8px 20px rgba(70, 50, 36, 0.03);
}

.table-card.occupied {
  border-color: #ebd0bd;
  background: #fffaf4;
}

.table-card.cleaning {
  border-color: #eadbb5;
  background: #fffdf3;
}

.table-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.table-no {
  color: #332318;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 27px;
  font-weight: 700;
  letter-spacing: -0.02em;
}

.table-pill {
  padding: 4px 8px;
  border-radius: 999px;
  color: #46705a;
  background: #eaf3eb;
  font-size: 10px;
}

.occupied .table-pill {
  color: #a44c25;
  background: #ffeadc;
}

.cleaning .table-pill {
  color: #8a6213;
  background: #fff1ca;
}

.table-info {
  display: flex;
  gap: 8px 13px;
  margin-top: 10px;
  color: #968374;
  font-size: 11px;
}

.table-action {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-top: auto;
  padding-top: 16px;
}

.table-note {
  color: #a08d7d;
  font-size: 11px;
}

.state-panel {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 64px 20px;
  border: 1px dashed #e4d6c5;
  border-radius: 15px;
  color: #958274;
  background: rgba(255, 253, 249, 0.66);
  font-size: 13px;
  text-align: center;
}

.state-mark {
  display: grid;
  width: 50px;
  height: 50px;
  place-items: center;
  border-radius: 50%;
  color: #ca9b78;
  background: #fff1e2;
  font-family: Georgia, serif;
  font-size: 20px;
}

.state-panel strong {
  color: #6f5b4b;
  font-size: 14px;
}

.state-panel p {
  margin: 0;
  font-size: 12px;
}

@media (max-width: 760px) {
  .summary-strip {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .summary-cell:nth-child(3) {
    border-left: 0;
  }

  .summary-cell:nth-child(n + 3) {
    border-top: 1px solid #eee3d8;
  }

  .page-heading {
    align-items: center;
  }

  .heading-desc {
    max-width: 230px;
    line-height: 1.7;
  }
}
</style>
