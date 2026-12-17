<script setup lang="ts">
import { computed, ref } from 'vue'
import {
  onLoad,
  onPullDownRefresh,
  onShow,
} from '@dcloudio/uni-app'
import {
  cancelOrder,
  createOrderReview,
  fetchOrderDetail,
  fetchOrderReview,
  reorderOrder,
} from '@/api/order'
import { createOrderPayment } from '@/api/payment'
import { ApiRequestError } from '@/api/request'
import { useAuthStore } from '@/stores/auth'
import { useDiningStore } from '@/stores/dining'
import type {
  CustomerOrder,
  OrderStatus,
  OrderReview,
  PaymentParams,
} from '@/types/customer'
import { useSafeArea } from '@/composables/useSafeArea'
import { formatDateTime, formatPrice } from '@/utils/format'

const { cssVars: safeAreaVars } = useSafeArea()

const auth = useAuthStore()
const dining = useDiningStore()
const orderNo = ref('')
const order = ref<CustomerOrder | null>(null)
const loading = ref(false)
const loadedOnce = ref(false)
const errorMessage = ref('')
const paying = ref(false)
const cancelling = ref(false)
const review = ref<OrderReview | null>(null)
const reviewRating = ref(5)
const reviewContent = ref('')
const reviewSubmitting = ref(false)
const reordering = ref(false)

const activeStatuses: OrderStatus[] = ['PAID', 'PREPARING', 'READY']
const isActive = computed(
  () => Boolean(order.value?.status && activeStatuses.includes(order.value.status)),
)
const isWaitPay = computed(() => order.value?.status === 'WAIT_PAY')
const canReview = computed(() => order.value?.status === 'COMPLETED')
const canReorder = computed(() =>
  Boolean(
    order.value
    && order.value.items.length > 0
    && dining.context.storeId === order.value.store_id,
  ),
)
const timelineSteps = [
  { label: '已支付', desc: '门店已收到订单' },
  { label: '制作中', desc: '后厨正在备餐' },
  { label: '待取餐', desc: '请留意取餐通知' },
  { label: '已完成', desc: '谢谢你的光临' },
]
const currentStage = computed(() => {
  const stages: Partial<Record<OrderStatus, number>> = {
    PAID: 0,
    PREPARING: 1,
    READY: 2,
    COMPLETED: 3,
  }

  return order.value?.status ? stages[order.value.status] ?? -1 : -1
})
const heroSubtitle = computed(() => {
  const current = order.value

  if (!current) {
    return ''
  }

  if (current.status === 'WAIT_PAY') {
    return current.expire_at
      ? `请在 ${formatDateTime(current.expire_at)} 前完成支付`
      : '请尽快完成支付'
  }

  if (current.status === 'CLOSED') {
    return '订单已取消，库存和桌台已释放'
  }

  if (current.status === 'REFUNDING') {
    return '退款处理中，款项将按原支付方式退回'
  }

  if (current.status === 'REFUNDED') {
    return '退款已完成，感谢您的理解与支持'
  }

  if (current.status === 'COMPLETED') {
    return '这一餐已享用完毕，期待下次光临'
  }

  if (current.status === 'READY') {
    return '餐品已准备好，请及时取餐'
  }

  if (current.status === 'PREPARING') {
    return '后厨正在认真准备你的餐品'
  }

  if (current.status === 'PAID') {
    return '支付成功，等待门店接单'
  }

  return current.status_label || ''
})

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

function stepState(index: number): string {
  if (!order.value) {
    return 'upcoming'
  }

  if (order.value.status === 'COMPLETED') {
    return 'done'
  }

  if (index < currentStage.value) {
    return 'done'
  }

  if (index === currentStage.value) {
    return 'current'
  }

  return 'upcoming'
}

function goHome() {
  uni.reLaunch({ url: '/pages/index/index' })
}

function goMenu() {
  if (dining.hasContext) {
    uni.reLaunch({ url: '/pages/menu/menu' })
  } else {
    goHome()
  }
}

function goOrders() {
  uni.redirectTo({ url: '/pages/orders/orders' })
}

async function load(showLoading = true) {
  if (!orderNo.value) {
    errorMessage.value = '缺少订单编号'
    loadedOnce.value = true
    return
  }

  if (!auth.isLoggedIn) {
    loadedOnce.value = true
    loading.value = false
    return
  }

  if (showLoading) {
    loading.value = true
  }

  errorMessage.value = ''

      try {
        order.value = await fetchOrderDetail(orderNo.value)
        if (order.value.status === 'COMPLETED') {
          await loadReview()
        } else {
          review.value = null
        }
  } catch (error) {
    errorMessage.value = error instanceof ApiRequestError
      ? error.message
      : '订单加载失败，请稍后重试'
  } finally {
    loading.value = false
    loadedOnce.value = true
    uni.stopPullDownRefresh()
  }
}

async function loadReview() {
  if (!orderNo.value) {
    return
  }

  try {
    review.value = await fetchOrderReview(orderNo.value)
  } catch {
    review.value = null
  }
}

async function submitReview() {
  if (reviewSubmitting.value || !order.value || review.value) {
    return
  }

  reviewSubmitting.value = true

  try {
    const content = reviewContent.value.trim()
    review.value = await createOrderReview(order.value.order_no, {
      rating: reviewRating.value,
      ...(content ? { content } : {}),
    })
    uni.showToast({ title: '感谢你的评价', icon: 'none', duration: 2200 })
  } catch (error) {
    uni.showToast({
      title: error instanceof ApiRequestError ? error.message : '评价提交失败，请稍后重试',
      icon: 'none',
      duration: 2200,
    })
  } finally {
    reviewSubmitting.value = false
  }
}

async function reorder() {
  if (reordering.value || !order.value || !canReorder.value) {
    return
  }

  reordering.value = true

  try {
    await reorderOrder(order.value.order_no, dining.context.tableId)
    uni.showToast({ title: '已加入购物车', icon: 'none', duration: 1800 })
    uni.navigateTo({ url: '/pages/checkout/checkout' })
  } catch (error) {
    uni.showToast({
      title: error instanceof ApiRequestError ? error.message : '加购失败，请稍后重试',
      icon: 'none',
      duration: 2200,
    })
  } finally {
    reordering.value = false
  }
}

function handleLogin() {
  const query = orderNo.value
    ? `/pages/order/detail?orderNo=${encodeURIComponent(orderNo.value)}`
    : '/pages/orders/orders'
  auth.requireLogin(query)
}

function delay(milliseconds: number): Promise<void> {
  return new Promise((resolve) => {
    setTimeout(resolve, milliseconds)
  })
}

function requestWechatPayment(payment: PaymentParams): Promise<void> {
  return new Promise((resolve, reject) => {
    uni.requestPayment({
      provider: 'wxpay',
      timeStamp: payment.timeStamp,
      nonceStr: payment.nonceStr,
      package: payment.package,
      signType: payment.signType as 'MD5' | 'HMAC-SHA256' | 'RSA',
      paySign: payment.paySign,
      success: () => resolve(),
      fail: (error) => reject(error),
    })
  })
}

function paymentCancelled(error: unknown): boolean {
  if (!error || typeof error !== 'object') {
    return false
  }

  const errMsg = 'errMsg' in error ? String((error as { errMsg?: unknown }).errMsg ?? '') : ''

  return errMsg.toLowerCase().includes('cancel')
}

async function payOrder() {
  if (paying.value || !order.value || order.value.status !== 'WAIT_PAY') {
    return
  }

  paying.value = true
  errorMessage.value = ''

  try {
    const currentOrderNo = order.value.order_no
    const result = await createOrderPayment(currentOrderNo)

    try {
      await requestWechatPayment(result.payment)
    } catch (error) {
      errorMessage.value = paymentCancelled(error)
        ? '已取消支付，可在订单中继续支付'
        : '支付未完成，请稍后重试'
      return
    }

    uni.showLoading({ title: '确认支付结果' })

    try {
      for (let attempt = 0; attempt < 6; attempt += 1) {
        await delay(1000)
        const latest: CustomerOrder = await fetchOrderDetail(currentOrderNo)
        order.value = latest

        if (latest.status && latest.status !== 'WAIT_PAY') {
          uni.showToast({ title: '支付成功', icon: 'success' })
          return
        }
      }

      errorMessage.value = '支付结果确认中，请下拉刷新查看最新状态'
    } catch {
      errorMessage.value = '支付结果确认中，请下拉刷新查看最新状态'
    } finally {
      uni.hideLoading()
    }
  } catch (error) {
    errorMessage.value = error instanceof ApiRequestError
      ? error.message
      : '发起支付失败，请稍后重试'
    uni.showToast({ title: errorMessage.value, icon: 'none' })
  } finally {
    paying.value = false
  }
}

async function cancelCurrentOrder() {
  if (cancelling.value || !order.value) {
    return
  }

  const confirmed = await new Promise<boolean>((resolve) => {
    uni.showModal({
      title: '取消订单',
      content: '取消后会释放库存和桌台，确定取消吗？',
      confirmText: '确认取消',
      cancelText: '再想想',
      success: (result) => resolve(result.confirm),
      fail: () => resolve(false),
    })
  })

  if (!confirmed) {
    return
  }

  cancelling.value = true
  errorMessage.value = ''

  try {
    order.value = await cancelOrder(order.value.order_no)
    uni.showToast({ title: '订单已取消', icon: 'success' })
  } catch (error) {
    errorMessage.value = error instanceof ApiRequestError
      ? error.message
      : '取消订单失败，请稍后重试'
    uni.showToast({ title: errorMessage.value, icon: 'none' })
  } finally {
    cancelling.value = false
  }
}

onLoad((options) => {
  orderNo.value = typeof options?.orderNo === 'string' ? options.orderNo : ''
  const shouldAutoPay = options?.autoPay === '1'

  void (async () => {
    const redirect = orderNo.value
      ? `/pages/order/detail?orderNo=${encodeURIComponent(orderNo.value)}`
      : '/pages/orders/orders'

    if (!auth.requireLogin(redirect)) {
      return
    }

    await load(true)

    if (shouldAutoPay && order.value?.status === 'WAIT_PAY') {
      await payOrder()
    }
  })()
})

onShow(() => {
  if (loadedOnce.value && auth.isLoggedIn && !paying.value && !cancelling.value) {
    void load(false)
  }
})

onPullDownRefresh(() => {
  void load(false)
})
</script>

<template>
  <view class="detail-page" :style="safeAreaVars">
    <view v-if="loading && !order" class="state-panel">
      <text class="state-mark">单</text>
      <text class="state-title">正在读取订单…</text>
    </view>

    <view v-else-if="!auth.isLoggedIn && loadedOnce" class="state-panel">
      <text class="state-mark">登</text>
      <text class="state-title">登录后查看订单详情</text>
      <text class="state-desc">登录后可以查看出餐进度、继续支付或取消待支付订单。</text>
      <button class="state-button" @click="handleLogin">微信授权登录</button>
    </view>

    <view v-else-if="errorMessage && !order" class="state-panel">
      <text class="state-mark">!</text>
      <text class="state-title">{{ errorMessage }}</text>
      <button class="state-button" @click="load(true)">重新加载</button>
      <button class="state-button ghost" @click="goOrders">我的订单</button>
    </view>

    <template v-else-if="order">
      <view class="hero" :class="statusTone(order.status)">
        <view class="hero-top">
          <text class="hero-kicker">ORDER STATUS</text>
          <text class="hero-status">{{ order.status_label || order.status }}</text>
        </view>
        <text class="hero-title">{{ heroSubtitle }}</text>
        <text class="hero-no">No. {{ order.order_no }}</text>
        <view class="hero-meta">
          <text>{{ order.order_type_label || (order.table_id ? '堂食' : '自提') }}</text>
          <text v-if="order.table_no">桌台 {{ order.table_no }}</text>
          <text>{{ formatDateTime(order.created_at) }}</text>
        </view>
      </view>

      <view v-if="errorMessage" class="error-box">{{ errorMessage }}</view>

      <view v-if="isWaitPay" class="pay-card">
        <view class="pay-copy">
          <text class="pay-label">待支付金额</text>
          <text class="pay-amount">{{ formatPrice(order.pay_amount) }}</text>
          <text class="pay-hint">支付完成后，门店会立即收到订单并开始准备。</text>
        </view>
        <view class="pay-actions">
          <button class="pay-button" :disabled="paying" @click="payOrder">
            {{ paying ? '正在发起支付…' : '立即支付' }}
          </button>
          <button class="cancel-button" :disabled="cancelling" @click="cancelCurrentOrder">
            {{ cancelling ? '正在取消…' : '取消订单' }}
          </button>
        </view>
      </view>

      <view v-if="isActive || order.status === 'COMPLETED'" class="timeline-card">
        <text class="section-label">出餐进度</text>
        <view class="timeline">
          <view
            v-for="(step, index) in timelineSteps"
            :key="step.label"
            class="timeline-step"
            :class="stepState(index)"
          >
            <view class="step-rail">
              <view class="step-dot">
                <text v-if="stepState(index) === 'done'">✓</text>
                <text v-else>{{ index + 1 }}</text>
              </view>
              <view v-if="index < timelineSteps.length - 1" class="step-line"></view>
            </view>
            <view class="step-copy">
              <text class="step-label">{{ step.label }}</text>
              <text class="step-desc">{{ step.desc }}</text>
            </view>
          </view>
        </view>
      </view>

      <view class="section-card">
        <text class="section-label">订单信息</text>
        <view class="info-list">
          <view v-if="order.pickup_code" class="info-row pickup-row">
            <text>取餐码</text>
            <text class="pickup-code">{{ order.pickup_code }}</text>
          </view>
          <view class="info-row">
            <text>用餐方式</text>
            <text>{{ order.order_type_label || (order.table_id ? '堂食' : '自提') }}{{ order.table_no ? ` · ${order.table_no} 桌` : '' }}</text>
          </view>
          <view class="info-row">
            <text>下单时间</text>
            <text>{{ formatDateTime(order.created_at) }}</text>
          </view>
          <view v-if="order.paid_at" class="info-row">
            <text>支付时间</text>
            <text>{{ formatDateTime(order.paid_at) }}</text>
          </view>
          <view v-if="order.completed_at" class="info-row">
            <text>完成时间</text>
            <text>{{ formatDateTime(order.completed_at) }}</text>
          </view>
          <view v-if="order.tableware_count > 0" class="info-row">
            <text>餐具份数</text>
            <text>{{ order.tableware_count }} 份</text>
          </view>
          <view v-if="order.remark" class="info-row remark-row">
            <text>备注</text>
            <text class="remark-text">{{ order.remark }}</text>
          </view>
        </view>
      </view>

      <view class="section-card">
        <view class="section-heading">
          <text class="section-label">菜品明细</text>
          <text class="section-note">共 {{ order.items.length }} 种</text>
        </view>
        <view class="item-list">
          <view v-for="item in order.items" :key="item.id" class="item-row">
            <view class="item-copy">
              <text class="item-name">{{ item.dish_name }}</text>
              <text class="item-spec">{{ item.spec_name }} · {{ formatPrice(item.unit_price) }} × {{ item.quantity }}</text>
              <text v-if="item.attrs && typeof item.attrs === 'object' && !Array.isArray(item.attrs)" class="item-attrs">
                {{ Object.values(item.attrs).join(' · ') }}
              </text>
              <text v-else-if="Array.isArray(item.attrs) && item.attrs.length" class="item-attrs">
                {{ item.attrs.join(' · ') }}
              </text>
            </view>
            <text class="item-price">{{ formatPrice(item.amount) }}</text>
          </view>
        </view>
        <view class="amount-list">
          <view class="amount-row">
            <text>商品小计</text>
            <text>{{ formatPrice(order.total_amount) }}</text>
          </view>
          <view v-if="order.discount_amount > 0" class="amount-row">
            <text>优惠</text>
            <text>-{{ formatPrice(order.discount_amount) }}</text>
          </view>
          <view v-if="order.points_used > 0" class="amount-row points">
            <text>其中积分抵扣</text>
            <text>-{{ formatPrice(order.points_used) }}</text>
          </view>
          <view class="amount-row total">
            <text>应付金额</text>
            <text class="total-value">{{ formatPrice(order.pay_amount) }}</text>
          </view>
          <view v-if="order.paid_amount > 0" class="amount-row paid">
            <text>已支付</text>
            <text>{{ formatPrice(order.paid_amount) }}</text>
          </view>
          <view v-if="order.points_earned > 0" class="amount-row points-earned">
            <text>本单获得积分</text>
            <text>+{{ order.points_earned }} 积分</text>
          </view>
        </view>
      </view>

      <view v-if="canReview" class="review-card">
        <view class="review-heading">
          <view>
            <text class="review-title">{{ review ? '我的评价' : '这一餐怎么样？' }}</text>
            <text class="review-subtitle">{{ review ? '感谢你留下的真实感受' : '点击星星评分，帮助门店做得更好' }}</text>
          </view>
          <text class="review-stamp">REVIEW</text>
        </view>
        <template v-if="review">
          <view class="review-stars">
            <text
              v-for="star in 5"
              :key="star"
              class="review-star"
              :class="{ active: star <= review.rating }"
            >★</text>
          </view>
          <text v-if="review.content" class="review-content">{{ review.content }}</text>
          <view v-if="review.reply" class="review-reply">
            <text class="reply-label">商家回复</text>
            <text class="reply-content">{{ review.reply }}</text>
          </view>
          <text v-else class="review-pending">门店还没有回复，我们会继续改进。</text>
        </template>
        <template v-else>
          <view class="review-stars">
            <text
              v-for="star in 5"
              :key="star"
              class="review-star"
              :class="{ active: star <= reviewRating }"
              @click="reviewRating = star"
            >★</text>
          </view>
          <textarea
            v-model="reviewContent"
            class="review-input"
            maxlength="1000"
            placeholder="说说菜品口味、出餐速度或服务感受（选填）"
            placeholder-class="review-placeholder"
            auto-height
          />
          <button
            class="review-submit"
            :disabled="reviewSubmitting"
            @click="submitReview"
          >
            {{ reviewSubmitting ? '提交中…' : '提交评价' }}
          </button>
        </template>
      </view>

      <button
        v-if="canReorder"
        class="reorder-button"
        :disabled="reordering"
        @click="reorder"
      >
        {{ reordering ? '正在加入购物车…' : '再来一单' }}
      </button>

      <view class="bottom-actions">
        <button class="secondary-button" @click="goOrders">查看全部订单</button>
        <button v-if="dining.hasContext" class="primary-button" @click="goMenu">再点一单</button>
      </view>
    </template>
  </view>
</template>

<style lang="scss" scoped>
.detail-page {
  min-height: 100vh;
  padding: 28rpx 28rpx 55rpx;
  padding-bottom: calc(55rpx + constant(safe-area-inset-bottom));
  padding-bottom: calc(55rpx + env(safe-area-inset-bottom));
  padding-bottom: calc(55rpx + var(--safe-area-bottom, 0px));
  background:
    radial-gradient(circle at 100% 0, rgba(242, 172, 113, 0.12), transparent 32%),
    #fbf5ed;
  box-sizing: border-box;
}

.hero {
  padding: 33rpx 32rpx 29rpx;
  border-radius: 30rpx;
  color: #fff8ef;
  background:
    radial-gradient(circle at 96% 4%, rgba(255, 179, 108, 0.45), transparent 34%),
    linear-gradient(135deg, #332217, #5d3020 62%, #a34a28);
}

.hero.ready {
  background:
    radial-gradient(circle at 96% 4%, rgba(180, 231, 195, 0.32), transparent 34%),
    linear-gradient(135deg, #21352a, #30523c 62%, #507c5a);
}

.hero.done {
  background:
    radial-gradient(circle at 96% 4%, rgba(177, 200, 217, 0.3), transparent 34%),
    linear-gradient(135deg, #2a2e35, #424b5b 62%, #65768d);
}

.hero.closed,
.hero.refund {
  background:
    radial-gradient(circle at 96% 4%, rgba(196, 181, 172, 0.22), transparent 34%),
    linear-gradient(135deg, #3c322e, #5e524b 62%, #82736a);
}

.hero-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12rpx;
}

.hero-kicker {
  color: #e7bb98;
  font-size: 18rpx;
  font-weight: 700;
  letter-spacing: 3rpx;
}

.hero-status {
  padding: 5rpx 16rpx;
  border: 1rpx solid rgba(255, 230, 208, 0.23);
  border-radius: 999rpx;
  color: #ffe6d1;
  background: rgba(255, 255, 255, 0.08);
  font-size: 21rpx;
}

.hero-title {
  display: block;
  margin-top: 22rpx;
  color: #fff8ef;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 44rpx;
  font-weight: 700;
  line-height: 1.45;
}

.hero-no {
  display: block;
  margin-top: 15rpx;
  color: #d7b69d;
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 21rpx;
  letter-spacing: 1rpx;
}

.hero-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 8rpx 17rpx;
  margin-top: 19rpx;
  padding-top: 16rpx;
  border-top: 1rpx solid rgba(255, 224, 198, 0.15);
  color: #e6c8b0;
  font-size: 22rpx;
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

.pay-card {
  margin-top: 21rpx;
  padding: 28rpx 29rpx 25rpx;
  border: 1rpx solid #e8c9b3;
  border-radius: 25rpx;
  background: #fff7ec;
  box-shadow: 0 14rpx 34rpx -32rpx rgba(91, 54, 30, 0.45);
}

.pay-copy {
  display: flex;
  flex-direction: column;
  gap: 5rpx;
}

.pay-label {
  color: #a0836e;
  font-size: 23rpx;
}

.pay-amount {
  color: #a44822;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 53rpx;
  font-weight: 700;
  line-height: 1.3;
}

.pay-hint {
  color: #a38c7a;
  font-size: 22rpx;
  line-height: 1.65;
}

.pay-actions {
  display: flex;
  gap: 13rpx;
  margin-top: 22rpx;
}

.pay-button,
.cancel-button,
.secondary-button,
.primary-button {
  margin: 0;
  border-radius: 18rpx;
  font-size: 26rpx;
  font-weight: 600;
  line-height: 78rpx;
}

.pay-button {
  flex: 1.65;
  height: 80rpx;
  padding: 0;
  color: #fff8ef;
  background: linear-gradient(135deg, #df773c, #c25928);
}

.cancel-button {
  flex: 1;
  height: 80rpx;
  padding: 0;
  border: 1rpx solid #ddc9b7;
  color: #80654f;
  background: #fffaf3;
}

.pay-button::after,
.cancel-button::after,
.secondary-button::after,
.primary-button::after {
  border: 0;
}

.pay-button[disabled],
.cancel-button[disabled] {
  opacity: 0.55;
}

.timeline-card,
.section-card {
  margin-top: 21rpx;
  padding: 27rpx 28rpx;
  border: 1rpx solid #ecdfd2;
  border-radius: 25rpx;
  background: rgba(255, 253, 249, 0.97);
}

.section-label {
  display: block;
  color: #5a4333;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 30rpx;
  font-weight: 700;
}

.section-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.section-note {
  color: #a58c79;
  font-size: 22rpx;
}

.timeline {
  display: flex;
  flex-direction: column;
  margin-top: 24rpx;
}

.timeline-step {
  display: flex;
  gap: 18rpx;
  min-height: 93rpx;
}

.timeline-step:last-child {
  min-height: auto;
}

.step-rail {
  display: flex;
  width: 44rpx;
  flex: 0 0 auto;
  align-items: center;
  flex-direction: column;
}

.step-dot {
  display: flex;
  width: 42rpx;
  height: 42rpx;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  border: 2rpx solid #ddcfc1;
  border-radius: 50%;
  color: #b4a191;
  background: #fffaf3;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 23rpx;
  box-sizing: border-box;
}

.step-line {
  width: 2rpx;
  flex: 1;
  margin: 5rpx 0;
  background: #e8dcce;
}

.timeline-step.done .step-dot {
  border-color: #c86a3c;
  color: #fff8ef;
  background: #c86a3c;
  font-size: 22rpx;
}

.timeline-step.done .step-line {
  background: #dcae90;
}

.timeline-step.current .step-dot {
  border-color: #d77b45;
  color: #a44822;
  background: #fff0df;
  box-shadow: 0 0 0 7rpx rgba(215, 123, 69, 0.11);
  font-weight: 700;
}

.timeline-step.current .step-label {
  color: #a44822;
}

.step-copy {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 4rpx;
  padding: 1rpx 0 17rpx;
}

.step-label {
  color: #6a5140;
  font-size: 26rpx;
  font-weight: 600;
}

.step-desc {
  color: #a08c7b;
  font-size: 22rpx;
}

.timeline-step.upcoming .step-label,
.timeline-step.upcoming .step-desc {
  color: #b5a394;
}

.info-list {
  display: flex;
  flex-direction: column;
  margin-top: 15rpx;
}

.info-row {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 28rpx;
  padding: 14rpx 0;
  border-top: 1rpx solid #f1e8dd;
  color: #8e7765;
  font-size: 24rpx;
}

.info-row:first-child {
  border-top: 0;
}

.pickup-row > text:last-child {
  color: #a44822;
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 32rpx;
  font-weight: 700;
  letter-spacing: 5rpx;
}

.info-row > text:last-child {
  max-width: 70%;
  color: #5e4634;
  text-align: right;
}

.remark-row > text:last-child {
  color: #8c5b3e;
  line-height: 1.6;
}

.item-list {
  display: flex;
  flex-direction: column;
  margin-top: 14rpx;
}

.item-row {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16rpx;
  padding: 16rpx 0;
  border-top: 1rpx solid #f1e8dd;
}

.item-row:first-child {
  border-top: 0;
}

.item-copy {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 4rpx;
}

.item-name {
  color: #453326;
  font-size: 27rpx;
  font-weight: 600;
}

.item-spec {
  color: #a18b79;
  font-size: 22rpx;
}

.item-attrs {
  color: #b07b5c;
  font-size: 21rpx;
}

.item-price {
  color: #6e4a33;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 27rpx;
  font-weight: 700;
  white-space: nowrap;
}

.amount-list {
  margin-top: 12rpx;
  padding-top: 8rpx;
  border-top: 1rpx dashed #e8d8c7;
}

.amount-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 13rpx;
  color: #8b7564;
  font-size: 24rpx;
}

.amount-row.total {
  margin-top: 19rpx;
  padding-top: 19rpx;
  border-top: 1rpx solid #f1e8dd;
  color: #4c3524;
  font-size: 27rpx;
  font-weight: 600;
}

.total-value {
  color: #a44822;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 36rpx;
  font-weight: 700;
}

.amount-row.paid {
  color: #49745a;
}

.bottom-actions {
  display: flex;
  gap: 15rpx;
  margin-top: 25rpx;
}

.secondary-button,
.primary-button {
  flex: 1;
  height: 80rpx;
  padding: 0;
}

.secondary-button {
  border: 1rpx solid #decbb8;
  color: #795d47;
  background: #fffaf3;
}

.primary-button {
  color: #fff8ef;
  background: linear-gradient(135deg, #df773c, #c25928);
}

.state-panel {
  display: flex;
  align-items: center;
  flex-direction: column;
  gap: 15rpx;
  margin-top: 100rpx;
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

.state-button.ghost {
  margin-top: 0;
  color: #9a6c4e;
  background: #fff5e9;
}

.review-card {
  margin-top: 21rpx;
  padding: 27rpx 28rpx 29rpx;
  border: 1rpx solid #ead9c7;
  border-radius: 24rpx;
  background: #fffaf3;
  box-shadow: 0 16rpx 35rpx -32rpx rgba(91, 54, 30, 0.42);
}

.review-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 18rpx;
}

.review-title {
  display: block;
  color: #453020;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 33rpx;
  font-weight: 700;
}

.review-subtitle {
  display: block;
  margin-top: 7rpx;
  color: #a18b79;
  font-size: 22rpx;
  line-height: 1.55;
}

.review-stamp {
  color: #c59a78;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 18rpx;
  font-weight: 700;
  letter-spacing: 3rpx;
}

.review-stars {
  display: flex;
  gap: 10rpx;
  margin-top: 20rpx;
}

.review-star {
  color: #e5d8ca;
  font-size: 53rpx;
  line-height: 1.15;
  transition: color 0.15s ease;
}

.review-star.active {
  color: #d38a3f;
}

.review-content {
  display: block;
  margin-top: 12rpx;
  color: #5c4635;
  font-size: 26rpx;
  line-height: 1.8;
  white-space: pre-wrap;
}

.review-reply {
  display: flex;
  flex-direction: column;
  gap: 6rpx;
  margin-top: 19rpx;
  padding: 17rpx 19rpx;
  border-left: 3rpx solid #d69466;
  border-radius: 0 14rpx 14rpx 0;
  background: #fff1e2;
}

.reply-label {
  color: #a1532c;
  font-size: 21rpx;
  font-weight: 600;
}

.reply-content {
  color: #76533d;
  font-size: 24rpx;
  line-height: 1.75;
  white-space: pre-wrap;
}

.review-pending {
  display: block;
  margin-top: 15rpx;
  color: #a6907d;
  font-size: 22rpx;
}

.review-input {
  display: block;
  width: 100%;
  min-height: 125rpx;
  margin-top: 16rpx;
  padding: 19rpx 20rpx;
  border: 1rpx solid #e8d7c3;
  border-radius: 16rpx;
  color: #513c2b;
  background: #fffdf9;
  font-size: 25rpx;
  line-height: 1.75;
  box-sizing: border-box;
}

.review-placeholder {
  color: #b6a18e;
}

.review-submit {
  height: 77rpx;
  margin: 19rpx 0 0;
  padding: 0;
  border-radius: 999rpx;
  color: #fff8ef;
  background: #c45b2f;
  font-size: 26rpx;
  font-weight: 600;
  line-height: 77rpx;
}

.review-submit::after {
  border: 0;
}

.review-submit[disabled] {
  opacity: 0.65;
}

.reorder-button {
  height: 82rpx;
  margin: 21rpx 0 0;
  padding: 0;
  border: 1rpx solid #dca57c;
  border-radius: 999rpx;
  color: #a24d27;
  background: #fff4e6;
  font-size: 27rpx;
  font-weight: 600;
  line-height: 82rpx;
}

.reorder-button::after {
  border: 0;
}

.reorder-button[disabled] {
  opacity: 0.65;
}
</style>
