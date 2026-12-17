<script setup lang="ts">
import { ref } from 'vue'
import {
  onLoad,
  onPullDownRefresh,
  onReachBottom,
  onShow,
} from '@dcloudio/uni-app'
import { fetchOrders } from '@/api/order'
import { ApiRequestError } from '@/api/request'
import { useAuthStore } from '@/stores/auth'
import { useDiningStore } from '@/stores/dining'
import type { CustomerOrder, OrderStatus } from '@/types/customer'
import { useSafeArea } from '@/composables/useSafeArea'
import { formatDateTime, formatPrice } from '@/utils/format'

type TabKey = 'all' | 'active' | 'history'

const auth = useAuthStore()
const dining = useDiningStore()
const { cssVars: safeAreaVars } = useSafeArea()
const tabs: Array<{ key: TabKey; label: string }> = [
  { key: 'all', label: '全部' },
  { key: 'active', label: '进行中' },
  { key: 'history', label: '已结束' },
]

const orders = ref<CustomerOrder[]>([])
const activeTab = ref<TabKey>('all')
const page = ref(1)
const lastPage = ref(1)
const total = ref(0)
const loading = ref(false)
const loadingMore = ref(false)
const loadedOnce = ref(false)
const errorMessage = ref('')

function statusTone(status: OrderStatus | null): string {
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

  return status ? tones[status] ?? 'closed' : 'closed'
}

function previewItems(order: CustomerOrder) {
  return order.items.slice(0, 3)
}

function moreItemsCount(order: CustomerOrder): number {
  return Math.max(0, order.items.length - 3)
}

function goHome() {
  uni.reLaunch({ url: '/pages/index/index' })
}

function goMenu() {
  if (dining.hasContext) {
    uni.navigateTo({ url: '/pages/menu/menu' })
  } else {
    goHome()
  }
}

function goDetail(order: CustomerOrder) {
  uni.navigateTo({
    url: `/pages/order/detail?orderNo=${encodeURIComponent(order.order_no)}`,
  })
}

async function load(reset = true) {
  if (!auth.isLoggedIn) {
    orders.value = []
    loadedOnce.value = true
    loading.value = false
    return
  }

  if (reset) {
    loading.value = true
  } else {
    if (loadingMore.value || page.value >= lastPage.value) {
      return
    }
    loadingMore.value = true
  }

  errorMessage.value = ''
  const targetPage = reset ? 1 : page.value + 1

  try {
    const result = await fetchOrders({
      scope: activeTab.value,
      page: targetPage,
      per_page: 15,
    })
    orders.value = reset ? result.items : [...orders.value, ...result.items]
    page.value = result.pagination.current_page
    lastPage.value = result.pagination.last_page
    total.value = result.pagination.total
  } catch (error) {
    errorMessage.value = error instanceof ApiRequestError
      ? error.message
      : '订单加载失败，请稍后重试'
  } finally {
    loading.value = false
    loadingMore.value = false
    loadedOnce.value = true
    uni.stopPullDownRefresh()
  }
}

function changeTab(tab: TabKey) {
  if (activeTab.value === tab) {
    return
  }

  activeTab.value = tab
  void load(true)
}

function handleLogin() {
  auth.requireLogin('/pages/orders/orders')
}

onLoad(() => {
  if (!auth.requireLogin('/pages/orders/orders')) {
    return
  }

  void load(true)
})

onShow(() => {
  if (!auth.requireLogin('/pages/orders/orders')) {
    return
  }

  if (loadedOnce.value) {
    void load(true)
  }
})

onPullDownRefresh(() => {
  void load(true)
})

onReachBottom(() => {
  void load(false)
})
</script>

<template>
  <view class="orders-page" :style="safeAreaVars">
    <view class="top-card">
      <text class="top-kicker">YOUR SAVOR MOMENTS</text>
      <text class="top-title">我的订单</text>
      <text class="top-desc">每一顿好味道，都在这里留个记录。</text>
      <view class="top-meta">
        <text v-if="auth.isLoggedIn">{{ auth.user?.nickname || auth.user?.name || '微信用户' }}</text>
        <text v-else>登录后查看你的订单</text>
        <text v-if="loadedOnce && auth.isLoggedIn">{{ total }} 笔订单</text>
      </view>
    </view>

    <view class="tab-row">
      <view
        v-for="tab in tabs"
        :key="tab.key"
        class="tab-item"
        :class="{ active: activeTab === tab.key }"
        @click="changeTab(tab.key)"
      >
        <text>{{ tab.label }}</text>
        <text v-if="tab.key === 'all' && activeTab === 'all' && loadedOnce && auth.isLoggedIn" class="tab-count">{{ total }}</text>
      </view>
    </view>

    <view v-if="errorMessage" class="error-box">{{ errorMessage }}</view>

    <view v-if="loading && orders.length === 0" class="state-panel">
      <text class="state-mark">单</text>
      <text class="state-title">正在翻看你的订单…</text>
    </view>

    <view v-else-if="!auth.isLoggedIn && loadedOnce" class="state-panel">
      <text class="state-mark">登</text>
      <text class="state-title">登录后查看订单</text>
      <text class="state-desc">在微信小程序中登录后，就能看到点餐记录和出餐进度。</text>
      <button class="state-button" @click="handleLogin">微信授权登录</button>
    </view>

    <view v-else-if="loadedOnce && orders.length === 0" class="state-panel">
      <text class="state-mark">味</text>
      <text class="state-title">还没有订单</text>
      <text class="state-desc">选一道喜欢的菜，开启今天的好食光。</text>
      <button class="state-button" @click="goMenu">去点餐</button>
    </view>

    <view v-else class="order-list">
      <view v-for="order in orders" :key="order.order_no" class="order-card" @click="goDetail(order)">
        <view class="order-head">
          <view class="order-heading">
            <text class="order-type">
              {{ order.order_type_label || (order.table_id ? '堂食' : '自提') }}
              <text v-if="order.table_no" class="order-table"> · {{ order.table_no }} 桌</text>
            </text>
            <text class="order-time">{{ formatDateTime(order.created_at) }}</text>
          </view>
          <text class="status-pill" :class="statusTone(order.status)">{{ order.status_label || order.status }}</text>
        </view>

        <view class="order-items">
          <view v-for="item in previewItems(order)" :key="item.id" class="order-item">
            <view class="item-info">
              <text class="item-name">{{ item.dish_name }}</text>
              <text class="item-spec">{{ item.spec_name }} × {{ item.quantity }}</text>
            </view>
            <text class="item-amount">{{ formatPrice(item.amount) }}</text>
          </view>
          <text v-if="moreItemsCount(order) > 0" class="more-items">另有 {{ moreItemsCount(order) }} 种菜品</text>
        </view>

        <view class="order-foot">
          <text class="order-no">No. {{ order.order_no }}</text>
          <view class="order-amount">
            <text class="amount-label">实付</text>
            <text class="amount-value">{{ formatPrice(order.paid_amount || order.pay_amount) }}</text>
            <text class="detail-link">{{ order.status === 'WAIT_PAY' ? '去支付 →' : '查看详情 →' }}</text>
          </view>
        </view>
      </view>

      <view v-if="loadingMore" class="list-foot">正在加载更多…</view>
      <view v-else-if="page >= lastPage && orders.length > 0" class="list-foot">已经看到全部订单啦</view>
    </view>
  </view>
</template>

<style lang="scss" scoped>
.orders-page {
  min-height: 100vh;
  padding: 28rpx 28rpx 55rpx;
  padding-bottom: calc(55rpx + constant(safe-area-inset-bottom));
  padding-bottom: calc(55rpx + env(safe-area-inset-bottom));
  padding-bottom: calc(55rpx + var(--safe-area-bottom, 0px));
  box-sizing: border-box;
  background:
    radial-gradient(circle at 100% 0, rgba(242, 172, 113, 0.12), transparent 32%),
    #fbf5ed;
  box-sizing: border-box;
}

.top-card {
  padding: 35rpx 32rpx 31rpx;
  border-radius: 30rpx;
  color: #fff8ef;
  background:
    radial-gradient(circle at 96% 4%, rgba(255, 179, 108, 0.45), transparent 34%),
    linear-gradient(135deg, #332217, #5d3020 62%, #a34a28);
}

.top-kicker {
  color: #e7bb98;
  font-size: 18rpx;
  font-weight: 700;
  letter-spacing: 3rpx;
}

.top-title {
  display: block;
  margin-top: 7rpx;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 51rpx;
  font-weight: 700;
  letter-spacing: 1rpx;
}

.top-desc {
  display: block;
  margin-top: 9rpx;
  color: #e5c6ad;
  font-size: 24rpx;
}

.top-meta {
  display: flex;
  justify-content: space-between;
  gap: 18rpx;
  margin-top: 28rpx;
  padding-top: 19rpx;
  border-top: 1rpx solid rgba(255, 224, 198, 0.16);
  color: #d8b498;
  font-size: 22rpx;
}

.tab-row {
  display: flex;
  gap: 9rpx;
  margin-top: 25rpx;
  padding: 6rpx;
  border: 1rpx solid #e8dccf;
  border-radius: 19rpx;
  background: #f1e8de;
}

.tab-item {
  display: flex;
  flex: 1;
  align-items: center;
  justify-content: center;
  gap: 8rpx;
  padding: 16rpx 10rpx;
  border-radius: 14rpx;
  color: #8b7565;
  font-size: 25rpx;
  text-align: center;
}

.tab-item.active {
  color: #9a431f;
  background: #fffaf3;
  box-shadow: 0 4rpx 12rpx rgba(89, 54, 28, 0.07);
  font-weight: 600;
}

.tab-count {
  color: #b18d76;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 21rpx;
}

.error-box {
  margin-top: 20rpx;
  padding: 20rpx 24rpx;
  border: 1rpx solid #efc7b5;
  border-radius: 18rpx;
  color: #a34825;
  background: #fff1e8;
  font-size: 24rpx;
  line-height: 1.7;
}

.order-list {
  display: flex;
  flex-direction: column;
  gap: 20rpx;
  margin-top: 23rpx;
}

.order-card {
  padding: 25rpx 26rpx 21rpx;
  border: 1rpx solid #ecdfd2;
  border-radius: 25rpx;
  background: rgba(255, 253, 249, 0.97);
  box-shadow: 0 16rpx 42rpx -38rpx rgba(91, 54, 30, 0.45);
}

.order-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14rpx;
}

.order-heading {
  display: flex;
  min-width: 0;
  flex-direction: column;
  gap: 6rpx;
}

.order-type {
  color: #3f2c1e;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 30rpx;
  font-weight: 700;
}

.order-table {
  color: #a26c4b;
  font-family: 'PingFang SC', 'Microsoft YaHei', sans-serif;
  font-size: 24rpx;
  font-weight: 500;
}

.order-time {
  color: #a28c7b;
  font-size: 22rpx;
}

.status-pill {
  flex: 0 0 auto;
  padding: 7rpx 15rpx;
  border-radius: 999rpx;
  color: #816b5c;
  background: #f1eae2;
  font-size: 21rpx;
  font-weight: 600;
}

.status-pill.waiting {
  color: #7f6b5e;
  background: #eee7df;
}

.status-pill.paid {
  color: #9e4821;
  background: #ffeadb;
}

.status-pill.cooking {
  color: #956315;
  background: #fff2ce;
}

.status-pill.ready {
  color: #2f6b4a;
  background: #e7f2e8;
}

.status-pill.done {
  color: #526e83;
  background: #eaf1f5;
}

.status-pill.closed,
.status-pill.refund {
  color: #8e7878;
  background: #f0e9e8;
}

.order-items {
  margin-top: 19rpx;
  padding: 14rpx 17rpx;
  border-radius: 16rpx;
  background: #fbf3e9;
}

.order-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 15rpx;
  padding: 9rpx 0;
}

.item-info {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 3rpx;
}

.item-name {
  overflow: hidden;
  color: #604834;
  font-size: 25rpx;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.item-spec {
  color: #a08c7a;
  font-size: 21rpx;
}

.item-amount {
  flex: 0 0 auto;
  color: #76553e;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 25rpx;
}

.more-items {
  display: block;
  margin-top: 5rpx;
  color: #aa927f;
  font-size: 21rpx;
}

.order-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14rpx;
  margin-top: 19rpx;
}

.order-no {
  overflow: hidden;
  color: #b09b88;
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 19rpx;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.order-amount {
  display: flex;
  flex: 0 0 auto;
  align-items: baseline;
  gap: 7rpx;
}

.amount-label {
  color: #a18b78;
  font-size: 20rpx;
}

.amount-value {
  color: #9f4924;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 31rpx;
  font-weight: 700;
}

.detail-link {
  margin-left: 6rpx;
  color: #b05831;
  font-size: 22rpx;
}

.list-foot {
  padding: 20rpx 0 5rpx;
  color: #aa9685;
  font-size: 22rpx;
  text-align: center;
}

.state-panel {
  display: flex;
  align-items: center;
  flex-direction: column;
  gap: 15rpx;
  margin-top: 49rpx;
  padding: 65rpx 30rpx;
  border: 1rpx dashed #e4d5c3;
  border-radius: 28rpx;
  color: #917c6d;
  background: rgba(255, 253, 249, 0.72);
  text-align: center;
}

.state-mark {
  display: flex;
  width: 92rpx;
  height: 92rpx;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  color: #b77d56;
  background: #fff0e1;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 43rpx;
  font-weight: 700;
}

.state-title {
  color: #5d4737;
  font-size: 30rpx;
  font-weight: 600;
}

.state-desc {
  color: #a08b7a;
  font-size: 24rpx;
  line-height: 1.75;
}

.state-button {
  width: 280rpx;
  height: 77rpx;
  margin: 9rpx 0 0;
  padding: 0;
  border-radius: 999rpx;
  color: #fff8ef;
  background: #c45b2f;
  font-size: 26rpx;
  font-weight: 600;
  line-height: 77rpx;
}

.state-button::after {
  border: 0;
}
</style>
