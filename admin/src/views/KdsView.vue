<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { ElButton, ElMessage, ElScrollbar } from 'element-plus'
import {
  acceptStoreOrder,
  fetchStoreOrders,
  readyStoreOrder,
} from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type { StoreOrder } from '@/types/admin'
import { formatDateTime } from '@/utils/format'

interface KdsColumns {
  paid: StoreOrder[]
  preparing: StoreOrder[]
  ready: StoreOrder[]
}

const auth = useAuthStore()
const columns = ref<KdsColumns>({ paid: [], preparing: [], ready: [] })
const loading = ref(false)
const errorMessage = ref('')
const actionKey = ref('')
const lastUpdated = ref('')
let refreshTimer: ReturnType<typeof setInterval> | undefined

const columnDefs = computed(() => [
  { key: 'paid', title: '待接单', hint: '新支付订单等待确认', orders: columns.value.paid },
  { key: 'preparing', title: '制作中', hint: '后厨正在备餐', orders: columns.value.preparing },
  { key: 'ready', title: '待取餐', hint: '餐品已出，等待交付', orders: columns.value.ready },
])

async function load(showLoading = true) {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  if (showLoading) {
    loading.value = true
  }

  errorMessage.value = ''

  try {
    const [paid, preparing, ready] = await Promise.all([
      fetchStoreOrders({ store_id: storeId, status: 'PAID', per_page: 50 }),
      fetchStoreOrders({ store_id: storeId, status: 'PREPARING', per_page: 50 }),
      fetchStoreOrders({ store_id: storeId, status: 'READY', per_page: 50 }),
    ])
    columns.value = {
      paid: paid.items,
      preparing: preparing.items,
      ready: ready.items,
    }
    lastUpdated.value = new Date().toLocaleTimeString('zh-CN', {
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
      hour12: false,
    })
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : 'KDS 订单加载失败'
  } finally {
    loading.value = false
  }
}

function isActing(order: StoreOrder, action: 'accept' | 'ready'): boolean {
  return actionKey.value === `${order.order_no}:${action}`
}

async function run(order: StoreOrder, action: 'accept' | 'ready') {
  if (actionKey.value) {
    return
  }

  actionKey.value = `${order.order_no}:${action}`

  try {
    if (action === 'accept') {
      await acceptStoreOrder(order.order_no)
      ElMessage.success(`订单 ${order.order_no.slice(-6)} 已接单`)
    } else {
      await readyStoreOrder(order.order_no)
      ElMessage.success(`订单 ${order.order_no.slice(-6)} 已出餐`)
    }
    await load(false)
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '操作失败，请稍后重试')
  } finally {
    actionKey.value = ''
  }
}

watch(
  () => auth.currentStoreId,
  () => {
    columns.value = { paid: [], preparing: [], ready: [] }
    void load(true)
  },
  { immediate: true },
)

onMounted(() => {
  refreshTimer = setInterval(() => {
    if (!actionKey.value && auth.currentStoreId) {
      void load(false)
    }
  }, 15_000)
})

onBeforeUnmount(() => {
  if (refreshTimer) {
    clearInterval(refreshTimer)
  }
})
</script>

<template>
  <div class="kds-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">KITCHEN DISPLAY / KDS</p>
        <h2>后厨出餐看板</h2>
        <p class="heading-desc">待接单、制作中、待取餐三列视图；每 15 秒自动刷新，操作按钮会立即更新状态。</p>
      </div>
      <div class="heading-tools">
        <span v-if="lastUpdated" class="updated-note">最后更新 {{ lastUpdated }}</span>
        <el-button class="refresh-button" :loading="loading" @click="load(true)">立即刷新</el-button>
      </div>
    </section>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <div v-if="loading && columnDefs.every((column) => column.orders.length === 0)" class="state-panel">
      正在读取厨房订单…
    </div>
    <div v-else v-loading="loading" class="kds-columns">
      <section
        v-for="column in columnDefs"
        :key="column.key"
        class="kds-column"
        :class="column.key"
      >
        <header class="column-head">
          <div>
            <span class="column-title"><i class="column-dot"></i>{{ column.title }}</span>
            <span class="column-hint">{{ column.hint }}</span>
          </div>
          <strong class="column-count">{{ column.orders.length }}</strong>
        </header>
        <div v-if="column.orders.length === 0" class="column-empty">暂时没有订单</div>
        <el-scrollbar v-else class="column-scroll">
          <TransitionGroup name="kds-card" tag="div" class="column-list" appear>
            <article v-for="order in column.orders" :key="order.order_no" class="kds-card">
              <header class="card-head">
                <div class="card-id">
                  <span class="card-type">
                    {{ order.order_type_label || (order.table_id ? '堂食' : '自提') }}
                    {{ order.table_no ? ` · ${order.table_no}` : '' }}
                  </span>
                  <span class="card-order-no">#{{ order.order_no.slice(-8) }}</span>
                </div>
                <span v-if="order.pickup_code" class="pickup-code">{{ order.pickup_code }}</span>
              </header>
              <div class="card-meta">
                <span>下单 {{ formatDateTime(order.created_at) }}</span>
                <span v-if="column.key !== 'paid' && order.paid_at">支付 {{ formatDateTime(order.paid_at) }}</span>
              </div>
              <ul class="kds-items">
                <li v-for="item in order.items" :key="item.id">
                  <span class="item-name">{{ item.dish_name }}</span>
                  <span class="item-spec">{{ item.spec_name }}</span>
                  <strong class="item-qty">×{{ item.quantity }}</strong>
                </li>
              </ul>
              <p v-if="order.remark" class="kds-remark">备注 · {{ order.remark }}</p>
              <footer class="card-foot">
                <span v-if="column.key === 'ready'" class="card-wait">
                  待前台完成取餐{{ order.pickup_code ? ` · 取餐码 ${order.pickup_code}` : '' }}
                </span>
                <el-button
                  v-if="column.key === 'paid' && auth.can('orders.accept')"
                  type="primary"
                  :loading="isActing(order, 'accept')"
                  @click="run(order, 'accept')"
                >
                  接单
                </el-button>
                <el-button
                  v-if="column.key === 'preparing' && auth.can('orders.ready')"
                  type="success"
                  :loading="isActing(order, 'ready')"
                  @click="run(order, 'ready')"
                >
                  出餐
                </el-button>
              </footer>
            </article>
          </TransitionGroup>
        </el-scrollbar>
      </section>
    </div>
  </div>
</template>

<style scoped>
.kds-page {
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
  gap: var(--space-3);
}

.updated-note {
  color: var(--ink-muted);
  font-size: var(--text-xs);
  white-space: nowrap;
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

.kds-columns {
  display: grid;
  align-items: start;
  gap: var(--space-4);
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.kds-column {
  min-width: 0;
  padding: var(--space-4) var(--space-4) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 16px;
  background: color-mix(in srgb, var(--paper) 80%, var(--brand-soft));
}

.kds-column.preparing {
  background: var(--accent-soft);
  border-color: var(--line);
}

.kds-column.ready {
  background: var(--brand-soft);
  border-color: var(--line);
}

.column-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-3);
  padding: 3px var(--space-1) var(--space-3);
}

.column-title {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  color: var(--ink);
  font-family: var(--font-sans);
  font-size: 21px;
  font-weight: 700;
}

.column-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--accent);
}

.preparing .column-dot {
  background: var(--warning);
}

.ready .column-dot {
  background: var(--brand-light);
}

.column-hint {
  display: block;
  margin-top: var(--space-1);
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.column-count {
  display: grid;
  min-width: 33px;
  height: 33px;
  place-items: center;
  border-radius: 10px;
  color: var(--danger);
  background: var(--accent-soft);
  font-family: var(--font-sans);
  font-size: 18px;
}

.preparing .column-count {
  color: var(--accent-dark);
  background: var(--warning-soft);
}

.ready .column-count {
  color: var(--brand);
  background: var(--brand-soft);
}

.column-empty {
  padding: var(--space-7) var(--space-3);
  border: 1px dashed var(--line);
  border-radius: 11px;
  color: var(--ink-muted);
  font-size: var(--text-xs);
  text-align: center;
}

.column-scroll {
  max-height: min(72vh, 820px);
}

.column-list {
  display: grid;
  gap: var(--space-3);
  padding-right: var(--space-1);
}

.kds-card-enter-active,
.kds-card-appear-active {
  transition: opacity 0.16s ease-out;
}

.kds-card-enter-from,
.kds-card-appear-from {
  opacity: 0;
}

.kds-card {
  padding: var(--space-4) var(--space-4) var(--space-3);
  border: 1px solid var(--line);
  border-radius: 13px;
  background: var(--surface);
  box-shadow: var(--shadow-sm);
}

.card-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-2);
}

.card-id {
  display: grid;
  min-width: 0;
  gap: var(--space-1);
}

.card-type {
  color: var(--ink-soft);
  font-family: var(--font-sans);
  font-size: 17px;
  font-weight: 700;
}

.card-order-no {
  color: var(--ink-muted);
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: var(--text-xs);
}

.pickup-code {
  flex: 0 0 auto;
  padding: var(--space-1) var(--space-2);
  border-radius: 6px;
  color: var(--danger);
  background: var(--accent-soft);
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 13px;
  font-weight: 700;
  letter-spacing: 0.06em;
}

.card-meta {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-1) var(--space-3);
  margin-top: var(--space-2);
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.kds-items {
  display: grid;
  gap: var(--space-2);
  margin: var(--space-3) 0 0;
  padding: var(--space-3) 0 0;
  border-top: 1px dashed var(--line);
  list-style: none;
}

.kds-items li {
  display: grid;
  align-items: baseline;
  gap: 2px var(--space-2);
  grid-template-columns: minmax(0, 1fr) auto auto;
}

.item-name {
  color: var(--ink-soft);
  font-size: 13px;
  font-weight: 600;
}

.item-spec {
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.item-qty {
  color: var(--danger);
  font-family: var(--font-sans);
  font-size: 15px;
}

.kds-remark {
  margin: var(--space-3) 0 0;
  padding: var(--space-2) var(--space-2);
  border-left: 2px solid var(--accent);
  border-radius: 0 6px 6px 0;
  color: var(--ink-soft);
  background: var(--accent-soft);
  font-size: var(--text-xs);
  line-height: 1.6;
}

.card-foot {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: var(--space-2);
  margin-top: var(--space-3);
}

.card-foot :deep(.el-button) {
  flex: 1;
  border-radius: 8px;
}

.card-wait {
  color: var(--ink-muted);
  font-size: var(--text-xs);
  line-height: 1.6;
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

@media (prefers-reduced-motion: reduce) {
  .kds-card-enter-active,
  .kds-card-appear-active {
    transition: none;
  }
}

@media (max-width: 1000px) {
  .kds-columns {
    grid-template-columns: 1fr;
  }

  .column-empty {
    padding: var(--space-4) var(--space-3);
  }
}

@media (max-width: 620px) {
  .page-heading {
    flex-direction: column;
  }

  .heading-tools {
    justify-content: flex-start;
  }
}
</style>
