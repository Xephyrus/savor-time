<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
  ElButton,
  ElDialog,
  ElInput,
  ElMessage,
  ElPagination,
  ElScrollbar,
} from 'element-plus'
import {
  closeStoreShift,
  fetchCurrentShift,
  fetchStoreShifts,
  openStoreShift,
} from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type { StoreShift } from '@/types/admin'
import { formatDateTime, formatMoney } from '@/utils/format'

const auth = useAuthStore()
const current = ref<StoreShift | null>(null)
const shifts = ref<StoreShift[]>([])
const total = ref(0)
const page = ref(1)
const perPage = 10
const loading = ref(false)
const errorMessage = ref('')
const actionLoading = ref(false)
const openingNote = ref('')
const closeDialogVisible = ref(false)
const closingNote = ref('')

const currentSummary = computed(() => current.value?.summary ?? null)

async function load() {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    const [currentResult, historyResult] = await Promise.all([
      fetchCurrentShift(storeId),
      fetchStoreShifts(storeId, { page: page.value, per_page: perPage }),
    ])
    current.value = currentResult
    shifts.value = historyResult.items
    total.value = historyResult.total
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '交接班数据加载失败'
  } finally {
    loading.value = false
  }
}

async function startShift() {
  if (actionLoading.value) {
    return
  }

  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  actionLoading.value = true

  try {
    await openStoreShift(storeId, openingNote.value.trim() || undefined)
    openingNote.value = ''
    ElMessage.success('交接班已开始，当班流水开始记录')
    page.value = 1
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '开始交接班失败')
  } finally {
    actionLoading.value = false
  }
}

function openCloseDialog() {
  closingNote.value = ''
  closeDialogVisible.value = true
}

async function submitCloseShift() {
  if (actionLoading.value || !current.value) {
    return
  }

  actionLoading.value = true

  try {
    await closeStoreShift(current.value.id, closingNote.value.trim() || undefined)
    closeDialogVisible.value = false
    ElMessage.success('交接班已结束，当班流水已保存')
    page.value = 1
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '结束交接班失败')
  } finally {
    actionLoading.value = false
  }
}

function changePage(nextPage: number) {
  page.value = nextPage
  void load()
}

function timeText(value: string | null): string {
  return value ? formatDateTime(value) : '—'
}

watch(
  () => auth.currentStoreId,
  () => {
    page.value = 1
    current.value = null
    shifts.value = []
    void load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="shifts-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">OPERATIONS / SHIFTS</p>
        <h2>交接班</h2>
        <p class="heading-desc">
          开启当班后记录本班次的订单与实收流水；结束交接班时保存一份当班汇总快照，方便店长核对。
        </p>
      </div>
      <el-button :loading="loading" @click="load">刷新</el-button>
    </section>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <section v-if="current && currentSummary" v-loading="loading" class="current-card">
      <div class="current-top">
        <div class="current-identity">
          <span class="status-dot"></span>
          <div>
            <p class="eyebrow">CURRENT SHIFT</p>
            <h3>{{ current.opened_by?.name || '门店员工' }} 的当班</h3>
            <p class="current-time">开始于 {{ timeText(current.opened_at) }}</p>
          </div>
        </div>
        <div class="current-actions">
          <span class="status-pill">当班中</span>
          <el-button type="primary" @click="openCloseDialog">结束交接班</el-button>
        </div>
      </div>

      <div class="metric-grid">
        <div class="metric">
          <span class="metric-label">当班支付订单</span>
          <strong>{{ currentSummary.orders_count }}</strong>
          <small>已完成 {{ currentSummary.completed_orders_count }} 单</small>
        </div>
        <div class="metric">
          <span class="metric-label">实收金额</span>
          <strong>{{ formatMoney(currentSummary.paid_amount) }}</strong>
          <small>本班次支付的订单</small>
        </div>
        <div class="metric">
          <span class="metric-label">退款金额</span>
          <strong>{{ formatMoney(currentSummary.refund_amount) }}</strong>
          <small>本班次订单累计退款</small>
        </div>
        <div class="metric highlight">
          <span class="metric-label">当班净额</span>
          <strong>{{ formatMoney(currentSummary.net_amount) }}</strong>
          <small>实收 − 退款</small>
        </div>
      </div>

      <div v-if="current.opening_note" class="note-box">
        <span>开班备注</span>
        <p>{{ current.opening_note }}</p>
      </div>
    </section>

    <section v-else v-loading="loading" class="start-card">
      <div class="start-copy">
        <p class="eyebrow">START SHIFT</p>
        <h3>当前没有进行中的交接班</h3>
        <p>开始后，本班次的支付与退款会汇总到当班快照；同一门店同一时间只能有一个当班。</p>
      </div>
      <div class="start-form">
        <el-input
          v-model="openingNote"
          maxlength="255"
          clearable
          placeholder="开班备注（选填，例如：早班 / 前台小李）"
        />
        <el-button type="primary" :loading="actionLoading" @click="startShift">开始交接班</el-button>
      </div>
    </section>

    <section class="history-section">
      <div class="section-heading">
        <div>
          <p class="eyebrow">SHIFT HISTORY</p>
          <h3>历史交接记录</h3>
        </div>
        <span class="total-note">共 {{ total }} 条</span>
      </div>

      <div v-if="loading && shifts.length === 0" class="state-panel">正在读取交接班记录…</div>
      <div v-else-if="shifts.length === 0" class="state-panel">还没有交接班记录，开始第一班吧。</div>
      <div v-else class="shift-list">
        <article v-for="shift in shifts" :key="shift.id" class="shift-card">
          <div class="shift-head">
            <div class="shift-who">
              <strong>{{ shift.opened_by?.name || '—' }}</strong>
              <span>→</span>
              <strong>{{ shift.closed_by?.name || '未结束' }}</strong>
              <span class="status-pill" :class="{ open: shift.status === 1 }">{{ shift.status_label }}</span>
            </div>
            <div class="shift-time">
              {{ timeText(shift.opened_at) }} 至 {{ timeText(shift.closed_at) }}
            </div>
          </div>
          <div class="shift-metrics">
            <span>订单 <b>{{ shift.summary.orders_count }}</b></span>
            <span>实收 <b>{{ formatMoney(shift.summary.paid_amount) }}</b></span>
            <span>退款 <b>{{ formatMoney(shift.summary.refund_amount) }}</b></span>
            <span>净额 <b>{{ formatMoney(shift.summary.net_amount) }}</b></span>
          </div>
          <div v-if="shift.opening_note || shift.closing_note" class="shift-notes">
            <p v-if="shift.opening_note"><span>开班备注</span>{{ shift.opening_note }}</p>
            <p v-if="shift.closing_note"><span>交班备注</span>{{ shift.closing_note }}</p>
          </div>
        </article>
      </div>

      <div v-if="total > perPage" class="pagination-row">
        <el-pagination
          background
          layout="prev, pager, next"
          :current-page="page"
          :page-size="perPage"
          :total="total"
          @current-change="changePage"
        />
      </div>
    </section>

    <el-dialog
      v-model="closeDialogVisible"
      title="结束交接班"
      width="min(480px, 94vw)"
      align-center
      :close-on-click-modal="false"
    >
      <template v-if="current && currentSummary">
        <el-scrollbar class="dialog-body-scroll" max-height="60vh">
          <p class="dialog-hint">
            本次当班共 {{ currentSummary.orders_count }} 笔支付订单，实收 {{ formatMoney(currentSummary.paid_amount) }}，
            退款 {{ formatMoney(currentSummary.refund_amount) }}，净额 {{ formatMoney(currentSummary.net_amount) }}。
            结束后会保存当班快照，不能再次修改。
          </p>
          <el-input
            v-model="closingNote"
            type="textarea"
            :rows="4"
            maxlength="255"
            show-word-limit
            placeholder="交班备注（选填，例如：现金已交接 / 下一班注意库存）"
          />
        </el-scrollbar>
      </template>
      <template #footer>
        <el-button @click="closeDialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="actionLoading" @click="submitCloseShift">确认结束</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.shifts-page {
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
  font-size: clamp(28px, 3vw, 38px);
  letter-spacing: -0.02em;
}

.heading-desc {
  margin: var(--space-2) 0 0;
  color: var(--ink-soft);
  font-size: 13px;
  line-height: 1.7;
}

.error-box {
  margin: 0;
  padding: var(--space-3) var(--space-4);
  border: 1px solid #f0cabc;
  border-radius: 10px;
  color: #aa4627;
  background: #fff4ec;
  font-size: 13px;
}

.current-card,
.start-card,
.history-section {
  padding: var(--space-6);
  border: 1px solid var(--line);
  border-radius: 16px;
  background: var(--surface);
}

.current-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-5);
}

.current-identity {
  display: flex;
  align-items: flex-start;
  gap: var(--space-3);
}

.status-dot {
  width: 10px;
  height: 10px;
  margin-top: var(--space-2);
  flex: 0 0 auto;
  border-radius: 50%;
  background: #2f9b65;
  box-shadow: 0 0 0 4px rgba(47, 155, 101, 0.12);
}

.current-identity h3,
.start-copy h3,
.section-heading h3 {
  margin: 0;
  font-size: 22px;
}

.current-time {
  margin: var(--space-1) 0 0;
  color: var(--ink-soft);
  font-size: 12px;
}

.current-actions {
  display: flex;
  align-items: center;
  gap: var(--space-2);
}

.status-pill {
  padding: var(--space-1) var(--space-2);
  border: 1px solid #c7dfd0;
  border-radius: 999px;
  color: #287251;
  background: #edf8f1;
  font-size: 12px;
  white-space: nowrap;
}

.status-pill.open {
  border-color: #d7e5da;
  color: var(--brand);
  background: #edf7f0;
}

.metric-grid {
  display: grid;
  gap: var(--space-3);
  grid-template-columns: repeat(4, minmax(0, 1fr));
  margin-top: var(--space-6);
}

.metric {
  display: grid;
  gap: var(--space-1);
  padding: var(--space-4) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 12px;
  background: #fbfcfb;
}

.metric.highlight {
  border-color: #b8d6c3;
  background: var(--brand-soft);
}

.metric-label {
  color: var(--ink-soft);
  font-size: 12px;
}

.metric strong {
  color: var(--ink);
  font-size: 24px;
  line-height: 1.2;
}

.metric small {
  color: var(--ink-muted);
  font-size: 12px;
}

.note-box {
  margin-top: var(--space-4);
  padding: var(--space-3) var(--space-3);
  border-left: 3px solid var(--accent);
  border-radius: 0 8px 8px 0;
  background: #fbf6e9;
  font-size: 12px;
}

.note-box span {
  color: var(--accent-dark);
  font-weight: 600;
}

.note-box p {
  margin: var(--space-1) 0 0;
  color: var(--ink-soft);
  line-height: 1.7;
}

.start-card {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-6);
}

.start-copy p:last-child {
  max-width: 620px;
  margin: var(--space-2) 0 0;
  color: var(--ink-soft);
  font-size: 13px;
  line-height: 1.8;
}

.start-form {
  display: grid;
  flex: 0 0 min(340px, 100%);
  gap: var(--space-2);
}

.section-heading {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: var(--space-4);
  margin-bottom: var(--space-4);
}

.total-note {
  color: var(--ink-muted);
  font-size: 12px;
  white-space: nowrap;
}

.state-panel {
  padding: var(--space-8) var(--space-5);
  border: 1px dashed var(--line);
  border-radius: 12px;
  color: var(--ink-soft);
  font-size: 13px;
  text-align: center;
}

.shift-list {
  display: grid;
  gap: var(--space-3);
}

.shift-card {
  padding: var(--space-4) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 12px;
  background: #fbfcfb;
}

.shift-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-4);
}

.shift-who {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: var(--space-2);
  color: var(--ink-soft);
  font-size: 13px;
}

.shift-who strong {
  color: var(--ink);
}

.shift-time {
  color: var(--ink-muted);
  font-size: 12px;
}

.shift-metrics {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2) var(--space-5);
  margin-top: var(--space-3);
  color: var(--ink-soft);
  font-size: 12px;
}

.shift-metrics b {
  color: var(--ink);
  font-weight: 600;
}

.shift-notes {
  display: grid;
  gap: var(--space-1);
  margin-top: var(--space-2);
  padding-top: var(--space-2);
  border-top: 1px dashed var(--line);
  color: var(--ink-soft);
  font-size: 12px;
  line-height: 1.7;
}

.shift-notes p {
  margin: 0;
}

.shift-notes span {
  margin-right: var(--space-2);
  color: var(--ink-muted);
}

.pagination-row {
  display: flex;
  justify-content: flex-end;
  padding-top: var(--space-4);
}

.dialog-hint {
  margin: 0 0 var(--space-3);
  color: var(--ink-soft);
  font-size: 13px;
  line-height: 1.8;
}

@media (max-width: 900px) {
  .metric-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .start-card {
    align-items: flex-start;
    flex-direction: column;
  }

  .start-form {
    width: 100%;
    flex-basis: auto;
  }
}

@media (max-width: 600px) {
  .page-heading,
  .current-top,
  .shift-head {
    align-items: flex-start;
    flex-direction: column;
  }

  .metric-grid {
    grid-template-columns: 1fr;
  }
}
</style>
