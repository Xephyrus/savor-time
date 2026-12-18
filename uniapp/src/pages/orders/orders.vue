<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { onLoad, onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import { fetchOrders } from '@/api/order'
import { ApiRequestError } from '@/api/request'
import { useSafeArea } from '@/composables/useSafeArea'
import { useAuthStore } from '@/stores/auth'
import { useDiningStore } from '@/stores/dining'
import type { CustomerOrder, OrderStatus } from '@/types/customer'
import { formatDateTime, formatPrice } from '@/utils/format'
import { switchTab } from '@/utils/navigate'

type TabKey = 'all' | 'active' | 'history'

interface TabPane {
  orders: CustomerOrder[]
  page: number
  lastPage: number
  loading: boolean
  loadingMore: boolean
  loadedOnce: boolean
  errorMessage: string
}

function createPane(): TabPane {
  return {
    orders: [],
    page: 1,
    lastPage: 1,
    loading: false,
    loadingMore: false,
    loadedOnce: false,
    errorMessage: '',
  }
}

const auth = useAuthStore()
const dining = useDiningStore()
const { cssVars: safeAreaVars } = useSafeArea()
const tabs: Array<{ key: TabKey; label: string }> = [
  { key: 'all', label: '全部' },
  { key: 'active', label: '进行中' },
  { key: 'history', label: '已结束' },
]

const current = ref(0)
const swipeDuration = ref(0)
const panes = reactive<Record<TabKey, TabPane>>({
  all: { ...createPane(), loading: true },
  active: createPane(),
  history: createPane(),
})

const activeTab = computed(() => tabs[current.value]?.key ?? 'all')
const activePane = computed(() => panes[activeTab.value])

function enableSwipeAnimation() {
  if (swipeDuration.value > 0) {
    return
  }
  setTimeout(() => {
    swipeDuration.value = 280
  }, 50)
}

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

function firstItemName(order: CustomerOrder): string {
  return order.items[0]?.dish_name || '好食光订单'
}

function itemInitial(order: CustomerOrder): string {
  return firstItemName(order).slice(0, 1)
}

function itemCount(order: CustomerOrder): number {
  return order.items.reduce((sum, item) => sum + item.quantity, 0)
}

function goMenu() {
  if (dining.hasContext) {
    switchTab('/pages/menu/menu')
  } else {
    switchTab('/pages/index/index')
  }
}

function goDetail(order: CustomerOrder) {
  uni.navigateTo({
    url: `/pages/order/detail?orderNo=${encodeURIComponent(order.order_no)}`,
  })
}

function reorder(_order: CustomerOrder) {
  if (dining.hasContext) {
    switchTab('/pages/menu/menu')
    return
  }

  switchTab('/pages/index/index')
  uni.showToast({ title: '请先扫码进入门店后再点餐', icon: 'none' })
}

async function loadTab(tab: TabKey, reset = true, silent = false) {
  const pane = panes[tab]

  if (!auth.isLoggedIn) {
    pane.orders = []
    pane.loadedOnce = true
    pane.loading = false
    pane.loadingMore = false
    return
  }

  if (reset) {
    if (!silent || !pane.loadedOnce || pane.orders.length === 0) {
      pane.loading = !pane.loadedOnce || pane.orders.length === 0
    }
  } else {
    if (pane.loadingMore || pane.page >= pane.lastPage) {
      return
    }
    pane.loadingMore = true
  }

  pane.errorMessage = ''
  const targetPage = reset ? 1 : pane.page + 1

  try {
    const result = await fetchOrders({
      scope: tab,
      page: targetPage,
      per_page: 15,
    })
    pane.orders = reset ? result.items : [...pane.orders, ...result.items]
    pane.page = result.pagination.current_page
    pane.lastPage = result.pagination.last_page
  } catch (error) {
    pane.errorMessage = error instanceof ApiRequestError
      ? error.message
      : '订单加载失败，请稍后重试'
  } finally {
    pane.loading = false
    pane.loadingMore = false
    pane.loadedOnce = true
    if (tab === activeTab.value) {
      uni.stopPullDownRefresh()
    }
  }
}

function ensureTab(tab: TabKey, silent = false) {
  const pane = panes[tab]
  if (!pane.loadedOnce) {
    void loadTab(tab, true, false)
    return
  }
  void loadTab(tab, true, silent)
}

function changeTab(index: number) {
  if (index === current.value) {
    return
  }
  enableSwipeAnimation()
  current.value = index
  ensureTab(tabs[index].key, true)
}

function onSwiperChange(event: { detail: { current: number } }) {
  const index = event.detail.current
  enableSwipeAnimation()
  if (index === current.value) {
    return
  }
  current.value = index
  ensureTab(tabs[index].key, true)
}

function isPaneBooting(tab: TabKey): boolean {
  const pane = panes[tab]
  return !pane.loadedOnce || (pane.loading && pane.orders.length === 0)
}

function onPaneScrollToLower(tab: TabKey) {
  void loadTab(tab, false)
}

function handleLogin() {
  auth.requireLogin('/pages/orders/orders')
}

onLoad(() => {
  if (!auth.requireLogin('/pages/orders/orders')) {
    return
  }

  panes.all.loading = true
  void loadTab('all', true, false)
})

onShow(() => {
  if (!auth.requireLogin('/pages/orders/orders')) {
    return
  }

  const pane = panes[activeTab.value]
  // 首屏加载中不重复触发，避免与 onLoad 抢跑造成闪白
  if (pane.loadedOnce && !pane.loading) {
    void loadTab(activeTab.value, true, true)
  }
})

onPullDownRefresh(() => {
  void loadTab(activeTab.value, true, false)
})
</script>

<template>
  <view class="orders-page" :style="safeAreaVars">
    <view class="tab-row">
      <view
        v-for="(tab, index) in tabs"
        :key="tab.key"
        class="tab-item"
        :class="{ active: current === index }"
        @click="changeTab(index)"
      >
        <text class="tab-label">{{ tab.label }}</text>
      </view>
    </view>

    <view class="body">
      <view v-if="!auth.isLoggedIn && activePane.loadedOnce" class="pane-cover">
        <view class="pane-cover-inner">
          <text class="state-title">登录后查看订单</text>
          <button class="state-button" @click="handleLogin">微信授权登录</button>
        </view>
      </view>

      <swiper
        v-else
        class="order-swiper"
        :current="current"
        :duration="swipeDuration"
        :skip-hidden-item-layout="true"
        @change="onSwiperChange"
        @animationfinish="enableSwipeAnimation"
      >
        <swiper-item v-for="tab in tabs" :key="tab.key">
          <view class="pane">
            <scroll-view
              scroll-y
              class="order-scroll"
              :show-scrollbar="false"
              @scrolltolower="onPaneScrollToLower(tab.key)"
            >
              <view v-if="panes[tab.key].errorMessage" class="error-box">
                {{ panes[tab.key].errorMessage }}
              </view>

              <view
                v-for="order in panes[tab.key].orders"
                :key="order.order_no"
                class="order-card"
                @click="goDetail(order)"
              >
                <view class="order-head">
                  <view class="head-left">
                    <text class="type-tag">
                      {{ order.order_type_label || (order.table_id ? '堂食' : '自提') }}
                    </text>
                    <text class="store-text">
                      好食光{{ order.table_no ? ` · ${order.table_no}桌` : '' }}
                    </text>
                    <SavorIcon name="chevron" variant="bare" size="xs" tone="muted" />
                  </view>
                  <text class="status" :class="statusTone(order.status)">
                    {{ order.status_label || order.status }}
                  </text>
                </view>

                <view class="order-body">
                  <view class="thumb">{{ itemInitial(order) }}</view>
                  <view class="body-main">
                    <text class="item-name">{{ firstItemName(order) }}</text>
                    <text class="time">{{ formatDateTime(order.created_at) }}</text>
                  </view>
                  <view class="body-right">
                    <text class="count">共{{ itemCount(order) }}件</text>
                    <text class="amount">{{ formatPrice(order.pay_amount) }}</text>
                  </view>
                </view>

                <view class="order-foot" @click.stop>
                  <text class="more" @click="goDetail(order)">更多</text>
                  <button class="again-btn" @click="reorder(order)">再来一单</button>
                </view>
              </view>

              <view v-if="panes[tab.key].loadingMore" class="more-tip">加载更多…</view>
              <view class="bottom-space"></view>
            </scroll-view>

            <!-- 同一套空态骨架：加载/空态叠字交叉淡入，按钮延后淡入 -->
            <view
              v-if="panes[tab.key].orders.length === 0"
              class="pane-cover"
            >
              <view class="pane-cover-inner">
                <view class="state-title-wrap">
                  <view
                    class="state-title"
                    :class="{ show: isPaneBooting(tab.key) }"
                  >
                    正在加载订单…
                  </view>
                  <view
                    class="state-title"
                    :class="{ show: !isPaneBooting(tab.key) }"
                  >
                    还没有订单
                  </view>
                </view>
                <button
                  class="state-button"
                  :class="{ ready: !isPaneBooting(tab.key) }"
                  :disabled="isPaneBooting(tab.key)"
                  @click="goMenu"
                >
                  去点餐
                </button>
              </view>
            </view>
          </view>
        </swiper-item>
      </swiper>
    </view>
  </view>
</template>

<style lang="scss">
/* 订单为 tab 页：用 page 高度，避免 100vh 与原生 tabBar 抢高度导致空态上下跳 */
page {
  height: 100%;
  overflow: hidden;
}
</style>

<style lang="scss" scoped>
.orders-page {
  position: relative;
  height: 100%;
  overflow: hidden;
  background: #f5f5f5;
  box-sizing: border-box;
}

.tab-row {
  position: relative;
  z-index: 2;
  display: flex;
  height: 88rpx;
  background: #fff;
  box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.03);
  box-sizing: border-box;
}

.tab-item {
  position: relative;
  display: flex;
  flex: 1;
  align-items: center;
  justify-content: center;
  height: 88rpx;
}

.tab-label {
  color: #8c8c8c;
  font-size: 28rpx;
  font-weight: 600;
  line-height: 1;
}

.tab-item.active .tab-label {
  color: #1a1a1a;
  font-weight: 700;
}

.tab-item.active::after {
  position: absolute;
  bottom: 10rpx;
  left: 50%;
  width: 56rpx;
  height: 6rpx;
  border-radius: 999rpx;
  background: #e60012;
  content: '';
  transform: translateX(-50%);
}

.body {
  position: absolute;
  top: 88rpx;
  right: 0;
  bottom: 0;
  left: 0;
  overflow: hidden;
}

.order-swiper {
  width: 100%;
  height: 100%;
}

.pane {
  position: relative;
  width: 100%;
  height: 100%;
  overflow: hidden;
}

.order-scroll {
  width: 100%;
  height: 100%;
  padding: 20rpx 24rpx;
  box-sizing: border-box;
}

.pane-cover {
  position: absolute;
  inset: 0;
  z-index: 2;
  background: #f5f5f5;
  color: #8c8c8c;
  box-sizing: border-box;
}

.pane-cover-inner {
  position: absolute;
  top: 30%;
  right: 0;
  left: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 0 32rpx;
  box-sizing: border-box;
  /* 固定整块高度，加载↔空态切换时几何中心不变 */
  height: 180rpx;
}

.order-card {
  margin-bottom: 20rpx;
  padding: 28rpx;
  background: #fff;
  border-radius: 24rpx;
  box-shadow: var(--savor-shadow);
}

.order-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.head-left {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 10rpx;
}

.type-tag {
  padding: 4rpx 10rpx;
  border-radius: 6rpx;
  color: #fff;
  background: #e60012;
  font-size: 18rpx;
}

.store-text {
  overflow: hidden;
  color: #1a1a1a;
  font-size: 28rpx;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}


.status {
  padding: 6rpx 14rpx;
  border-radius: 999rpx;
  color: #595959;
  background: #f5f5f5;
  font-size: 22rpx;
  font-weight: 600;
}

.status.waiting,
.status.cooking,
.status.ready {
  color: #e60012;
  background: rgba(230, 0, 18, 0.08);
}

.order-body {
  display: flex;
  gap: 18rpx;
  margin-top: 24rpx;
}

.thumb {
  display: flex;
  width: 112rpx;
  height: 112rpx;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border-radius: 20rpx;
  color: #e60012;
  background: linear-gradient(145deg, #fff5f5, #ffe8e8);
  font-size: 40rpx;
  font-weight: 800;
}

.body-main {
  min-width: 0;
  flex: 1;
}

.item-name {
  display: block;
  overflow: hidden;
  color: #1a1a1a;
  font-size: 28rpx;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.time {
  display: block;
  margin-top: 10rpx;
  color: #8c8c8c;
  font-size: 22rpx;
}

.body-right {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
}

.count {
  color: #8c8c8c;
  font-size: 22rpx;
}

.amount {
  margin-top: 8rpx;
  color: #e60012;
  font-size: 30rpx;
  font-weight: 800;
}

.order-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 24rpx;
  padding-top: 20rpx;
  border-top: 1rpx solid #f0f0f0;
}

.more {
  color: #595959;
  font-size: 24rpx;
}

.again-btn {
  height: 64rpx;
  margin: 0;
  padding: 0 30rpx;
  border-radius: 999rpx;
  color: #fff;
  background: #e60012;
  font-size: 24rpx;
  font-weight: 600;
  line-height: 64rpx;
}

.again-btn::after {
  border: 0;
}

.error-box {
  margin-bottom: 16rpx;
  padding: 20rpx 24rpx;
  border-radius: 16rpx;
  color: #e60012;
  background: #fff5f5;
  font-size: 24rpx;
  text-align: center;
}

.state-title-wrap {
  position: relative;
  width: 100%;
  height: 44rpx;
}

.state-title {
  position: absolute;
  top: 0;
  right: 0;
  left: 0;
  height: 44rpx;
  color: #1a1a1a;
  font-size: 30rpx;
  font-weight: 700;
  line-height: 44rpx;
  text-align: center;
  opacity: 0;
  transition: opacity 0.32s ease;
}

.state-title.show {
  opacity: 1;
}

.state-button {
  width: 280rpx;
  height: 72rpx;
  margin: 28rpx auto 0;
  border-radius: 999rpx;
  color: #fff;
  background: #e60012;
  font-size: 28rpx;
  line-height: 72rpx;
  opacity: 0;
  pointer-events: none;
  transform: translateY(8rpx);
  transition:
    opacity 0.36s ease 0.1s,
    transform 0.36s ease 0.1s;
}

.state-button.ready {
  opacity: 1;
  pointer-events: auto;
  transform: translateY(0);
}

.state-button::after {
  border: 0;
}

.more-tip,
.bottom-space {
  padding: 24rpx;
  color: #bbb;
  font-size: 22rpx;
  text-align: center;
}

.bottom-space {
  height: 40rpx;
}
</style>
