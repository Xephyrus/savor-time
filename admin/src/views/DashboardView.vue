<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ArrowRight, TopRight } from '@element-plus/icons-vue'
import { ElButton, ElIcon } from 'element-plus'
import { fetchStoreDashboard } from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type { StoreDashboard } from '@/types/admin'
import { formatMoney } from '@/utils/format'

const auth = useAuthStore()
const dashboard = ref<StoreDashboard | null>(null)
const loading = ref(false)
const errorMessage = ref('')

const queueCards = computed(() => {
  const counts = dashboard.value?.status_counts
  return [
    { status: 'PAID', label: '待接单', hint: '新支付订单等待确认', count: counts?.PAID ?? 0 },
    { status: 'PREPARING', label: '制作中', hint: '后厨正在备餐', count: counts?.PREPARING ?? 0 },
    { status: 'READY', label: '待取餐 / 出餐', hint: '已出餐等待交付', count: counts?.READY ?? 0 },
  ]
})

const tableMetrics = computed(() => {
  const counts = dashboard.value?.table_counts
  const total = counts?.total ?? 0
  return [
    { label: '空闲', value: counts?.free ?? 0, tone: 'free' },
    { label: '占用', value: counts?.occupied ?? 0, tone: 'occupied' },
    { label: '待清台', value: counts?.needs_cleaning ?? 0, tone: 'cleaning' },
  ].map((item) => ({
    ...item,
    percent: total > 0 ? Math.round((item.value / total) * 100) : 0,
  }))
})

async function load() {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    dashboard.value = await fetchStoreDashboard(storeId)
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '经营数据加载失败'
  } finally {
    loading.value = false
  }
}

watch(
  () => auth.currentStoreId,
  () => {
    dashboard.value = null
    void load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="dashboard-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">TODAY AT {{ auth.currentStoreName || '门店' }}</p>
        <h2>今天的门店脉搏</h2>
        <p class="heading-desc">
          {{ dashboard?.date || '正在读取日期' }} · 营业额按已支付订单的支付金额统计。
        </p>
      </div>
      <el-button class="refresh-button" :loading="loading" @click="load">刷新数据</el-button>
    </section>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <div v-if="dashboard" v-loading="loading" class="dashboard-content">
      <section class="metric-grid">
        <article class="metric-card is-primary">
          <span class="metric-label">今日营业额</span>
          <strong>{{ formatMoney(dashboard.revenue_amount) }}</strong>
          <small>已支付 {{ dashboard.paid_order_count }} 单</small>
        </article>
        <article class="metric-card">
          <span class="metric-label">今日客单价</span>
          <strong>{{ formatMoney(dashboard.average_ticket_amount) }}</strong>
          <small>平均每笔已支付订单</small>
        </article>
        <article class="metric-card">
          <span class="metric-label">今日下单</span>
          <strong>{{ dashboard.order_count }}<i>单</i></strong>
          <small>含待支付与已关闭订单</small>
        </article>
        <article class="metric-card">
          <span class="metric-label">桌台总数</span>
          <strong>{{ dashboard.table_counts.total }}<i>桌</i></strong>
          <small>空闲 {{ dashboard.table_counts.free }} · 占用 {{ dashboard.table_counts.occupied }}</small>
        </article>
      </section>

      <section class="section-block">
        <div class="section-heading">
          <div>
            <p class="eyebrow">Service rhythm</p>
            <h3>出餐节奏</h3>
          </div>
          <RouterLink v-if="auth.can('orders.view')" to="/orders" class="text-link">
            进入订单工作台
            <el-icon :size="14"><ArrowRight /></el-icon>
          </RouterLink>
        </div>
        <div class="queue-grid">
          <RouterLink
            v-for="card in queueCards"
            :key="card.status"
            :to="auth.can('orders.view') ? '/orders' : '/dashboard'"
            class="queue-card"
          >
            <span class="queue-count">{{ card.count }}</span>
            <span class="queue-copy">
              <strong>{{ card.label }}</strong>
              <small>{{ card.hint }}</small>
            </span>
            <span class="queue-arrow" aria-hidden="true">
              <el-icon :size="16"><TopRight /></el-icon>
            </span>
          </RouterLink>
        </div>
      </section>

      <div class="lower-grid">
        <section class="panel table-panel">
          <div class="panel-heading">
            <div>
              <p class="eyebrow">Floor status</p>
              <h3>桌台状态</h3>
            </div>
            <RouterLink v-if="auth.can('tables.manage')" to="/tables" class="text-link">
              桌台管理
              <el-icon :size="14"><ArrowRight /></el-icon>
            </RouterLink>
          </div>
          <div class="table-total">
            <strong>{{ dashboard.table_counts.total }}</strong>
            <span>张桌台</span>
          </div>
          <div v-for="metric in tableMetrics" :key="metric.tone" class="table-metric">
            <div class="table-metric-label">
              <span><i class="tone-dot" :class="metric.tone"></i>{{ metric.label }}</span>
              <strong>{{ metric.value }}</strong>
            </div>
            <div class="progress-track">
              <span :class="metric.tone" :style="{ width: `${metric.percent}%` }"></span>
            </div>
          </div>
        </section>

        <section class="panel dishes-panel">
          <div class="panel-heading">
            <div>
              <p class="eyebrow">Popular today</p>
              <h3>今日热销</h3>
            </div>
            <RouterLink v-if="auth.can('menu.manage')" to="/menu" class="text-link">
              菜单管理
              <el-icon :size="14"><ArrowRight /></el-icon>
            </RouterLink>
          </div>
          <div v-if="dashboard.top_dishes.length === 0" class="empty-note">
            今天还没有已支付订单，热销榜会在第一笔成交后出现。
          </div>
          <ol v-else class="dish-ranking">
            <li v-for="(dish, index) in dashboard.top_dishes" :key="dish.dish_name">
              <span class="rank">{{ String(index + 1).padStart(2, '0') }}</span>
              <span class="rank-name">
                <strong>{{ dish.dish_name }}</strong>
                <small>售出 {{ dish.quantity }} 份</small>
              </span>
              <strong class="rank-amount">{{ formatMoney(dish.amount) }}</strong>
            </li>
          </ol>
        </section>
      </div>
    </div>

    <div v-else-if="loading" class="loading-panel">正在读取今日经营数据…</div>
    <div v-else class="loading-panel">
      暂无经营数据。{{ errorMessage ? '请稍后重试。' : '' }}
    </div>
  </div>
</template>

<style scoped>
.dashboard-page {
  display: grid;
  gap: var(--space-6);
}

.page-heading,
.section-heading,
.panel-heading {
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

.error-box {
  margin: 0;
  padding: var(--space-3) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 10px;
  color: var(--brand-dark);
  background: var(--brand-soft);
  font-size: 13px;
}

.dashboard-content {
  display: grid;
  gap: var(--space-6);
}

.metric-grid {
  display: grid;
  gap: var(--space-3);
  grid-template-columns: repeat(4, minmax(0, 1fr));
}

.metric-card {
  display: grid;
  min-height: 154px;
  align-content: space-between;
  gap: var(--space-2);
  padding: var(--space-5) var(--space-5);
  border: 1px solid var(--line);
  border-radius: 16px;
  background: var(--surface);
  box-shadow: var(--shadow-sm);
}

.metric-card.is-primary {
  border-color: transparent;
  color: var(--on-dark-strong);
  background: linear-gradient(145deg, var(--brand-dark) 0%, var(--brand) 58%, var(--brand-light) 100%);
  box-shadow: 0 12px 28px rgba(36, 59, 136, 0.22);
}

.metric-label {
  color: var(--ink-soft);
  font-size: var(--text-xs);
  font-weight: 600;
}

.metric-card.is-primary .metric-label,
.metric-card.is-primary small {
  color: var(--on-dark-muted);
}

.metric-card strong {
  font-family: var(--font-sans);
  font-size: clamp(26px, 2.5vw, 35px);
  font-weight: 700;
  letter-spacing: -0.03em;
  line-height: 1.1;
}

.metric-card strong i {
  margin-left: var(--space-1);
  font-family: var(--font-sans);
  font-size: 12px;
  font-style: normal;
  font-weight: 400;
  letter-spacing: 0;
}

.metric-card small {
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.section-heading h3,
.panel-heading h3 {
  margin: 0;
  font-family: var(--font-sans);
  font-size: 22px;
  letter-spacing: -0.01em;
}

.text-link {
  display: inline-flex;
  align-items: center;
  gap: var(--space-1);
  padding-top: var(--space-1);
  color: var(--brand);
  font-size: var(--text-xs);
  font-weight: 600;
  white-space: nowrap;
}

.text-link:hover {
  color: var(--brand-dark);
}

.queue-grid {
  display: grid;
  gap: var(--space-3);
  margin-top: var(--space-4);
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.queue-card {
  display: flex;
  align-items: center;
  gap: var(--space-4);
  padding: var(--space-4) var(--space-5);
  border: 1px solid var(--line);
  border-radius: 14px;
  background: var(--surface);
  transition:
    transform 0.2s,
    box-shadow 0.2s;
}

.queue-card:hover {
  transform: translateY(-2px);
  box-shadow: var(--shadow-md);
}

.queue-count {
  display: grid;
  width: 48px;
  height: 48px;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 12px;
  color: var(--brand-dark);
  background: var(--brand-soft);
  font-family: var(--font-sans);
  font-size: 25px;
  font-weight: 700;
}

.queue-copy {
  min-width: 0;
  flex: 1;
}

.queue-copy strong,
.queue-copy small {
  display: block;
}

.queue-copy strong {
  font-size: 13px;
}

.queue-copy small {
  margin-top: var(--space-1);
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.queue-arrow {
  display: grid;
  place-items: center;
  color: var(--ink-muted);
}

.lower-grid {
  display: grid;
  gap: var(--space-4);
  grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
}

.panel {
  padding: var(--space-6) var(--space-6);
  border: 1px solid var(--line);
  border-radius: 16px;
  background: var(--surface);
}

.table-total {
  display: flex;
  align-items: baseline;
  gap: var(--space-2);
  margin: var(--space-6) 0 var(--space-5);
}

.table-total strong {
  font-family: var(--font-sans);
  font-size: 42px;
  line-height: 1;
}

.table-total span {
  color: var(--ink-soft);
  font-size: 12px;
}

.table-metric + .table-metric {
  margin-top: var(--space-4);
}

.table-metric-label {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: var(--space-2);
  color: var(--ink-soft);
  font-size: 12px;
}

.table-metric-label span {
  display: flex;
  align-items: center;
  gap: var(--space-1);
}

.tone-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--brand-light);
}

.tone-dot.occupied {
  background: var(--accent);
}

.tone-dot.cleaning {
  background: var(--warning);
}

.progress-track {
  height: 6px;
  overflow: hidden;
  border-radius: 99px;
  background: var(--paper);
}

.progress-track span {
  display: block;
  height: 100%;
  min-width: 0;
  border-radius: inherit;
  background: var(--brand-light);
}

.progress-track span.occupied {
  background: var(--accent);
}

.progress-track span.cleaning {
  background: var(--warning);
}

.dish-ranking {
  display: grid;
  gap: 0;
  margin: var(--space-4) 0 0;
  padding: 0;
  list-style: none;
}

.dish-ranking li {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  padding: var(--space-3) 0;
  border-top: 1px solid var(--paper);
}

.dish-ranking li:first-child {
  border-top: 0;
}

.rank {
  color: var(--ink-muted);
  font-family: ui-monospace, Consolas, monospace;
  font-size: var(--text-xs);
}

.rank-name {
  min-width: 0;
  flex: 1;
}

.rank-name strong,
.rank-name small {
  display: block;
}

.rank-name strong {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 13px;
}

.rank-name small {
  margin-top: 3px;
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.rank-amount {
  font-family: var(--font-sans);
  font-size: 15px;
}

.empty-note {
  margin-top: var(--space-5);
  padding: var(--space-5) var(--space-4);
  border: 1px dashed var(--line);
  border-radius: 10px;
  color: var(--ink-muted);
  font-size: 12px;
  line-height: 1.8;
}

.loading-panel {
  padding: var(--space-9) var(--space-5);
  border: 1px dashed var(--line);
  border-radius: 14px;
  color: var(--ink-muted);
  background: var(--surface);
  font-size: 13px;
  text-align: center;
}

@media (max-width: 1120px) {
  .metric-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 760px) {
  .queue-grid,
  .lower-grid {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 480px) {
  .metric-grid {
    grid-template-columns: 1fr;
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
