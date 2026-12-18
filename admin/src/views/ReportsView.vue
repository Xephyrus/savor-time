<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ElButton, ElDatePicker, ElScrollbar } from 'element-plus'
import { fetchStoreReport } from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type { OrderStatus, StoreReport } from '@/types/admin'
import { formatMoney } from '@/utils/format'

const auth = useAuthStore()
const report = ref<StoreReport | null>(null)
const loading = ref(false)
const errorMessage = ref('')
const range = ref<[string, string]>(defaultRange())
const statusLabels: Record<OrderStatus, string> = {
  WAIT_PAY: '待支付',
  PAID: '待接单',
  PREPARING: '制作中',
  READY: '待取餐',
  COMPLETED: '已完成',
  CLOSED: '已关闭',
  REFUNDING: '退款中',
  REFUNDED: '已退款',
}

function dateString(date: Date): string {
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

function defaultRange(): [string, string] {
  const end = new Date()
  const start = new Date(end.getFullYear(), end.getMonth(), end.getDate() - 6)
  return [dateString(start), dateString(end)]
}

const metrics = computed(() => {
  const summary = report.value?.summary
  if (!summary) {
    return []
  }

  return [
    { label: '订单数', value: `${summary.order_count}`, note: '统计周期内创建' },
    { label: '已支付订单', value: `${summary.paid_order_count}`, note: `退款订单 ${summary.refund_order_count} 笔` },
    { label: '营业额', value: formatMoney(summary.revenue_amount), note: '按支付时间统计', primary: true },
    { label: '退款金额', value: formatMoney(summary.refund_amount), note: '已成功退款' },
    { label: '净营业额', value: formatMoney(summary.net_revenue_amount), note: '营业额 − 退款' },
    { label: '客单价', value: formatMoney(summary.average_ticket_amount), note: '平均每笔已支付订单' },
  ]
})

const statusEntries = computed(() => {
  const counts = report.value?.status_counts
  if (!counts) {
    return []
  }

  return (Object.keys(statusLabels) as OrderStatus[])
    .map((status) => ({
      status,
      label: statusLabels[status],
      count: counts[status] ?? 0,
    }))
    .filter((item) => item.count > 0)
})

async function load() {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    report.value = await fetchStoreReport({
      store_id: storeId,
      start_date: range.value[0],
      end_date: range.value[1],
    })
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '经营报表加载失败'
  } finally {
    loading.value = false
  }
}

function handleRangeUpdate(value: unknown) {
  if (
    !Array.isArray(value) ||
    value.length !== 2 ||
    typeof value[0] !== 'string' ||
    typeof value[1] !== 'string'
  ) {
    return
  }

  range.value = [value[0], value[1]]
  void load()
}

watch(
  () => auth.currentStoreId,
  () => {
    report.value = null
    void load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="reports-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">INSIGHTS / REPORTS</p>
        <h2>经营报表</h2>
        <p class="heading-desc">按支付时间统计营业额与退款，按下单时间统计订单与状态分布。</p>
      </div>
      <div class="heading-tools">
        <el-date-picker
          class="report-range-picker"
          :model-value="range"
          type="daterange"
          value-format="YYYY-MM-DD"
          unlink-panels
          range-separator="至"
          start-placeholder="开始日期"
          end-placeholder="结束日期"
          :clearable="false"
          @update:model-value="handleRangeUpdate"
        />
        <el-button class="refresh-button" :loading="loading" @click="load">刷新报表</el-button>
      </div>
    </section>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <div v-if="loading && !report" class="state-panel">正在汇总经营数据…</div>
    <template v-else-if="report">
      <div class="range-note">
        <span>{{ report.store.name }}</span>
        <span>{{ report.start_date }} 至 {{ report.end_date }}</span>
      </div>

      <section v-loading="loading" class="metric-grid">
        <article v-for="metric in metrics" :key="metric.label" class="metric-card" :class="{ primary: metric.primary }">
          <span class="metric-label">{{ metric.label }}</span>
          <strong>{{ metric.value }}</strong>
          <small>{{ metric.note }}</small>
        </article>
      </section>

      <div class="report-grid">
        <section class="panel daily-panel">
          <div class="panel-heading">
            <div>
              <p class="eyebrow">Daily trend</p>
              <h3>每日明细</h3>
            </div>
            <span class="panel-meta">{{ report.daily.length }} 天</span>
          </div>
          <el-scrollbar class="table-scroll">
            <table class="report-table">
              <thead>
                <tr>
                  <th>日期</th>
                  <th>下单</th>
                  <th>已支付</th>
                  <th>营业额</th>
                  <th>退款</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in report.daily" :key="row.date">
                  <td>{{ row.date }}</td>
                  <td>{{ row.order_count }}</td>
                  <td>{{ row.paid_order_count }}</td>
                  <td class="money">{{ formatMoney(row.revenue_amount) }}</td>
                  <td class="refund">{{ row.refund_amount > 0 ? formatMoney(row.refund_amount) : '—' }}</td>
                </tr>
              </tbody>
            </table>
          </el-scrollbar>
        </section>

        <section class="panel side-panel">
          <div class="panel-heading">
            <div>
              <p class="eyebrow">Status mix</p>
              <h3>订单状态分布</h3>
            </div>
          </div>
          <div v-if="statusEntries.length === 0" class="empty-note">这个时间范围内没有新订单。</div>
          <div v-else class="status-list">
            <div v-for="entry in statusEntries" :key="entry.status" class="status-row">
              <span>{{ entry.label }}</span>
              <strong>{{ entry.count }}</strong>
            </div>
          </div>

          <div class="panel-heading top-heading">
            <div>
              <p class="eyebrow">Top dishes</p>
              <h3>热销菜品</h3>
            </div>
          </div>
          <div v-if="report.top_dishes.length === 0" class="empty-note">该时间范围内暂无已支付菜品。</div>
          <ol v-else class="top-list">
            <li v-for="(dish, index) in report.top_dishes" :key="dish.dish_name">
              <span class="rank">{{ String(index + 1).padStart(2, '0') }}</span>
              <span class="dish-copy">
                <strong>{{ dish.dish_name }}</strong>
                <small>售出 {{ dish.quantity }} 份</small>
              </span>
              <strong class="dish-amount">{{ formatMoney(dish.amount) }}</strong>
            </li>
          </ol>
        </section>
      </div>
    </template>
    <div v-else class="state-panel">暂无报表数据，请点击刷新重试。</div>
  </div>
</template>

<style scoped>
.reports-page {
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
  line-height: 1.7;
}

.heading-tools {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--space-2);
}

.heading-tools :deep(.report-range-picker.el-date-editor) {
  width: 280px;
  flex: 0 0 280px;
  max-width: 100%;
}

.heading-tools :deep(.report-range-picker .el-range-input) {
  width: 42%;
  flex: 1 1 auto;
  min-width: 0;
}

.heading-tools :deep(.report-range-picker .el-range-separator) {
  flex: 0 0 auto;
  padding: 0 var(--space-1);
  line-height: 1;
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

.range-note {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  margin-bottom: -5px;
  color: var(--ink-muted);
  font-size: 12px;
}

.metric-grid {
  display: grid;
  gap: var(--space-3);
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.metric-card {
  display: grid;
  min-height: 130px;
  align-content: space-between;
  gap: var(--space-2);
  padding: var(--space-5) var(--space-5);
  border: 1px solid var(--line);
  border-radius: 15px;
  background: var(--surface);
  box-shadow: var(--shadow-sm);
}

.metric-card.primary {
  border-color: transparent;
  color: var(--on-dark);
  background: linear-gradient(135deg, var(--brand-dark), var(--brand));
}

.metric-label {
  color: var(--ink-soft);
  font-size: 12px;
}

.metric-card.primary .metric-label,
.metric-card.primary small {
  color: var(--on-dark-muted);
}

.metric-card strong {
  font-family: var(--font-sans);
  font-size: clamp(24px, 2.2vw, 32px);
  letter-spacing: -0.03em;
  line-height: 1.1;
}

.metric-card small {
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.report-grid {
  display: grid;
  align-items: start;
  gap: var(--space-4);
  grid-template-columns: minmax(0, 1.25fr) minmax(300px, 0.75fr);
}

.panel {
  padding: var(--space-6) var(--space-6);
  border: 1px solid var(--line);
  border-radius: 16px;
  background: var(--surface);
}

.panel-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-4);
  margin-bottom: var(--space-4);
}

.panel-heading h3 {
  margin: 0;
  font-family: var(--font-sans);
  font-size: 22px;
}

.panel-meta {
  color: var(--ink-soft);
  font-size: var(--text-xs);
}

.table-scroll {
  max-height: 420px;
}

.report-table {
  width: 100%;
  min-width: 520px;
  border-collapse: collapse;
  font-size: var(--text-xs);
  white-space: nowrap;
}

.report-table th {
  padding: var(--space-2) var(--space-3);
  border-bottom: 1px solid var(--line);
  color: var(--ink-soft);
  font-weight: 500;
  text-align: right;
}

.report-table th:first-child,
.report-table td:first-child {
  padding-left: 0;
  text-align: left;
}

.report-table td {
  padding: var(--space-3);
  border-bottom: 1px solid var(--line);
  color: var(--ink-soft);
  text-align: right;
}

.report-table tr:last-child td {
  border-bottom: 0;
}

.report-table td.money {
  color: var(--danger);
  font-family: var(--font-sans);
  font-weight: 600;
}

.report-table td.refund {
  color: var(--ink-muted);
}

.status-list {
  display: grid;
  gap: 0;
}

.status-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: var(--space-2) 0;
  border-bottom: 1px solid var(--line);
  color: var(--ink-soft);
  font-size: 12px;
}

.status-row:last-child {
  border-bottom: 0;
}

.status-row strong {
  color: var(--accent-dark);
  font-family: var(--font-sans);
  font-size: 16px;
}

.top-heading {
  margin-top: var(--space-6);
  padding-top: var(--space-5);
  border-top: 1px solid var(--line);
}

.empty-note {
  padding: var(--space-4) var(--space-3);
  border: 1px dashed var(--line);
  border-radius: 9px;
  color: var(--ink-muted);
  font-size: 12px;
  line-height: 1.7;
}

.top-list {
  display: grid;
  margin: 0;
  padding: 0;
  list-style: none;
}

.top-list li {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  padding: var(--space-2) 0;
  border-bottom: 1px solid var(--line);
}

.top-list li:last-child {
  border-bottom: 0;
}

.rank {
  color: var(--ink-muted);
  font-family: ui-monospace, Consolas, monospace;
  font-size: var(--text-xs);
}

.dish-copy {
  display: grid;
  min-width: 0;
  flex: 1;
  gap: 2px;
}

.dish-copy strong {
  overflow: hidden;
  color: var(--ink-soft);
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.dish-copy small {
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.dish-amount {
  color: var(--ink-soft);
  font-family: var(--font-sans);
  font-size: 13px;
}

.state-panel {
  padding: var(--space-10) var(--space-5);
  border: 1px dashed var(--line);
  border-radius: 15px;
  color: var(--ink-muted);
  background: rgba(255, 253, 249, 0.66);
  font-size: 13px;
  text-align: center;
}

@media (max-width: 1060px) {
  .report-grid {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 760px) {
  .page-heading {
    flex-direction: column;
  }

  .heading-tools {
    justify-content: flex-start;
  }

  .metric-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 480px) {
  .metric-grid {
    grid-template-columns: 1fr;
  }
}
</style>
