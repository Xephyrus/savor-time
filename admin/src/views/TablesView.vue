<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Grid } from '@element-plus/icons-vue'
import {
  ElButton,
  ElDialog,
  ElForm,
  ElFormItem,
  ElIcon,
  ElMessage,
  ElOption,
  ElScrollbar,
  ElSelect,
} from 'element-plus'
import {
  cleanStoreTable,
  fetchStoreTables,
  mergeStoreTable,
  openStoreTable,
  transferStoreTable,
} from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type { StoreTable } from '@/types/admin'

const auth = useAuthStore()
const tables = ref<StoreTable[]>([])
const loading = ref(false)
const errorMessage = ref('')
const cleaningId = ref<number | null>(null)
const openingId = ref<number | null>(null)
const actionDialogVisible = ref(false)
const actionMode = ref<'transfer' | 'merge'>('transfer')
const actionSource = ref<StoreTable | null>(null)
const targetTableId = ref<number | undefined>(undefined)
const actionSubmitting = ref(false)

const summary = computed(() => ({
  total: tables.value.length,
  free: tables.value.filter((table) => table.status === 0).length,
  occupied: tables.value.filter((table) => table.status === 1).length,
  cleaning: tables.value.filter((table) => table.status === 2).length,
}))

const actionCandidates = computed(() => {
  const source = actionSource.value
  if (!source) {
    return []
  }

  return tables.value.filter((table) => {
    if (table.id === source.id) {
      return false
    }

    return actionMode.value === 'transfer'
      ? table.status === 0
      : table.status === 1 && table.current_order_id === null
  })
})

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

async function openTable(table: StoreTable) {
  if (openingId.value !== null) {
    return
  }

  openingId.value = table.id

  try {
    await openStoreTable(table.id)
    ElMessage.success(`桌台 ${table.table_no} 已开台`)
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '开台失败，请稍后重试')
  } finally {
    openingId.value = null
  }
}

function showAction(table: StoreTable, mode: 'transfer' | 'merge') {
  const candidates = tables.value.filter((item) => {
    if (item.id === table.id) {
      return false
    }

    return mode === 'transfer'
      ? item.status === 0
      : item.status === 1 && item.current_order_id === null
  })

  if (candidates.length === 0) {
    ElMessage.warning(
      mode === 'transfer'
        ? '没有可用的空闲桌台用于转台'
        : '没有已开台且尚未下单的桌台可用于并台',
    )
    return
  }

  actionSource.value = table
  actionMode.value = mode
  targetTableId.value = candidates[0]?.id
  actionDialogVisible.value = true
}

async function submitAction() {
  const source = actionSource.value
  const target = targetTableId.value

  if (!source || !target || actionSubmitting.value) {
    return
  }

  actionSubmitting.value = true

  try {
    if (actionMode.value === 'transfer') {
      await transferStoreTable(source.id, target)
      ElMessage.success(`桌台 ${source.table_no} 已转台`)
    } else {
      await mergeStoreTable(source.id, target)
      ElMessage.success(`桌台 ${source.table_no} 已并台`)
    }
    actionDialogVisible.value = false
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '桌台操作失败，请稍后重试')
  } finally {
    actionSubmitting.value = false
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
      <el-button class="refresh-button" :loading="loading" @click="load">刷新桌台</el-button>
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
      <span class="state-mark" aria-hidden="true"><el-icon :size="22"><Grid /></el-icon></span>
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
          <span v-if="table.status === 0" class="table-note">可开台接待</span>
          <span v-else-if="table.status === 1" class="table-note">
            {{ table.current_order_id !== null ? '订单进行中' : '已开台 · 等待顾客下单' }}
          </span>
          <span v-else class="table-note">餐具待清理</span>
          <div class="table-buttons">
            <el-button
              v-if="table.status === 0 && auth.can('tables.manage')"
              size="small"
              :loading="openingId === table.id"
              @click="openTable(table)"
            >
              开台
            </el-button>
            <template v-if="table.status === 1 && table.current_order_id !== null && auth.can('tables.manage')">
              <el-button size="small" @click="showAction(table, 'transfer')">转台</el-button>
              <el-button size="small" @click="showAction(table, 'merge')">并台</el-button>
            </template>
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
        </div>
      </article>
    </div>

    <el-dialog
      v-model="actionDialogVisible"
      :title="actionMode === 'transfer' ? '转台' : '并台'"
      width="min(480px, 94vw)"
      align-center
      :close-on-click-modal="false"
    >
      <el-scrollbar class="dialog-body-scroll" max-height="60vh">
        <div v-if="actionSource" class="action-summary">
          <span>源桌台</span>
          <strong>{{ actionSource.table_no }}</strong>
          <small>{{ actionSource.area_name || '未分区' }} · {{ actionSource.capacity }} 人桌</small>
        </div>
        <el-form label-position="top">
          <el-form-item :label="actionMode === 'transfer' ? '目标空闲桌台' : '目标已开台桌台'">
            <el-select v-model="targetTableId" style="width: 100%">
              <el-option
                v-for="item in actionCandidates"
                :key="item.id"
                :label="`${item.table_no}${item.area_name ? ' · ' + item.area_name : ''}（${item.capacity} 人）`"
                :value="item.id"
              />
            </el-select>
          </el-form-item>
        </el-form>
        <p class="action-hint">
          {{
            actionMode === 'transfer'
              ? '转台后，原桌台自动进入待清台，目标桌台承接当前订单。'
              : '并台仅支持将源桌台订单并入已开台且尚未下单的目标桌台；原桌台进入待清台。'
          }}
        </p>
      </el-scrollbar>
      <template #footer>
        <el-button @click="actionDialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="actionSubmitting" @click="submitAction">
          {{ actionMode === 'transfer' ? '确认转台' : '确认并台' }}
        </el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.tables-page {
  display: grid;
  gap: var(--space-5);
}

.page-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-5);
}

.page-heading h2 {
  margin: 0;
  font-family: var(--font-sans);
  font-size: clamp(28px, 3vw, 38px);
  letter-spacing: -0.02em;
}

.heading-desc {
  margin: var(--space-2) 0 0;
  color: var(--ink-soft);
  font-size: 13px;
}

.summary-strip {
  display: grid;
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: var(--surface);
  grid-template-columns: repeat(4, minmax(0, 1fr));
}

.summary-cell {
  display: grid;
  gap: var(--space-2);
  padding: var(--space-5) var(--space-6);
  border-left: 1px solid var(--line);
}

.summary-cell:first-child {
  border-left: 0;
}

.summary-cell span {
  display: flex;
  align-items: center;
  gap: var(--space-1);
  color: var(--ink-muted);
  font-size: 12px;
}

.summary-cell strong {
  font-family: var(--font-sans);
  font-size: 27px;
  line-height: 1;
}

.dot {
  display: inline-block;
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--brand-light);
}

.dot.occupied {
  background: var(--accent);
}

.dot.cleaning {
  background: var(--warning);
}

.error-box {
  margin: 0;
  padding: var(--space-3) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 10px;
  color: var(--brand-dark);
  background: var(--brand-soft);
  font-size: 13px;
}

.table-grid {
  display: grid;
  gap: var(--space-3);
  grid-template-columns: repeat(auto-fill, minmax(226px, 1fr));
}

.table-card {
  display: flex;
  min-height: 157px;
  flex-direction: column;
  padding: var(--space-5) var(--space-5) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 15px;
  background: var(--surface);
  box-shadow: var(--shadow-sm);
}

.table-card.occupied {
  border-color: var(--line-strong);
  background: var(--surface);
}

.table-card.cleaning {
  border-color: var(--warning);
  background: var(--warning-soft);
}

.table-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-2);
}

.table-no {
  color: var(--ink);
  font-family: var(--font-sans);
  font-size: 27px;
  font-weight: 700;
  letter-spacing: -0.02em;
}

.table-pill {
  padding: var(--space-1) var(--space-2);
  border-radius: 999px;
  color: var(--brand);
  background: var(--brand-soft);
  font-size: var(--text-xs);
}

.occupied .table-pill {
  color: var(--danger);
  background: var(--accent-soft);
}

.cleaning .table-pill {
  color: var(--accent-dark);
  background: var(--warning-soft);
}

.table-info {
  display: flex;
  gap: var(--space-2) var(--space-3);
  margin-top: var(--space-2);
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.table-action {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-2);
  margin-top: auto;
  padding-top: var(--space-4);
}

.table-note {
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.state-panel {
  display: grid;
  justify-items: center;
  gap: var(--space-2);
  padding: var(--space-10) var(--space-5);
  border: 1px dashed var(--line);
  border-radius: 15px;
  color: var(--ink-muted);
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
  color: var(--accent);
  background: var(--accent-soft);
}

.state-panel strong {
  color: var(--ink-soft);
  font-size: 14px;
}

.state-panel p {
  margin: 0;
  font-size: 12px;
}

.table-buttons {
  display: flex;
  flex: 0 0 auto;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--space-1);
}

.table-buttons :deep(.el-button + .el-button) {
  margin-left: 0;
}

.action-summary {
  display: flex;
  align-items: baseline;
  gap: var(--space-2);
  margin-bottom: var(--space-4);
  padding: var(--space-3) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 10px;
  color: var(--ink-muted);
  background: var(--accent-soft);
  font-size: 12px;
}

.action-summary strong {
  color: var(--ink);
  font-family: var(--font-sans);
  font-size: 22px;
}

.action-summary small {
  margin-left: auto;
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.action-hint {
  margin: 0;
  padding: var(--space-2) var(--space-3);
  border-left: 2px solid var(--accent);
  border-radius: 0 7px 7px 0;
  color: var(--ink-soft);
  background: var(--accent-soft);
  font-size: 12px;
  line-height: 1.75;
}

@media (max-width: 760px) {
  .summary-strip {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .summary-cell:nth-child(3) {
    border-left: 0;
  }

  .summary-cell:nth-child(n + 3) {
    border-top: 1px solid var(--line);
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
