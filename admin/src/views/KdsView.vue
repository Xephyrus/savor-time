<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { ElMessage } from 'element-plus'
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
        <el-button :loading="loading" @click="load(true)">立即刷新</el-button>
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
        <div v-else class="column-list">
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
        </div>
      </section>
    </div>
  </div>
</template>

<style scoped>
.kds-page {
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
  line-height: 1.7;
}

.heading-tools {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 12px;
}

.updated-note {
  color: #968374;
  font-size: 11px;
  white-space: nowrap;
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

.kds-columns {
  display: grid;
  align-items: start;
  gap: 15px;
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.kds-column {
  min-width: 0;
  padding: 17px 15px 15px;
  border: 1px solid #e8dccf;
  border-radius: 16px;
  background: rgba(246, 240, 232, 0.66);
}

.kds-column.preparing {
  background: rgba(255, 247, 226, 0.68);
  border-color: #ecdfc1;
}

.kds-column.ready {
  background: rgba(236, 244, 236, 0.66);
  border-color: #d8e6d9;
}

.column-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  padding: 3px 4px 14px;
}

.column-title {
  display: flex;
  align-items: center;
  gap: 8px;
  color: #4d3829;
  font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;
  font-size: 21px;
  font-weight: 700;
}

.column-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #e3874e;
}

.preparing .column-dot {
  background: #d6a230;
}

.ready .column-dot {
  background: #6c9a7c;
}

.column-hint {
  display: block;
  margin-top: 4px;
  color: #988475;
  font-size: 11px;
}

.column-count {
  display: grid;
  min-width: 33px;
  height: 33px;
  place-items: center;
  border-radius: 10px;
  color: #9e4821;
  background: #ffeadb;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 18px;
}

.preparing .column-count {
  color: #8b6213;
  background: #fff1c8;
}

.ready .column-count {
  color: #3d6d52;
  background: #e1f0e4;
}

.column-empty {
  padding: 30px 12px;
  border: 1px dashed #e2d4c4;
  border-radius: 11px;
  color: #a08b7b;
  font-size: 12px;
  text-align: center;
}

.column-list {
  display: grid;
  gap: 11px;
}

.kds-card {
  padding: 15px 15px 12px;
  border: 1px solid #e9ded2;
  border-radius: 13px;
  background: #fffdf9;
  box-shadow: 0 8px 18px rgba(70, 50, 36, 0.035);
}

.card-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 9px;
}

.card-id {
  display: grid;
  min-width: 0;
  gap: 4px;
}

.card-type {
  color: #4b3525;
  font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;
  font-size: 17px;
  font-weight: 700;
}

.card-order-no {
  color: #aa9582;
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 10px;
}

.pickup-code {
  flex: 0 0 auto;
  padding: 4px 7px;
  border-radius: 6px;
  color: #994521;
  background: #ffead8;
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 13px;
  font-weight: 700;
  letter-spacing: 0.06em;
}

.card-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 11px;
  margin-top: 9px;
  color: #a18f7f;
  font-size: 10px;
}

.kds-items {
  display: grid;
  gap: 7px;
  margin: 12px 0 0;
  padding: 11px 0 0;
  border-top: 1px dashed #eaded1;
  list-style: none;
}

.kds-items li {
  display: grid;
  align-items: baseline;
  gap: 2px 8px;
  grid-template-columns: minmax(0, 1fr) auto auto;
}

.item-name {
  color: #5c4432;
  font-size: 13px;
  font-weight: 600;
}

.item-spec {
  color: #9f8b7a;
  font-size: 10px;
}

.item-qty {
  color: #a64c25;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 15px;
}

.kds-remark {
  margin: 12px 0 0;
  padding: 8px 9px;
  border-left: 2px solid #e2b28e;
  border-radius: 0 6px 6px 0;
  color: #985b3b;
  background: #fff3e8;
  font-size: 11px;
  line-height: 1.6;
}

.card-foot {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 12px;
}

.card-foot :deep(.el-button) {
  flex: 1;
  border-radius: 8px;
}

.card-wait {
  color: #809284;
  font-size: 11px;
  line-height: 1.6;
}

.state-panel {
  padding: 60px 20px;
  border: 1px dashed #e4d6c5;
  border-radius: 15px;
  color: #958274;
  background: rgba(255, 253, 249, 0.66);
  font-size: 13px;
  text-align: center;
}

@media (max-width: 1000px) {
  .kds-columns {
    grid-template-columns: 1fr;
  }

  .column-empty {
    padding: 17px 12px;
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
