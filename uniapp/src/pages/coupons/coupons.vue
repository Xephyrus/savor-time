<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onPullDownRefresh, onShow } from '@dcloudio/uni-app'
import {
  claimCoupon,
  fetchAvailableCoupons,
  fetchMyCoupons,
} from '@/api/coupon'
import { ApiRequestError } from '@/api/request'
import { useAuthStore } from '@/stores/auth'
import { useDiningStore } from '@/stores/dining'
import type {
  AvailableCoupon,
  AvailableCouponList,
  UserCoupon,
  UserCouponList,
} from '@/types/customer'
import { useSafeArea } from '@/composables/useSafeArea'
import { formatDateTime, formatPrice } from '@/utils/format'
import { switchTab } from '@/utils/navigate'

const auth = useAuthStore()
const { cssVars: safeAreaVars } = useSafeArea()
const dining = useDiningStore()
const available = ref<AvailableCoupon[]>([])
const myCoupons = ref<UserCoupon[]>([])
const loading = ref(false)
const loadedOnce = ref(false)
const errorMessage = ref('')
const claimingId = ref<number | null>(null)
const mineTab = ref<'unused' | 'used'>('unused')

const storeId = computed(() => dining.context.storeId)
const visibleMine = computed(() =>
  myCoupons.value.filter((item) =>
    mineTab.value === 'unused' ? item.status === 0 : item.status === 1,
  ),
)

function claimedCount(couponId: number): number {
  return myCoupons.value.filter((item) => item.coupon_id === couponId).length
}

function claimLabel(coupon: AvailableCoupon): string {
  if (coupon.remaining_count === 0) {
    return '已领完'
  }

  if (auth.isLoggedIn && claimedCount(coupon.id) >= coupon.per_user_limit) {
    return '已领取'
  }

  return '立即领取'
}

function canClaim(coupon: AvailableCoupon): boolean {
  if (coupon.remaining_count === 0) {
    return false
  }

  return !(auth.isLoggedIn && claimedCount(coupon.id) >= coupon.per_user_limit)
}

function validityText(coupon: AvailableCoupon): string {
  if (!coupon.ends_at) {
    return '长期有效'
  }

  return `有效期至 ${formatDateTime(coupon.ends_at)}`
}

function toast(message: string) {
  uni.showToast({ title: message, icon: 'none', duration: 2200 })
}

async function load(showLoading = true) {
  if (!storeId.value) {
    errorMessage.value = '请先扫描门店或桌台二维码，再领取优惠券'
    loadedOnce.value = true
    loading.value = false
    return
  }

  if (showLoading) {
    loading.value = true
  }

  errorMessage.value = ''

  try {
    const emptyMine: UserCouponList = { items: [] }
    const [availableResult, mineResult] = await Promise.all([
      fetchAvailableCoupons(storeId.value),
      auth.isLoggedIn ? fetchMyCoupons(storeId.value, 'all') : Promise.resolve(emptyMine),
    ]) as [AvailableCouponList, UserCouponList]
    available.value = availableResult.items
    myCoupons.value = mineResult.items
  } catch (error) {
    errorMessage.value = error instanceof ApiRequestError
      ? error.message
      : '优惠券加载失败，请稍后重试'
  } finally {
    loading.value = false
    loadedOnce.value = true
    uni.stopPullDownRefresh()
  }
}

async function claim(coupon: AvailableCoupon) {
  if (claimingId.value !== null || !canClaim(coupon)) {
    return
  }

  if (!auth.requireLogin('/pages/coupons/coupons')) {
    return
  }

  claimingId.value = coupon.id

  try {
    await claimCoupon(coupon.id)
    toast('领取成功，结算时可以使用')
    await load(false)
  } catch (error) {
    toast(error instanceof ApiRequestError ? error.message : '领取失败，请稍后重试')
  } finally {
    claimingId.value = null
  }
}

function handleLogin() {
  auth.requireLogin('/pages/coupons/coupons')
}

function useCoupon() {
  if (getCurrentPages().length > 1) {
    uni.navigateBack({
      delta: 1,
      fail: () => switchTab('/pages/menu/menu'),
    })
    return
  }

  switchTab('/pages/menu/menu')
}

function goHome() {
  switchTab('/pages/index/index')
}

onLoad(() => {
  if (!auth.requireLogin('/pages/coupons/coupons')) {
    return
  }

  void load(true)
})

onShow(() => {
  if (!auth.requireLogin('/pages/coupons/coupons')) {
    return
  }

  if (loadedOnce.value) {
    void load(false)
  }
})

onPullDownRefresh(() => {
  void load(false)
})
</script>

<template>
  <view class="coupons-page" :style="safeAreaVars">
    <view class="coupon-hero">
      <text class="hero-kicker">SAVE A LITTLE, SAVOR MORE</text>
      <text class="hero-title">领券中心</text>
      <text class="hero-desc">
        {{ dining.context.storeName || '当前门店' }} · 先领券，点餐结算时自动抵扣。
      </text>
    </view>

    <view v-if="errorMessage && available.length === 0 && myCoupons.length === 0" class="state-panel">
      <view class="state-mark">
        <SavorIcon name="coupon" tone="plain" size="lg" variant="bare" />
      </view>
      <text class="state-title">{{ errorMessage }}</text>
      <button class="state-button" @click="load(true)">重新加载</button>
      <button class="state-button ghost" @click="goHome">返回首页</button>
    </view>

    <view v-else-if="loading && available.length === 0 && myCoupons.length === 0" class="state-panel">
      <view class="state-mark">
        <SavorIcon name="coupon" tone="plain" size="lg" variant="bare" />
      </view>
      <text class="state-title">正在准备优惠券…</text>
    </view>

    <template v-else>
      <view class="section-heading">
        <view>
          <text class="section-kicker">CLAIM NOW</text>
          <text class="section-title">可领取优惠券</text>
        </view>
        <text class="section-count">{{ available.length }} 张</text>
      </view>

      <view v-if="available.length === 0" class="empty-card">
        当前门店暂时没有可领取的优惠券，稍后再来看看吧。
      </view>

      <view
        v-for="coupon in available"
        :key="coupon.id"
        class="coupon-card"
        :class="{ exhausted: !canClaim(coupon) }"
      >
        <view class="coupon-value">
          <text class="coupon-currency">¥</text>
          <text class="coupon-number">{{ (coupon.amount / 100).toFixed(2) }}</text>
          <text class="coupon-threshold">
            {{ coupon.min_order_amount > 0 ? `满 ${formatPrice(coupon.min_order_amount)} 可用` : '无门槛使用' }}
          </text>
        </view>
        <view class="coupon-body">
          <text class="coupon-name">{{ coupon.name }}</text>
          <text class="coupon-meta">{{ coupon.type_label }} · 每人限领 {{ coupon.per_user_limit }} 张</text>
          <text class="coupon-valid">{{ validityText(coupon) }}</text>
          <view class="coupon-foot">
            <text v-if="coupon.remaining_count !== null" class="coupon-stock">
              剩余 {{ coupon.remaining_count }} 张
            </text>
            <text v-else class="coupon-stock">不限量发放</text>
            <button
              class="claim-button"
              :class="{ disabled: !canClaim(coupon) }"
              :disabled="!canClaim(coupon) || claimingId !== null"
              @click="claim(coupon)"
            >
              {{ claimingId === coupon.id ? '领取中…' : claimLabel(coupon) }}
            </button>
          </view>
        </view>
      </view>

      <view class="my-heading">
        <view>
          <text class="section-kicker">MY WALLET</text>
          <text class="section-title">我的优惠券</text>
        </view>
        <view v-if="auth.isLoggedIn" class="mine-tabs">
          <text :class="{ active: mineTab === 'unused' }" @click="mineTab = 'unused'">未使用</text>
          <text :class="{ active: mineTab === 'used' }" @click="mineTab = 'used'">已使用</text>
        </view>
      </view>

      <view v-if="!auth.isLoggedIn" class="empty-card my-empty">
        <text class="my-empty-title">登录后查看已领取的优惠券</text>
        <text class="my-empty-desc">在微信小程序中登录后，即可领取并管理您的优惠券。</text>
        <button class="state-button" @click="handleLogin">微信授权登录</button>
      </view>
      <view v-else-if="visibleMine.length === 0" class="empty-card">
        {{ mineTab === 'unused' ? '还没有未使用的优惠券，去上方领一张吧。' : '还没有已使用的优惠券记录。' }}
      </view>
      <view
        v-for="item in visibleMine"
        :key="item.id"
        class="my-coupon"
        :class="{ used: item.status === 1, expired: item.status === 0 && !item.usable_now }"
      >
        <view class="my-value">
          <text class="coupon-currency">¥</text>
          <text class="coupon-number">{{ ((item.coupon?.amount ?? 0) / 100).toFixed(2) }}</text>
          <text class="coupon-threshold">
            {{ item.coupon && item.coupon.min_order_amount > 0 ? `满 ${formatPrice(item.coupon.min_order_amount)} 可用` : '无门槛使用' }}
          </text>
        </view>
        <view class="my-copy">
          <text class="coupon-name">{{ item.coupon?.name || '优惠券' }}</text>
          <text class="coupon-valid">
            {{ item.coupon?.ends_at ? `有效期至 ${formatDateTime(item.coupon.ends_at)}` : '长期有效' }}
          </text>
          <text v-if="item.status === 1" class="coupon-status">已使用</text>
          <text v-else-if="!item.usable_now" class="coupon-status">已过期或已停用</text>
          <text v-else class="coupon-status available">可使用</text>
        </view>
        <button v-if="item.status === 0 && item.usable_now" class="use-button" @click="useCoupon">去使用</button>
        <text v-else class="used-mark">{{ item.status === 1 ? '已使用' : '已失效' }}</text>
      </view>

      <view class="page-foot">优惠券仅限当前门店使用，具体有效期与使用门槛以券面为准。</view>
    </template>
  </view>
</template>

<style lang="scss" scoped>
.coupons-page {
  min-height: 100vh;
  padding: 28rpx 28rpx 56rpx;
  padding-bottom: calc(56rpx + constant(safe-area-inset-bottom));
  padding-bottom: calc(56rpx + env(safe-area-inset-bottom));
  padding-bottom: calc(56rpx + var(--safe-area-bottom, 0px));
  background:
     #f5f5f5;
  box-sizing: border-box;
}

.coupon-hero {
  display: flex;
  flex-direction: column;
  padding: 36rpx 32rpx 34rpx;
  border-radius: 28rpx;
  color: #ffffff;
  background: linear-gradient(145deg, #c40010 0%, #e60012 48%, #ff7a45 100%);
  box-shadow: 0 8rpx 24rpx rgba(230, 0, 18, 0.16);
}

.hero-kicker {
  color: rgba(255, 255, 255, 0.92);
  font-size: 18rpx;
  font-weight: 700;
  letter-spacing: 3rpx;
  text-shadow: 0 1rpx 4rpx rgba(0, 0, 0, 0.18);
}

.section-kicker {
  color: #8c8c8c;
  font-size: 18rpx;
  font-weight: 700;
  letter-spacing: 3rpx;
}

.hero-title {
  margin-top: 8rpx;
  color: #ffffff;
  font-size: 48rpx;
  font-weight: 800;
  letter-spacing: 1rpx;
  text-shadow: 0 2rpx 8rpx rgba(0, 0, 0, 0.16);
}

.hero-desc {
  margin-top: 12rpx;
  color: #ffffff;
  font-size: 26rpx;
  font-weight: 500;
  line-height: 1.7;
  text-shadow: 0 1rpx 4rpx rgba(0, 0, 0, 0.22);
}

.section-heading,
.my-heading {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 20rpx;
  margin-top: 35rpx;
}

.section-kicker {
  display: block;
  color: #8c8c8c;
}

.section-title {
  display: block;
  margin-top: 6rpx;
  color: #1a1a1a;
  font-size: 34rpx;
  font-weight: 800;
}

.section-count {
  padding-bottom: 5rpx;
  color: #8c8c8c;
  font-size: 22rpx;
  white-space: nowrap;
}

.coupon-card,
.my-coupon {
  position: relative;
  display: flex;
  align-items: stretch;
  gap: 0;
  margin-top: 18rpx;
  overflow: hidden;
  border-radius: 20rpx;
  background: #ffffff;
  box-shadow: var(--savor-shadow);
}

.coupon-card.exhausted {
  opacity: 0.72;
}

.coupon-value,
.my-value {
  position: relative;
  display: flex;
  width: 200rpx;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  padding: 24rpx 16rpx;
  color: #e60012;
  background: rgba(230, 0, 18, 0.06);
  box-sizing: border-box;
}

.coupon-value::after,
.my-value::after {
  position: absolute;
  top: 16rpx;
  right: -1rpx;
  bottom: 16rpx;
  border-right: 2rpx dashed #ffc9c9;
  content: '';
}

.coupon-currency {
  align-self: flex-end;
  margin-right: 2rpx;
  padding-bottom: 10rpx;
  font-size: 24rpx;
  font-weight: 700;
}

.coupon-number {
  font-size: 52rpx;
  font-weight: 800;
  line-height: 1.1;
}

.coupon-threshold {
  width: 100%;
  margin-top: 4rpx;
  color: #595959;
  font-size: 19rpx;
  text-align: center;
}

.coupon-body,
.my-copy {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 6rpx;
  padding: 22rpx 20rpx 22rpx 24rpx;
}

.coupon-name {
  overflow: hidden;
  color: #1a1a1a;
  font-size: 28rpx;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.coupon-meta,
.coupon-valid {
  color: #8c8c8c;
  font-size: 20rpx;
  line-height: 1.55;
}

.coupon-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12rpx;
  margin-top: 4rpx;
}

.coupon-stock {
  color: #8c8c8c;
  font-size: 20rpx;
}

.claim-button,
.use-button {
  flex: 0 0 auto;
  margin: 0;
  padding: 0 22rpx;
  border-radius: 999rpx;
  color: #ffffff;
  background: #e60012;
  font-size: 22rpx;
  font-weight: 600;
  line-height: 56rpx;
}

.claim-button::after,
.use-button::after,
.state-button::after {
  border: 0;
}

.claim-button[disabled] {
  color: #8c8c8c;
  background: #e8e8e8;
}

.my-heading {
  margin-top: 46rpx;
}

.mine-tabs {
  display: flex;
  gap: 10rpx;
  padding-bottom: 4rpx;
}

.mine-tabs text {
  padding: 8rpx 18rpx;
  border-radius: 999rpx;
  color: #8c8c8c;
  background: #f0f0f0;
  font-size: 22rpx;
}

.mine-tabs text.active {
  color: #e60012;
  background: rgba(230, 0, 18, 0.1);
  font-weight: 600;
}

.my-coupon {
  align-items: center;
}

.my-coupon.used,
.my-coupon.expired {
  opacity: 0.7;
}

.my-coupon.used .my-value,
.my-coupon.used .coupon-name,
.my-coupon.expired .my-value,
.my-coupon.expired .coupon-name {
  color: #ad9c8d;
}

.my-coupon.used .coupon-number,
.my-coupon.expired .coupon-number {
  opacity: 0.65;
}

.coupon-status {
  color: #8c8c8c;
  font-size: 20rpx;
}

.coupon-status.available {
  color: #e60012;
  font-weight: 600;
}

.used-mark {
  flex: 0 0 auto;
  margin-right: 20rpx;
  color: #8c8c8c;
  font-size: 21rpx;
}

.use-button {
  flex: 0 0 auto;
  padding: 0 22rpx;
}

.empty-card {
  margin-top: 17rpx;
  padding: 39rpx 24rpx;
  border: 1rpx dashed #e0e0e0;
  border-radius: 22rpx;
  color: #8c8c8c;
  background: #fafafa;
  font-size: 24rpx;
  line-height: 1.8;
  text-align: center;
}

.my-empty {
  display: flex;
  align-items: center;
  flex-direction: column;
  gap: 10rpx;
}

.my-empty-title {
  color: #1a1a1a;
  font-size: 28rpx;
  font-weight: 600;
}

.my-empty-desc {
  font-size: 22rpx;
  line-height: 1.7;
}

.state-panel {
  display: flex;
  align-items: center;
  flex-direction: column;
  gap: 15rpx;
  margin-top: 80rpx;
  padding: 65rpx 30rpx;
  border: 1rpx dashed #e0e0e0;
  border-radius: 28rpx;
  color: #8c8c8c;
  background: #fafafa;
  text-align: center;
}

.state-mark {
  display: flex;
  width: 96rpx;
  height: 96rpx;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  color: #ffffff;
  background: #e60012;
}

.state-title {
  color: #1a1a1a;
  font-size: 30rpx;
  font-weight: 600;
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

.state-button.ghost {
  margin-top: 0;
  color: #e60012;
  background: #ffffff;
  border: 2rpx solid #e60012;
  box-sizing: border-box;
}

.page-foot {
  margin-top: 31rpx;
  color: #8c8c8c;
  font-size: 21rpx;
  line-height: 1.7;
  text-align: center;
}
</style>
