<script setup lang="ts">
import { computed, ref, watch } from 'vue'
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
      <el-button :loading="loading" @click="load">刷新数据</el-button>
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
          <RouterLink v-if="auth.can('orders.view')" to="/orders" class="text-link">进入订单工作台 →</RouterLink>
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
            <span class="queue-arrow">↗</span>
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
            <RouterLink v-if="auth.can('tables.manage')" to="/tables" class="text-link">桌台管理 →</RouterLink>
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
            <RouterLink v-if="auth.can('menu.manage')" to="/menu" class="text-link">菜单管理 →</RouterLink>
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
  gap: 26px;
}

.page-heading,
.section-heading,
.panel-heading {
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

.error-box {
  margin: 0;
  padding: 12px 16px;
  border: 1px solid #f0cabc;
  border-radius: 10px;
  color: #aa4627;
  background: #fff4ec;
  font-size: 13px;
}

.dashboard-content {
  display: grid;
  gap: 26px;
}

.metric-grid {
  display: grid;
  gap: 14px;
  grid-template-columns: repeat(4, minmax(0, 1fr));
}

.metric-card {
  display: grid;
  min-height: 154px;
  align-content: space-between;
  gap: 10px;
  padding: 21px 22px;
  border: 1px solid #e9ded2;
  border-radius: 16px;
  background: rgba(255, 253, 249, 0.88);
  box-shadow: 0 10px 26px rgba(70, 50, 36, 0.035);
}

.metric-card.is-primary {
  border-color: transparent;
  color: #fff7ed;
  background: linear-gradient(135deg, #51301e, #b5552b);
}

.metric-label {
  color: #867365;
  font-size: 12px;
}

.metric-card.is-primary .metric-label,
.metric-card.is-primary small {
  color: #e8c9b2;
}

.metric-card strong {
  font-family: Georgia, 'Songti SC', serif;
  font-size: clamp(26px, 2.5vw, 35px);
  font-weight: 700;
  letter-spacing: -0.03em;
  line-height: 1.1;
}

.metric-card strong i {
  margin-left: 5px;
  font-family: 'PingFang SC', 'Microsoft YaHei', sans-serif;
  font-size: 12px;
  font-style: normal;
  font-weight: 400;
  letter-spacing: 0;
}

.metric-card small {
  color: #938173;
  font-size: 11px;
}

.section-heading h3,
.panel-heading h3 {
  margin: 0;
  font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;
  font-size: 22px;
  letter-spacing: -0.01em;
}

.text-link {
  padding-top: 5px;
  color: #b25730;
  font-size: 12px;
  white-space: nowrap;
}

.text-link:hover {
  color: #7f381e;
}

.queue-grid {
  display: grid;
  gap: 14px;
  margin-top: 16px;
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.queue-card {
  display: flex;
  align-items: center;
  gap: 15px;
  padding: 18px 20px;
  border: 1px solid #e9ded2;
  border-radius: 14px;
  background: #fffdf9;
  transition:
    transform 0.2s,
    box-shadow 0.2s;
}

.queue-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 12px 24px rgba(70, 50, 36, 0.07);
}

.queue-count {
  display: grid;
  width: 48px;
  height: 48px;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 12px;
  color: #a14723;
  background: #fff0e3;
  font-family: Georgia, serif;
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
  margin-top: 5px;
  color: #938173;
  font-size: 11px;
}

.queue-arrow {
  color: #b8a594;
  font-size: 17px;
}

.lower-grid {
  display: grid;
  gap: 16px;
  grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
}

.panel {
  padding: 23px 24px;
  border: 1px solid #e9ded2;
  border-radius: 16px;
  background: rgba(255, 253, 249, 0.9);
}

.table-total {
  display: flex;
  align-items: baseline;
  gap: 7px;
  margin: 23px 0 21px;
}

.table-total strong {
  font-family: Georgia, serif;
  font-size: 42px;
  line-height: 1;
}

.table-total span {
  color: #887668;
  font-size: 12px;
}

.table-metric + .table-metric {
  margin-top: 15px;
}

.table-metric-label {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 7px;
  color: #78685c;
  font-size: 12px;
}

.table-metric-label span {
  display: flex;
  align-items: center;
  gap: 6px;
}

.tone-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #6f9a7f;
}

.tone-dot.occupied {
  background: #e17a43;
}

.tone-dot.cleaning {
  background: #d4a32c;
}

.progress-track {
  height: 6px;
  overflow: hidden;
  border-radius: 99px;
  background: #f0e7dc;
}

.progress-track span {
  display: block;
  height: 100%;
  min-width: 0;
  border-radius: inherit;
  background: #7ba089;
}

.progress-track span.occupied {
  background: #e27a45;
}

.progress-track span.cleaning {
  background: #d6a630;
}

.dish-ranking {
  display: grid;
  gap: 0;
  margin: 18px 0 0;
  padding: 0;
  list-style: none;
}

.dish-ranking li {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 11px 0;
  border-top: 1px solid #f0e8de;
}

.dish-ranking li:first-child {
  border-top: 0;
}

.rank {
  color: #c4a992;
  font-family: ui-monospace, Consolas, monospace;
  font-size: 11px;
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
  color: #9b897b;
  font-size: 11px;
}

.rank-amount {
  font-family: Georgia, serif;
  font-size: 15px;
}

.empty-note {
  margin-top: 21px;
  padding: 20px 16px;
  border: 1px dashed #e7d7c5;
  border-radius: 10px;
  color: #938173;
  font-size: 12px;
  line-height: 1.8;
}

.loading-panel {
  padding: 50px 20px;
  border: 1px dashed #e3d5c4;
  border-radius: 14px;
  color: #948172;
  background: rgba(255, 253, 249, 0.65);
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
