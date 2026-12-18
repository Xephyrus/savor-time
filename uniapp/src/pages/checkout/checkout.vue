<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { fetchCart } from '@/api/cart'
import { fetchMyCoupons } from '@/api/coupon'
import { fetchMemberPoints, fetchMemberStoredValue } from '@/api/member'
import { createOrder } from '@/api/order'
import { ApiRequestError } from '@/api/request'
import { useAuthStore } from '@/stores/auth'
import { useDiningStore } from '@/stores/dining'
import type {
  CartSummary,
  CreateOrderPayload,
  MemberPointSummary,
  MemberStoredValueSummary,
  UserCoupon,
} from '@/types/customer'
import { useSafeArea } from '@/composables/useSafeArea'
import { formatPrice, generateClientToken } from '@/utils/format'
import { switchTab } from '@/utils/navigate'

const ATTEMPT_KEY = 'savor_checkout_attempt'
const { cssVars: safeAreaVars, dockStyle } = useSafeArea()
const submitDockStyle = dockStyle(22)

interface CheckoutAttempt {
  token: string
  signature: string
}

const auth = useAuthStore()
const dining = useDiningStore()
const cart = ref<CartSummary | null>(null)
const loading = ref(true)
const submitting = ref(false)
const errorMessage = ref('')
const remark = ref('')
const orderType = ref(dining.context.tableId ? 1 : 2)
const tablewareCount = ref(2)
const diningCount = ref(2)
const loadedOnce = ref(false)
const coupons = ref<UserCoupon[]>([])
const selectedUserCouponId = ref<number | null>(null)
const pointsSummary = ref<MemberPointSummary | null>(null)
const usePoints = ref(false)
const storedValueSummary = ref<MemberStoredValueSummary | null>(null)
const useStoredValue = ref(false)

const canDineIn = computed(() => dining.context.tableId !== null)
const items = computed(() => cart.value?.items ?? [])
const totalQuantity = computed(() => cart.value?.total_quantity ?? 0)
const totalAmount = computed(() => cart.value?.total_amount ?? 0)
const isDineIn = computed(() => orderType.value === 1 && canDineIn.value)
const emptyCart = computed(() => loadedOnce.value && !loading.value && items.value.length === 0)
const selectedCoupon = computed(() =>
  selectedUserCouponId.value === null
    ? null
    : coupons.value.find((item) => item.id === selectedUserCouponId.value) ?? null,
)
const couponDiscount = computed(() => {
  const item = selectedCoupon.value
  return item ? couponDiscountFor(item) : 0
})
const maxUsablePoints = computed(() => {
  const balance = pointsSummary.value?.points ?? 0

  if (balance <= 0) {
    return 0
  }

  const availableAmount = Math.max(0, totalAmount.value - couponDiscount.value - 1)

  return Math.min(balance, availableAmount)
})
const pointsDiscount = computed(() => (usePoints.value ? maxUsablePoints.value : 0))
const maxUsableStoredValue = computed(() => {
  const balance = storedValueSummary.value?.balance ?? 0

  if (balance <= 0) {
    return 0
  }

  const remaining = Math.max(0, totalAmount.value - couponDiscount.value - pointsDiscount.value - 1)

  return Math.min(balance, remaining)
})
const storedValueDiscount = computed(() =>
  useStoredValue.value ? maxUsableStoredValue.value : 0,
)
const totalDiscount = computed(() =>
  couponDiscount.value + pointsDiscount.value + storedValueDiscount.value,
)
const payableAmount = computed(() => Math.max(0, totalAmount.value - totalDiscount.value))

function goMenu() {
  if (getCurrentPages().length > 1) {
    uni.navigateBack({
      delta: 1,
      fail: () => switchTab('/pages/menu/menu'),
    })
    return
  }

  switchTab('/pages/menu/menu')
}

function toast(message: string) {
  uni.showToast({ title: message, icon: 'none', duration: 2200 })
}

function couponDiscountFor(item: UserCoupon): number {
  if (item.status !== 0 || !item.usable_now || !item.coupon) {
    return 0
  }

  if (totalAmount.value < item.coupon.min_order_amount) {
    return 0
  }

  return Math.min(item.coupon.amount, Math.max(0, totalAmount.value - 1))
}

function couponDisabled(item: UserCoupon): boolean {
  return couponDiscountFor(item) <= 0
}

function couponMeta(item: UserCoupon): string {
  const coupon = item.coupon

  if (!coupon || !item.usable_now) {
    return '已过期或已停用'
  }

  if (totalAmount.value < coupon.min_order_amount) {
    return `满 ${formatPrice(coupon.min_order_amount)} 可用`
  }

  return coupon.min_order_amount > 0
    ? `满 ${formatPrice(coupon.min_order_amount)} 可用`
    : '无门槛使用'
}

async function loadCoupons() {
  const storeId = dining.context.storeId

  if (!storeId || !auth.isLoggedIn) {
    coupons.value = []
    selectedUserCouponId.value = null
    return
  }

  try {
    const result = await fetchMyCoupons(storeId, 'unused')
    coupons.value = result.items

    if (
      selectedUserCouponId.value !== null
      && (
        selectedCoupon.value === null
        || couponDisabled(selectedCoupon.value)
      )
    ) {
      selectedUserCouponId.value = null
    }
  } catch {
    // Keep checkout usable even when the coupon list cannot be loaded.
  }
}

function chooseCoupon(item: UserCoupon) {
  if (couponDisabled(item)) {
    toast(couponMeta(item))
    return
  }

  selectedUserCouponId.value = selectedUserCouponId.value === item.id ? null : item.id

  if (maxUsablePoints.value <= 0) {
    usePoints.value = false
  }

  if (maxUsableStoredValue.value <= 0) {
    useStoredValue.value = false
  }
}

function goCoupons() {
  uni.navigateTo({ url: '/pages/coupons/coupons' })
}

async function loadPoints() {
  const storeId = dining.context.storeId

  if (!storeId || !auth.isLoggedIn) {
    pointsSummary.value = null
    usePoints.value = false
    return
  }

  try {
    pointsSummary.value = await fetchMemberPoints(storeId)
    if (maxUsablePoints.value <= 0) {
      usePoints.value = false
    }

    if (maxUsableStoredValue.value <= 0) {
      useStoredValue.value = false
    }
  } catch {
    pointsSummary.value = null
    usePoints.value = false
  }
}

function togglePoints() {
  if (maxUsablePoints.value <= 0) {
    toast('本单暂无可使用的积分')
    return
  }

  usePoints.value = !usePoints.value

  if (maxUsableStoredValue.value <= 0) {
    useStoredValue.value = false
  }
}

async function loadStoredValue() {
  const storeId = dining.context.storeId

  if (!storeId || !auth.isLoggedIn) {
    storedValueSummary.value = null
    useStoredValue.value = false
    return
  }

  try {
    storedValueSummary.value = await fetchMemberStoredValue(storeId)

    if (maxUsableStoredValue.value <= 0) {
      useStoredValue.value = false
    }
  } catch {
    storedValueSummary.value = null
    useStoredValue.value = false
  }
}

function toggleStoredValue() {
  if (maxUsableStoredValue.value <= 0) {
    toast('本单暂无可使用的储值余额')
    return
  }

  useStoredValue.value = !useStoredValue.value
}

async function loadCart() {
  const storeId = dining.context.storeId

  if (!storeId) {
    errorMessage.value = '还没有门店信息，请先返回菜单重新进入'
    loading.value = false
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    cart.value = await fetchCart(storeId, dining.context.tableId)
  } catch (error) {
    errorMessage.value = error instanceof ApiRequestError
      ? error.message
      : '购物车加载失败，请稍后重试'
  } finally {
    loading.value = false
    loadedOnce.value = true
  }
}

function handleLogin() {
  auth.requireLogin('/pages/checkout/checkout')
}

async function initialize() {
  loading.value = true

  if (!auth.requireLogin('/pages/checkout/checkout')) {
    loading.value = false
    loadedOnce.value = true
    return
  }

  await loadCart()
  await loadCoupons()
  await loadPoints()
  await loadStoredValue()
}

function chooseOrderType(type: number) {
  if (type === 1 && !canDineIn.value) {
    toast('堂食需要先扫描桌码')
    return
  }

  orderType.value = type
}

function changeTableware(delta: number) {
  tablewareCount.value = Math.max(0, Math.min(20, tablewareCount.value + delta))
}

function changeDiningCount(delta: number) {
  diningCount.value = Math.max(1, Math.min(50, diningCount.value + delta))
}

function cartSignature(): string {
  const itemSignature = [...items.value]
    .sort((a, b) => a.sku_id - b.sku_id)
    .map((item) => `${item.sku_id}:${item.quantity}`)
    .join(',')

  return [
    dining.context.storeId ?? 0,
    dining.context.tableId ?? 0,
    orderType.value,
    cart.value?.total_amount ?? 0,
    selectedUserCouponId.value ?? 0,
    pointsDiscount.value,
    storedValueDiscount.value,
    itemSignature,
  ].join('|')
}

function resolveClientToken(): string {
  const signature = cartSignature()
  const raw = uni.getStorageSync(ATTEMPT_KEY) as unknown

  if (raw) {
    try {
      const stored = (typeof raw === 'string' ? JSON.parse(raw) : raw) as CheckoutAttempt

      if (
        stored &&
        typeof stored.token === 'string' &&
        stored.token.length >= 8 &&
        stored.signature === signature
      ) {
        return stored.token
      }
    } catch {
      // Fall through and create a fresh idempotency token.
    }
  }

  const token = generateClientToken()
  uni.setStorageSync(ATTEMPT_KEY, JSON.stringify({ token, signature }))

  return token
}

async function submitOrder() {
  if (submitting.value || !cart.value || !cart.value.can_checkout || totalQuantity.value <= 0) {
    return
  }

  if (!auth.requireLogin('/pages/checkout/checkout')) {
    return
  }

  const storeId = dining.context.storeId

  if (!storeId) {
    toast('门店信息已失效，请返回重新扫码')
    return
  }

  const payload: CreateOrderPayload = {
    store_id: storeId,
    order_type: isDineIn.value ? 1 : 2,
    client_token: resolveClientToken(),
  }

  if (isDineIn.value && dining.context.tableId) {
    payload.table_id = dining.context.tableId
    payload.tableware_count = tablewareCount.value
    payload.dining_count = diningCount.value
  }

  if (remark.value.trim()) {
    payload.remark = remark.value.trim()
  }

  if (
    selectedUserCouponId.value !== null
    && selectedCoupon.value !== null
    && !couponDisabled(selectedCoupon.value)
  ) {
    payload.user_coupon_id = selectedUserCouponId.value
  }

  if (usePoints.value && maxUsablePoints.value > 0) {
    payload.points_to_use = maxUsablePoints.value
  }

  if (useStoredValue.value && maxUsableStoredValue.value > 0) {
    payload.stored_value_to_use = maxUsableStoredValue.value
  }

  submitting.value = true
  errorMessage.value = ''

  try {
    const order = await createOrder(payload)
    uni.removeStorageSync(ATTEMPT_KEY)
    uni.redirectTo({
      url: `/pages/order/detail?orderNo=${encodeURIComponent(order.order_no)}&autoPay=1`,
    })
  } catch (error) {
    errorMessage.value = error instanceof ApiRequestError
      ? error.message
      : '下单失败，请稍后重试'
    toast(errorMessage.value)
  } finally {
    submitting.value = false
  }
}

onLoad(() => {
  void initialize()
})

onShow(() => {
  if (!auth.requireLogin('/pages/checkout/checkout')) {
    return
  }

  if (loadedOnce.value) {
    void loadCart()
    void loadCoupons()
    void loadPoints()
    void loadStoredValue()
  }
})
</script>

<template>
  <view class="checkout-page" :style="safeAreaVars">
    <view v-if="!auth.isLoggedIn && loadedOnce && !loading" class="state-panel">
      <view class="state-mark">
        <SavorIcon name="member" tone="brand" size="lg" variant="bare" />
      </view>
      <text class="state-title">微信登录后继续结算</text>
      <text class="state-desc">登录只用于保存购物车与订单，我们不会向你发送无关消息。</text>
      <button class="state-button" @click="handleLogin">微信授权登录</button>
      <button class="state-button ghost" @click="goMenu">返回菜单</button>
    </view>

    <view v-else-if="loading" class="state-panel">
      <view class="state-mark">
        <SavorIcon name="order" tone="brand" size="lg" variant="bare" />
      </view>
      <text class="state-title">正在核对购物车…</text>
    </view>

    <view v-else-if="emptyCart" class="state-panel">
      <view class="state-mark">
        <SavorIcon name="cart" tone="brand" size="lg" variant="bare" />
      </view>
      <text class="state-title">购物车还是空的</text>
      <text class="state-desc">先去菜单挑几道喜欢的菜吧。</text>
      <button class="state-button" @click="goMenu">去选菜</button>
    </view>

    <template v-else-if="cart">
      <view class="top-card">
        <text class="top-kicker">CHECK YOUR ORDER</text>
        <text class="top-title">确认这一餐</text>
        <view class="store-line">
          <SavorIcon name="dine" tone="plain" size="md" />
          <view class="store-copy">
            <text class="store-name">{{ dining.context.storeName || '好食光门店' }}</text>
            <text class="store-sub">
              {{ isDineIn && dining.context.tableNo ? `${dining.context.tableNo} 桌 · 堂食` : '自提到店取餐' }}
            </text>
          </view>
        </view>
      </view>

      <view v-if="errorMessage" class="error-box">{{ errorMessage }}</view>

      <view class="section-card">
        <text class="section-label">用餐方式</text>
        <view class="type-switch">
          <view
            class="type-option"
            :class="{ active: orderType === 1, disabled: !canDineIn }"
            @click="chooseOrderType(1)"
          >
            <text class="type-title">堂食</text>
            <text class="type-desc">{{ canDineIn ? `${dining.context.tableNo} 桌` : '请先扫描桌码' }}</text>
          </view>
          <view
            class="type-option"
            :class="{ active: orderType === 2 }"
            @click="chooseOrderType(2)"
          >
            <text class="type-title">自提</text>
            <text class="type-desc">到店取餐</text>
          </view>
        </view>
      </view>

      <view class="section-card">
        <view class="section-heading">
          <text class="section-label">已选菜品</text>
          <text class="section-note">{{ totalQuantity }} 件</text>
        </view>
        <view class="item-list">
          <view v-for="item in items" :key="item.sku_id" class="item-row">
            <view class="item-copy">
              <text class="item-name">{{ item.dish_name }}</text>
              <text class="item-spec">{{ item.spec_name }} · {{ formatPrice(item.unit_price) }}</text>
              <text v-if="!item.available" class="item-warning">当前规格不可售，请返回菜单调整</text>
            </view>
            <view class="item-amount">
              <text class="item-qty">×{{ item.quantity }}</text>
              <text class="item-price">{{ formatPrice(item.amount) }}</text>
            </view>
          </view>
        </view>
      </view>

      <view class="section-card">
        <text class="section-label">口味备注</text>
        <textarea
          v-model="remark"
          class="remark-input"
          maxlength="255"
          placeholder="有什么忌口或特别要求，告诉我们（选填）"
          placeholder-class="remark-placeholder"
          auto-height
        />
      </view>

      <view class="section-card">
        <view class="section-heading">
          <text class="section-label">优惠券</text>
          <view class="coupon-link" @click="goCoupons">
            <text>{{ coupons.length > 0 ? '去领更多' : '去领券' }}</text>
            <SavorIcon name="chevron" variant="bare" size="xs" tone="brand" />
          </view>
        </view>
        <view v-if="coupons.length === 0" class="coupon-empty">
          暂无可用的优惠券，去领券中心看看有什么优惠吧。
        </view>
        <view v-else class="coupon-options">
          <view
            v-for="item in coupons"
            :key="item.id"
            class="coupon-option"
            :class="{
              active: selectedUserCouponId === item.id,
              disabled: couponDisabled(item),
            }"
            @click="chooseCoupon(item)"
          >
            <view class="coupon-option-value">
              <text class="coupon-option-currency">¥</text>
              <text class="coupon-option-number">{{ ((item.coupon?.amount ?? 0) / 100).toFixed(2) }}</text>
            </view>
            <view class="coupon-option-copy">
              <text class="coupon-option-name">{{ item.coupon?.name || '优惠券' }}</text>
              <text class="coupon-option-meta">{{ couponMeta(item) }}</text>
              <text v-if="!couponDisabled(item)" class="coupon-option-save">
                本单可减 {{ formatPrice(couponDiscountFor(item)) }}
              </text>
            </view>
            <view class="coupon-check" :class="{ checked: selectedUserCouponId === item.id }">
              <SavorIcon
                v-if="selectedUserCouponId === item.id"
                name="check"
                variant="bare"
                size="xs"
                tone="plain"
              />
            </view>
          </view>
        </view>
      </view>

      <view class="section-card">
        <view class="points-heading">
          <view>
            <text class="section-label">积分抵扣</text>
            <text v-if="pointsSummary" class="points-desc">
              {{ pointsSummary.points > 0 ? `可用 ${pointsSummary.points} 积分，本单最多抵扣 ${formatPrice(maxUsablePoints)}` : '完成消费后可获得积分' }}
            </text>
            <text v-else class="points-desc">积分余额暂时无法读取</text>
          </view>
          <view
            class="points-toggle"
            :class="{ active: usePoints, disabled: maxUsablePoints <= 0 }"
            @click="togglePoints"
          >
            {{ usePoints ? '已使用' : (maxUsablePoints > 0 ? '使用积分' : '不可用') }}
          </view>
        </view>
        <text v-if="pointsSummary && pointsSummary.points > 0" class="points-note">
          1 积分抵扣 ¥0.01，订单支付完成后按实付金额每满 ¥1 获得积分（实际以门店积分为准）。
        </text>
      </view>

      <view class="section-card">
        <view class="points-heading">
          <view>
            <text class="section-label">储值余额</text>
            <text v-if="storedValueSummary" class="points-desc">
              {{ storedValueSummary.balance > 0 ? `可用 ${formatPrice(storedValueSummary.balance)}，本单最多抵扣 ${formatPrice(maxUsableStoredValue)}` : '门店充值后可用于抵扣' }}
            </text>
            <text v-else class="points-desc">储值余额暂时无法读取</text>
          </view>
          <view
            class="points-toggle"
            :class="{ active: useStoredValue, disabled: maxUsableStoredValue <= 0 }"
            @click="toggleStoredValue"
          >
            {{ useStoredValue ? '已使用' : (maxUsableStoredValue > 0 ? '使用储值' : '不可用') }}
          </view>
        </view>
        <text v-if="storedValueSummary && storedValueSummary.balance > 0" class="points-note">
          储值余额抵扣后，剩余金额通过微信支付；订单取消、超时关闭或退款成功后会返还到储值余额（至少保留 ¥0.01 实付）。
        </text>
      </view>

      <view v-if="isDineIn" class="section-card">
        <view class="preference-row">
          <view class="preference-copy">
            <text class="preference-title">餐具份数</text>
            <text class="preference-desc">按实际用餐人数准备餐具</text>
          </view>
          <view class="counter">
            <view class="counter-button" @click="changeTableware(-1)">
              <SavorIcon name="minus" variant="bare" size="xs" tone="current" />
            </view>
            <text class="counter-value">{{ tablewareCount }}</text>
            <view class="counter-button plus" @click="changeTableware(1)">
              <SavorIcon name="plus" variant="bare" size="xs" tone="current" />
            </view>
          </view>
        </view>
        <view class="preference-row">
          <view class="preference-copy">
            <text class="preference-title">就餐人数</text>
            <text class="preference-desc">方便门店安排出餐节奏</text>
          </view>
          <view class="counter">
            <view class="counter-button" @click="changeDiningCount(-1)">
              <SavorIcon name="minus" variant="bare" size="xs" tone="current" />
            </view>
            <text class="counter-value">{{ diningCount }}</text>
            <view class="counter-button plus" @click="changeDiningCount(1)">
              <SavorIcon name="plus" variant="bare" size="xs" tone="current" />
            </view>
          </view>
        </view>
      </view>

      <view class="summary-card">
        <view class="summary-row">
          <text>商品小计</text>
          <text>{{ formatPrice(totalAmount) }}</text>
        </view>
        <view class="summary-row">
          <text>优惠</text>
          <text v-if="totalDiscount > 0" class="summary-discount">-{{ formatPrice(totalDiscount) }}</text>
          <text v-else class="summary-muted">暂无优惠</text>
        </view>
        <view class="summary-total">
          <text>应付合计</text>
          <text class="total-price">{{ formatPrice(payableAmount) }}</text>
        </view>
      </view>

      <view v-if="!cart.can_checkout" class="warning-box">
        购物车中有售罄、下架或库存不足的菜品，请返回菜单调整后再提交订单。
      </view>

      <view class="submit-dock" :style="submitDockStyle">
        <view class="submit-bar">
          <view class="submit-amount">
            <text class="submit-label">应付</text>
            <text class="submit-price">{{ formatPrice(payableAmount) }}</text>
          </view>
          <button
            class="submit-button"
            :disabled="submitting || !cart.can_checkout || totalQuantity <= 0"
            @click="submitOrder"
          >
            {{ submitting ? '正在下单…' : '提交订单' }}
          </button>
        </view>
      </view>
    </template>

    <view v-else class="state-panel">
      <view class="state-mark">
        <SavorIcon name="alert" tone="brand" size="lg" variant="bare" />
      </view>
      <text class="state-title">{{ errorMessage || '暂时无法读取订单信息' }}</text>
      <button class="state-button" @click="goMenu">返回菜单</button>
    </view>
  </view>
</template>

<style lang="scss" scoped>
.checkout-page {
  min-height: 100vh;
  padding: 28rpx 28rpx 178rpx;
  padding-bottom: calc(178rpx + constant(safe-area-inset-bottom));
  padding-bottom: calc(178rpx + env(safe-area-inset-bottom));
  padding-bottom: calc(178rpx + var(--safe-area-bottom, 0px));
  background: #f5f5f5;
  box-sizing: border-box;
}

.top-card {
  padding: 34rpx 31rpx 30rpx;
  border-radius: 24rpx;
  color: #ffffff;
  background: linear-gradient(145deg, #c40010 0%, #e60012 48%, #ff7a45 100%);
  box-shadow: 0 8rpx 24rpx rgba(230, 0, 18, 0.18);
}

.top-kicker {
  color: rgba(255, 255, 255, 0.78);
  font-size: 18rpx;
  font-weight: 700;
  letter-spacing: 3rpx;
}

.top-title {
  display: block;
  margin-top: 8rpx;
  font-size: 48rpx;
  font-weight: 700;
}

.store-line {
  display: flex;
  align-items: center;
  gap: 15rpx;
  margin-top: 26rpx;
}

.store-copy {
  display: flex;
  min-width: 0;
  flex-direction: column;
  gap: 3rpx;
}

.store-name {
  overflow: hidden;
  color: #ffffff;
  font-size: 29rpx;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.store-sub {
  color: rgba(255, 255, 255, 0.82);
  font-size: 22rpx;
}

.error-box,
.warning-box {
  margin-top: 19rpx;
  padding: 20rpx 24rpx;
  border: 1rpx solid #ffd0d3;
  border-radius: 18rpx;
  color: #e60012;
  background: #fff5f5;
  font-size: 24rpx;
  line-height: 1.7;
}

.section-card,
.summary-card {
  margin-top: 20rpx;
  padding: 28rpx;
  border-radius: 24rpx;
  background: #ffffff;
  box-shadow: var(--savor-shadow);
}

.section-label {
  display: block;
  color: #1a1a1a;
  font-size: 30rpx;
  font-weight: 700;
}

.section-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.section-note {
  color: #8c8c8c;
  font-size: 22rpx;
}

.type-switch {
  display: flex;
  gap: 13rpx;
  margin-top: 18rpx;
}

.type-option {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 4rpx;
  padding: 20rpx;
  border: 2rpx solid #eeeeee;
  border-radius: 18rpx;
  background: #ffffff;
  box-sizing: border-box;
}

.type-option.active {
  border-color: #e60012;
  background: rgba(230, 0, 18, 0.04);
}

.type-option.disabled {
  opacity: 0.55;
}

.type-title {
  color: #1a1a1a;
  font-size: 27rpx;
  font-weight: 600;
}

.type-option.active .type-title {
  color: #e60012;
}

.type-desc {
  color: #8c8c8c;
  font-size: 21rpx;
}

.item-list {
  display: flex;
  flex-direction: column;
  gap: 0;
  margin-top: 15rpx;
}

.item-row {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 18rpx;
  padding: 17rpx 0;
  border-top: 1rpx solid #f0f0f0;
}

.item-row:first-child {
  border-top: 0;
}

.item-copy {
  display: flex;
  min-width: 0;
  flex-direction: column;
  gap: 5rpx;
}

.item-name {
  color: #1a1a1a;
  font-size: 28rpx;
  font-weight: 600;
}

.item-spec {
  color: #8c8c8c;
  font-size: 22rpx;
}

.item-warning {
  color: #e60012;
  font-size: 21rpx;
}

.item-amount {
  display: flex;
  flex: 0 0 auto;
  flex-direction: column;
  align-items: flex-end;
  gap: 5rpx;
}

.item-qty {
  color: #8c8c8c;
  font-size: 22rpx;
}

.item-price {
  color: #1a1a1a;
  font-size: 28rpx;
  font-weight: 700;
}

.remark-input {
  width: 100%;
  min-height: 90rpx;
  margin-top: 18rpx;
  padding: 18rpx 20rpx;
  border-radius: 16rpx;
  color: #1a1a1a;
  background: #f5f5f5;
  font-size: 25rpx;
  line-height: 1.65;
  box-sizing: border-box;
}

.remark-placeholder {
  color: #8c8c8c;
}

.coupon-link {
  display: flex;
  align-items: center;
  gap: 2rpx;
  color: #e60012;
  font-size: 23rpx;
}

.coupon-empty {
  margin-top: 17rpx;
  padding: 23rpx 20rpx;
  border: 1rpx dashed #e0e0e0;
  border-radius: 16rpx;
  color: #8c8c8c;
  background: #fafafa;
  font-size: 22rpx;
  line-height: 1.7;
}

.coupon-options {
  display: grid;
  gap: 11rpx;
  margin-top: 17rpx;
}

.coupon-option {
  display: flex;
  align-items: center;
  gap: 15rpx;
  padding: 17rpx 18rpx;
  border: 1rpx solid #eeeeee;
  border-radius: 18rpx;
  background: #ffffff;
}

.coupon-option.active {
  border-color: #e60012;
  background: rgba(230, 0, 18, 0.04);
}

.coupon-option.disabled {
  opacity: 0.55;
}

.coupon-option-value {
  display: flex;
  width: 118rpx;
  flex: 0 0 auto;
  align-items: baseline;
  justify-content: center;
  color: #e60012;
  font-family: Georgia, 'Times New Roman', serif;
  font-weight: 700;
}

.coupon-option-currency {
  margin-right: 1rpx;
  font-size: 21rpx;
}

.coupon-option-number {
  font-size: 35rpx;
}

.coupon-option-copy {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 2rpx;
}

.coupon-option-name {
  overflow: hidden;
  color: #1a1a1a;
  font-size: 25rpx;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.coupon-option-meta {
  color: #8c8c8c;
  font-size: 20rpx;
}

.coupon-option-save {
  color: #e60012;
  font-size: 21rpx;
}

.coupon-check {
  display: flex;
  width: 38rpx;
  height: 38rpx;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  border: 2rpx solid #eeeeee;
  border-radius: 50%;
  color: #ffffff;
  font-size: 23rpx;
  box-sizing: border-box;
}

.coupon-check.checked {
  border-color: #e60012;
  background: #e60012;
  font-weight: 700;
}

.points-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18rpx;
}

.points-desc {
  display: block;
  margin-top: 8rpx;
  color: #8c8c8c;
  font-size: 22rpx;
  line-height: 1.55;
}

.points-toggle {
  flex: 0 0 auto;
  padding: 12rpx 22rpx;
  border: 2rpx solid #e60012;
  border-radius: 999rpx;
  color: #e60012;
  background: #ffffff;
  font-size: 23rpx;
  font-weight: 600;
  box-sizing: border-box;
}

.points-toggle.active {
  border-color: #e60012;
  color: #ffffff;
  background: #e60012;
}

.points-toggle.disabled {
  border-color: #eeeeee;
  color: #8c8c8c;
  background: #f5f5f5;
}

.points-note {
  display: block;
  margin-top: 15rpx;
  padding-top: 13rpx;
  border-top: 1rpx dashed #eeeeee;
  color: #8c8c8c;
  font-size: 20rpx;
  line-height: 1.65;
}

.preference-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18rpx;
  padding: 18rpx 0;
  border-top: 1rpx solid #f0f0f0;
}

.preference-row:first-child {
  padding-top: 0;
  border-top: 0;
}

.preference-row:last-child {
  padding-bottom: 0;
}

.preference-copy {
  display: flex;
  min-width: 0;
  flex-direction: column;
  gap: 4rpx;
}

.preference-title {
  color: #1a1a1a;
  font-size: 27rpx;
  font-weight: 600;
}

.preference-desc {
  color: #8c8c8c;
  font-size: 21rpx;
}

.counter {
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  gap: 17rpx;
}

.counter-button {
  display: flex;
  width: 52rpx;
  height: 52rpx;
  align-items: center;
  justify-content: center;
  border: 2rpx solid #e60012;
  border-radius: 50%;
  color: #e60012;
  background: #ffffff;
  line-height: 1;
  box-sizing: border-box;
}

.counter-button.plus {
  border-color: #e60012;
  color: #ffffff;
  background: #e60012;
}

.counter-value {
  min-width: 33rpx;
  color: #1a1a1a;
  font-size: 29rpx;
  font-weight: 700;
  text-align: center;
}

.summary-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 16rpx;
  color: #595959;
  font-size: 25rpx;
}

.summary-muted {
  color: #8c8c8c;
}

.summary-discount {
  color: #e60012;
  font-weight: 600;
}

.summary-total {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  margin-top: 8rpx;
  padding-top: 22rpx;
  border-top: 1rpx dashed #eeeeee;
  color: #1a1a1a;
  font-size: 28rpx;
  font-weight: 600;
}

.total-price {
  color: #e60012;
  font-size: 44rpx;
  font-weight: 800;
}

.submit-dock {
  position: fixed;
  right: 0;
  bottom: 0;
  left: 0;
  z-index: 20;
  padding: 0 25rpx 22rpx;
  padding-bottom: calc(22rpx + constant(safe-area-inset-bottom));
  padding-bottom: calc(22rpx + env(safe-area-inset-bottom));
  padding-bottom: calc(22rpx + var(--safe-area-bottom, 0px));
  box-sizing: border-box;
}

.submit-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20rpx;
  min-height: 112rpx;
  padding: 14rpx 14rpx 14rpx 28rpx;
  border-radius: 999rpx;
  color: #1a1a1a;
  background: #ffffff;
  box-shadow: var(--savor-shadow-strong);
  box-sizing: border-box;
}

.submit-amount {
  display: flex;
  align-items: baseline;
  gap: 10rpx;
}

.submit-label {
  color: #8c8c8c;
  font-size: 22rpx;
}

.submit-price {
  color: #e60012;
  font-size: 40rpx;
  font-weight: 800;
}

.submit-button {
  flex: 0 0 auto;
  height: 84rpx;
  margin: 0;
  padding: 0 40rpx;
  border-radius: 999rpx;
  color: #ffffff;
  background: #e60012;
  font-size: 28rpx;
  font-weight: 700;
  line-height: 84rpx;
}

.submit-button::after {
  border: 0;
}

.submit-button[disabled] {
  color: #ffffff;
  background: #cccccc;
}

.state-panel {
  display: flex;
  align-items: center;
  flex-direction: column;
  gap: 15rpx;
  margin-top: 100rpx;
  padding: 65rpx 30rpx;
  border-radius: 24rpx;
  color: #8c8c8c;
  background: #ffffff;
  box-shadow: 0 8rpx 24rpx rgba(0, 0, 0, 0.04);
  text-align: center;
}

.state-mark {
  display: flex;
  width: 92rpx;
  height: 92rpx;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  color: #e60012;
  background: #fff0f0;
}

.state-title {
  color: #1a1a1a;
  font-size: 30rpx;
  font-weight: 600;
}

.state-desc {
  color: #8c8c8c;
  font-size: 24rpx;
  line-height: 1.75;
}

.state-button {
  width: 280rpx;
  height: 77rpx;
  margin: 9rpx 0 0;
  padding: 0;
  border-radius: 999rpx;
  color: #ffffff;
  background: #e60012;
  font-size: 26rpx;
  font-weight: 600;
  line-height: 77rpx;
}

.state-button::after {
  border: 0;
}

.state-button.ghost {
  margin-top: 0;
  color: #e60012;
  background: #fff0f0;
}
</style>
