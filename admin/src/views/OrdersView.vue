<script setup lang="ts">
import { ref, watch } from 'vue'
import { ElButton, ElMessage, ElMessageBox } from 'element-plus'
import {
  acceptStoreOrder,
  completeStoreOrder,
  fetchStoreOrders,
  readyStoreOrder,
  refundStoreOrder,
  verifyStoreOrderPickup,
} from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type {
  OrderStatus,
  Pagination,
  StoreOrder,
} from '@/types/admin'
import { formatDateTime, formatMoney } from '@/utils/format'

type TabKey = 'ALL' | OrderStatus
type OrderAction = 'accept' | 'ready' | 'complete' | 'refund'

const auth = useAuthStore()
const orders = ref<StoreOrder[]>([])
const pagination = ref<Pagination>({
  current_page: 1,
  per_page: 20,
  total: 0,
  last_page: 1,
})
const activeStatus = ref<TabKey>('ALL')
const loading = ref(false)
const errorMessage = ref('')
const actionKey = ref('')
const statusTabs: Array<{ key: TabKey; label: string }> = [
  { key: 'ALL', label: '全部订单' },
  { key: 'PAID', label: '待接单' },
  { key: 'PREPARING', label: '制作中' },
  { key: 'READY', label: '待取餐' },
  { key: 'COMPLETED', label: '已完成' },
]

function statusTone(status: OrderStatus): string {
  const tones: Partial<Record<OrderStatus, string>> = {
    WAIT_PAY: 'waiting',
    PAID: 'paid',
    PREPARING: 'cooking',
    READY: 'ready',
    COMPLETED: 'done',
    CLOSED: 'closed',
    REFUNDING: 'refund',
    REFUNDED: 'refund',
  }

  return tones[status] ?? 'closed'
}

function isActing(order: StoreOrder, action: OrderAction): boolean {
  return actionKey.value === `${order.order_no}:${action}`
}

function isVerifying(order: StoreOrder): boolean {
  return actionKey.value === `${order.order_no}:verify`
}

async function load(page = 1) {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    const result = await fetchStoreOrders({
      store_id: storeId,
      status: activeStatus.value === 'ALL' ? undefined : activeStatus.value,
      page,
      per_page: pagination.value.per_page,
    })
    orders.value = result.items
    pagination.value = result.pagination
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '订单列表加载失败'
  } finally {
    loading.value = false
  }
}

function changeTab(status: TabKey) {
  if (activeStatus.value === status) {
    return
  }

  activeStatus.value = status
  void load(1)
}

async function runAction(order: StoreOrder, action: OrderAction) {
  if (actionKey.value) {
    return
  }

  if (action === 'refund') {
    try {
      await ElMessageBox.confirm(
        `确认对订单 ${order.order_no} 发起全额退款吗？款项将原路退回给顾客，退款成功后订单状态会变为已退款。`,
        '发起全额退款',
        {
          confirmButtonText: '确认退款',
          cancelButtonText: '再想想',
          type: 'warning',
        },
      )
    } catch {
      return
    }
  }

  actionKey.value = `${order.order_no}:${action}`

  try {
    if (action === 'accept') {
      await acceptStoreOrder(order.order_no)
      ElMessage.success('已接单，开始备餐')
    } else if (action === 'ready') {
      await readyStoreOrder(order.order_no)
      ElMessage.success('已出餐')
    } else if (action === 'complete') {
      await completeStoreOrder(order.order_no)
      ElMessage.success('订单已完成，桌台已转为待清台')
    } else {
      await refundStoreOrder(order.order_no, '后台发起全额退款')
      ElMessage.success('退款申请已提交，等待微信退款结果')
    }
    await load(pagination.value.current_page)
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '操作失败，请稍后重试')
  } finally {
    actionKey.value = ''
  }
}

async function verifyPickup(order: StoreOrder) {
  if (actionKey.value) {
    return
  }

  let code = ''

  try {
    const result = await ElMessageBox.prompt(
      '请输入顾客出示的 6 位取餐码，核对后完成核销。',
      '核销取餐码',
      {
        confirmButtonText: '核销',
        cancelButtonText: '取消',
        closeOnClickModal: false,
        inputPlaceholder: '例如 AB12CD',
        inputValidator: (value: string) =>
          /^[A-Za-z0-9]{6}$/.test(value.trim()) ? true : '请输入 6 位字母或数字取餐码',
      },
    )
    code = result.value.trim()
  } catch {
    return
  }

  actionKey.value = `${order.order_no}:verify`

  try {
    await verifyStoreOrderPickup(order.order_no, code)
    ElMessage.success('取餐码核销成功，订单已完成')
    await load(pagination.value.current_page)
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '核销失败，请核对取餐码后重试')
  } finally {
    actionKey.value = ''
  }
}

watch(
  () => auth.currentStoreId,
  () => {
    orders.value = []
    activeStatus.value = 'ALL'
    pagination.value.current_page = 1
    void load(1)
  },
  { immediate: true },
)
</script>

<template>
  <div class="orders-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">Operations / ORDERS</p>
        <h2>订单工作台</h2>
        <p class="heading-desc">接单、出餐、完成取餐依次推进；状态更新带版本保护。</p>
      </div>
      <el-button class="refresh-button" :loading="loading" @click="load(pagination.current_page)">刷新订单</el-button>
    </section>

    <div class="filter-row">
      <div class="status-tabs" role="tablist" aria-label="订单状态筛选">
        <button
          v-for="tab in statusTabs"
          :key="tab.key"
          type="button"
          role="tab"
          class="status-tab"
          :class="{ active: activeStatus === tab.key }"
          :aria-selected="activeStatus === tab.key"
          @click="changeTab(tab.key)"
        >
          {{ tab.label }}
        </button>
      </div>
      <span class="order-total">共 {{ pagination.total }} 单</span>
    </div>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <Transition name="order-state" mode="out-in">
      <div v-if="loading && orders.length === 0" key="loading" class="state-panel">
        正在读取订单…
      </div>
      <div v-else-if="orders.length === 0" key="empty" class="state-panel">
        <span class="state-mark">空</span>
        <strong>这个状态下暂时没有订单</strong>
        <p>新支付订单会自动出现在「待接单」中，稍后点击刷新即可。</p>
      </div>
      <TransitionGroup
        v-else
        key="orders"
        v-loading="loading"
        name="order-list"
        tag="div"
        class="order-grid"
      >
        <article v-for="order in orders" :key="order.order_no" class="order-card">
          <header class="order-head">
            <div class="order-identity">
              <span class="order-number">#{{ order.order_no }}</span>
              <div class="order-tags">
                <span>{{ order.order_type_label }}</span>
                <span v-if="order.table_no">桌台 {{ order.table_no }}</span>
                <span v-else>自提</span>
                <span v-if="order.pickup_code" class="pickup-tag">取餐码 {{ order.pickup_code }}</span>
              </div>
            </div>
            <span class="status-pill" :class="statusTone(order.status)">{{ order.status_label }}</span>
          </header>

          <div class="order-times">
            <span>下单 {{ formatDateTime(order.created_at) }}</span>
            <span v-if="order.paid_at">支付 {{ formatDateTime(order.paid_at) }}</span>
          </div>

          <ul class="order-items">
            <li v-for="item in order.items" :key="item.id">
              <span class="item-main">
                <strong>{{ item.dish_name }}</strong>
                <small>{{ item.spec_name }} × {{ item.quantity }}</small>
              </span>
              <span class="item-price">{{ formatMoney(item.amount) }}</span>
            </li>
          </ul>

          <p v-if="order.remark" class="order-remark">顾客备注 · {{ order.remark }}</p>
          <p v-if="order.refund_amount > 0" class="order-remark">已退款 · {{ formatMoney(order.refund_amount) }}</p>

          <footer class="order-foot">
            <span class="order-paid">
              <small>{{ order.paid_amount > 0 ? '实付' : '应付' }}</small>
              {{ formatMoney(order.paid_amount > 0 ? order.paid_amount : order.pay_amount) }}
            </span>
            <div class="order-actions">
              <el-button
                v-if="['PAID', 'PREPARING', 'READY'].includes(order.status) && auth.can('orders.refund')"
                type="danger"
                plain
                :loading="isActing(order, 'refund')"
                @click="runAction(order, 'refund')"
              >
                全额退款
              </el-button>
              <el-button
                v-if="order.status === 'REFUNDING' && auth.can('orders.refund')"
                type="danger"
                plain
                :loading="isActing(order, 'refund')"
                @click="runAction(order, 'refund')"
              >
                重试退款
              </el-button>
              <el-button
                v-if="order.status === 'PAID' && auth.can('orders.accept')"
                type="primary"
                :loading="isActing(order, 'accept')"
                @click="runAction(order, 'accept')"
              >
                接单
              </el-button>
              <el-button
                v-if="order.status === 'PREPARING' && auth.can('orders.ready')"
                type="primary"
                :loading="isActing(order, 'ready')"
                @click="runAction(order, 'ready')"
              >
                出餐
              </el-button>
              <el-button
                v-if="order.status === 'READY' && auth.can('orders.complete')"
                type="success"
                :loading="isActing(order, 'complete')"
                @click="runAction(order, 'complete')"
              >
                完成取餐
              </el-button>
              <el-button
                v-if="order.status === 'READY' && auth.can('orders.complete')"
                type="primary"
                plain
                :loading="isVerifying(order)"
                @click="verifyPickup(order)"
              >
                核销取餐码
              </el-button>
              <span v-if="order.status === 'PAID' && !auth.can('orders.accept')" class="no-action">
                待前台接单
              </span>
              <span v-if="order.status === 'PREPARING' && !auth.can('orders.ready')" class="no-action">
                后厨制作中
              </span>
            </div>
          </footer>
        </article>
      </TransitionGroup>
    </Transition>

    <div v-if="pagination.last_page > 1" class="pagination-bar">
      <el-button
        :disabled="pagination.current_page <= 1"
        @click="load(pagination.current_page - 1)"
      >
        上一页
      </el-button>
      <span>第 {{ pagination.current_page }} / {{ pagination.last_page }} 页</span>
      <el-button
        :disabled="pagination.current_page >= pagination.last_page"
        @click="load(pagination.current_page + 1)"
      >
        下一页
      </el-button>
    </div>
  </div>
</template>

<style scoped>
.orders-page {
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
  font-family: var(--font-sans);
  font-size: clamp(28px, 3vw, 38px);
  letter-spacing: -0.02em;
}

.heading-desc {
  margin: 10px 0 0;
  color: var(--ink-soft);
  font-size: 13px;
}

.filter-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 15px;
}

.status-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 7px;
  padding: 5px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: var(--paper);
}

.status-tab {
  padding: 8px 14px;
  border: 0;
  border-radius: 8px;
  color: var(--ink-soft);
  background: transparent;
  font-size: 12px;
  cursor: pointer;
  transition:
    color 0.22s ease,
    background-color 0.22s ease,
    box-shadow 0.22s ease,
    transform 0.22s ease;
}

.status-tab:active {
  transform: scale(0.97);
}

.status-tab:hover {
  color: var(--ink);
}

.status-tab.active {
  color: var(--accent-dark);
  background: var(--surface);
  box-shadow: 0 2px 8px rgba(90, 55, 30, 0.08);
  font-weight: 600;
}

.order-total {
  color: var(--ink-soft);
  font-size: 12px;
  white-space: nowrap;
}

.error-box {
  margin: 0;
  padding: 12px 16px;
  border: 1px solid var(--line);
  border-radius: 10px;
  color: var(--brand-dark);
  background: var(--brand-soft);
  font-size: 13px;
}

.order-grid {
  display: grid;
  gap: 16px;
  grid-template-columns: repeat(2, minmax(0, 1fr));
}

.order-state-enter-active,
.order-state-leave-active {
  transition:
    opacity 0.18s ease,
    transform 0.18s ease;
}

.order-state-enter-from,
.order-state-leave-to {
  opacity: 0;
  transform: translateY(6px);
}

.order-list-enter-active,
.order-list-leave-active,
.order-list-move {
  transition:
    opacity 0.22s ease,
    transform 0.22s ease;
}

.order-list-enter-from,
.order-list-leave-to {
  opacity: 0;
  transform: translateY(10px) scale(0.985);
}

.order-card {
  display: flex;
  min-width: 0;
  flex-direction: column;
  padding: 21px 22px 19px;
  border: 1px solid var(--line);
  border-radius: 15px;
  background: rgba(255, 253, 249, 0.94);
  box-shadow: var(--shadow-sm);
}

.order-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.order-identity {
  min-width: 0;
}

.order-number {
  display: block;
  overflow: hidden;
  color: var(--ink);
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 13px;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.order-tags {
  display: flex;
  gap: 6px;
  margin-top: 9px;
}

.order-tags span {
  padding: 3px 7px;
  border-radius: 5px;
  color: var(--ink-soft);
  background: var(--paper);
  font-size: var(--text-xs);
}

.order-tags span.pickup-tag {
  color: var(--accent-dark);
  background: var(--accent-soft);
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-weight: 600;
  letter-spacing: 0.04em;
}

.status-pill {
  flex: 0 0 auto;
  padding: 5px 9px;
  border-radius: 999px;
  color: var(--ink-soft);
  background: var(--paper);
  font-size: var(--text-xs);
  font-weight: 600;
}

.status-pill.paid {
  color: var(--accent-dark);
  background: var(--accent-soft);
}

.status-pill.cooking {
  color: var(--warning);
  background: var(--warning-soft);
}

.status-pill.ready {
  color: var(--brand);
  background: var(--tone-cooking-soft);
}

.status-pill.done {
  color: var(--tone-ready);
  background: var(--tone-ready-soft);
}

.status-pill.closed,
.status-pill.refund {
  color: var(--ink-muted);
  background: var(--tone-refund-soft);
}

.status-pill.waiting {
  color: var(--ink-muted);
  background: var(--paper);
}

.order-times {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 15px;
  margin-top: 12px;
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.order-items {
  display: grid;
  gap: 9px;
  margin: 16px 0 0;
  padding: 15px 0 0;
  border-top: 1px dashed var(--line);
  list-style: none;
}

.order-items li {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.item-main {
  min-width: 0;
}

.item-main strong,
.item-main small {
  display: block;
}

.item-main strong {
  color: var(--ink);
  font-size: 13px;
  font-weight: 600;
}

.item-main small {
  margin-top: 3px;
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.item-price {
  color: var(--ink-soft);
  font-family: var(--font-sans);
  font-size: 13px;
  white-space: nowrap;
}

.order-remark {
  margin: 15px 0 0;
  padding: 9px 11px;
  border-left: 2px solid var(--accent);
  border-radius: 0 6px 6px 0;
  color: var(--ink-muted);
  background: var(--brand-soft);
  font-size: var(--text-xs);
  line-height: 1.6;
}

.order-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 15px;
  margin-top: auto;
  padding-top: 17px;
}

.order-paid {
  color: var(--ink);
  font-family: var(--font-sans);
  font-size: 21px;
  font-weight: 700;
}

.order-paid small {
  margin-right: 5px;
  color: var(--ink-muted);
  font-family: var(--font-sans);
  font-size: var(--text-xs);
  font-weight: 400;
}

.order-actions {
  display: flex;
  align-items: center;
  gap: 7px;
}

.order-actions :deep(.el-button) {
  border-radius: 8px;
}

.no-action {
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.state-panel {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 64px 20px;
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
  font-family: var(--font-sans);
  font-size: 20px;
}

.state-panel strong {
  color: var(--ink-soft);
  font-size: 14px;
}

.state-panel p {
  margin: 0;
  font-size: 12px;
  line-height: 1.8;
}

.pagination-bar {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 14px;
  color: var(--ink-muted);
  font-size: 12px;
}

@media (prefers-reduced-motion: reduce) {
  .status-tab,
  .order-state-enter-active,
  .order-state-leave-active,
  .order-list-enter-active,
  .order-list-leave-active,
  .order-list-move {
    transition: none;
  }

  .status-tab:active {
    transform: none;
  }
}

@media (max-width: 1080px) {
  .order-grid {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 620px) {
  .page-heading {
    align-items: center;
  }

  .heading-desc {
    max-width: 230px;
    line-height: 1.7;
  }

  .filter-row {
    align-items: flex-start;
    flex-direction: column;
  }

  .order-card {
    padding: 18px 16px 16px;
  }
}
</style>
