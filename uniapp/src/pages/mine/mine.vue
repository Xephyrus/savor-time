<script setup lang="ts">
import { computed, ref } from 'vue'
import { onShow } from '@dcloudio/uni-app'
import { fetchMyCoupons } from '@/api/coupon'
import { fetchMemberPoints } from '@/api/member'
import { useSafeArea } from '@/composables/useSafeArea'
import { useAuthStore } from '@/stores/auth'
import { useDiningStore } from '@/stores/dining'
import { switchTab } from '@/utils/navigate'

const auth = useAuthStore()
const dining = useDiningStore()
const { cssVars: safeAreaVars } = useSafeArea()
const points = ref(0)
const lifetimePoints = ref(0)
const couponCount = ref(0)

const displayName = computed(
  () => auth.user?.nickname || auth.user?.name || '好食光会员',
)

const progress = computed(() => {
  const current = Math.min(lifetimePoints.value || points.value, 349)
  return {
    current,
    target: 349,
    percent: Math.min(100, Math.round((current / 349) * 100)),
  }
})

async function loadPoints() {
  const storeId = dining.context.storeId
  if (!storeId || !auth.isLoggedIn) {
    points.value = 0
    lifetimePoints.value = 0
    couponCount.value = 0
    return
  }

  try {
    const summary = await fetchMemberPoints(storeId)
    points.value = summary.points
    lifetimePoints.value = summary.lifetime_points
  } catch {
    points.value = 0
    lifetimePoints.value = 0
  }

  try {
    const coupons = await fetchMyCoupons(storeId, 'unused')
    couponCount.value = coupons.items?.length ?? 0
  } catch {
    couponCount.value = 0
  }
}

function goOrders() {
  switchTab('/pages/orders/orders')
}

function goCoupons() {
  uni.navigateTo({ url: '/pages/coupons/coupons' })
}

function goMenu() {
  switchTab('/pages/menu/menu')
}

function toastSoon() {
  uni.showToast({ title: '敬请期待', icon: 'none' })
}

async function handleLogout() {
  await auth.logout()
}

onShow(() => {
  if (!auth.requireLogin('/pages/mine/mine')) {
    return
  }

  void loadPoints()
})
</script>

<template>
  <scroll-view class="mine-page" scroll-y :style="safeAreaVars">
    <view class="header">
      <view class="header-glow"></view>
      <image
        v-if="auth.user?.avatar_url"
        class="avatar"
        :src="auth.user.avatar_url"
        mode="aspectFill"
      />
      <view v-else class="avatar placeholder">{{ displayName.slice(0, 1) }}</view>
      <view class="header-meta">
        <text class="name">{{ displayName }}</text>
        <text class="sub">好食光会员 · 扫码点餐更方便</text>
      </view>
    </view>

    <view class="member-card">
      <view class="member-top">
        <view>
          <text class="tier">好食光会员</text>
          <view class="progress-track">
            <view class="progress-bar" :style="{ width: `${progress.percent}%` }"></view>
          </view>
          <text class="progress-text">成长值 {{ progress.current }}/{{ progress.target }}</text>
        </view>
        <SavorIcon name="member" tone="plain" size="lg" />
      </view>
      <view class="privilege-card">
        <view class="privilege-head">
          <text>已解锁会员权益</text>
          <SavorIcon name="chevron" variant="bare" size="xs" tone="muted" />
        </view>
        <view class="privilege-row">
          <view class="privilege-item">
            <SavorIcon name="gift" tone="navy" size="sm" />
            <text>积分兑换</text>
          </view>
          <view class="privilege-item">
            <SavorIcon name="coupon" tone="brand" size="sm" />
            <text>专属优惠</text>
          </view>
          <view class="privilege-item">
            <SavorIcon name="order" tone="green" size="sm" />
            <text>出餐提醒</text>
          </view>
          <view class="privilege-item">
            <SavorIcon name="member" tone="warm" size="sm" />
            <text>活动优先</text>
          </view>
        </view>
      </view>
    </view>

    <view class="assets-card savor-card">
      <text class="section-title">我的资产</text>
      <view class="assets-grid">
        <view class="asset" @click="toastSoon">
          <text class="asset-num">¥0</text>
          <text class="asset-label">余额</text>
        </view>
        <view class="asset" @click="toastSoon">
          <text class="asset-num">¥0</text>
          <text class="asset-label">礼品卡</text>
        </view>
        <view class="asset" @click="goMenu">
          <text class="asset-num">{{ points }}</text>
          <text class="asset-label">积分</text>
        </view>
        <view class="asset" @click="goCoupons">
          <text class="asset-num">{{ couponCount }}</text>
          <text class="asset-label">优惠券</text>
        </view>
      </view>
    </view>

    <view class="promo-banner" @click="goCoupons">
      <text class="promo-title">好食光省钱券包</text>
      <text class="promo-desc">下单立减 · 会员专享</text>
      <view class="promo-btn">去领券</view>
    </view>

    <view class="services-card savor-card">
      <text class="section-title">更多服务</text>
      <view class="services-grid">
        <view class="service" @click="goCoupons">
          <SavorIcon name="coupon" tone="brand" size="md" />
          <text>领券中心</text>
        </view>
        <view class="service" @click="goOrders">
          <SavorIcon name="order" tone="green" size="md" />
          <text>我的订单</text>
        </view>
        <view class="service" @click="toastSoon">
          <SavorIcon name="member" tone="navy" size="md" />
          <text>联系客服</text>
        </view>
        <view class="service" @click="toastSoon">
          <SavorIcon name="gift" tone="warm" size="md" />
          <text>关于我们</text>
        </view>
      </view>
    </view>

    <button class="logout-btn" @click="handleLogout">退出登录</button>
    <view class="footer">SavorTime · 好食光</view>
  </scroll-view>
</template>

<style lang="scss" scoped>
.mine-page {
  height: 100vh;
  background: #f5f5f5;
  box-sizing: border-box;
}

.header {
  position: relative;
  display: flex;
  overflow: hidden;
  align-items: center;
  gap: 20rpx;
  padding: 48rpx 32rpx 36rpx;
  color: #fff;
  background: linear-gradient(145deg, #c40010 0%, #e60012 55%, #ff7a45 100%);
}

.header-glow {
  position: absolute;
  top: -60rpx;
  right: -40rpx;
  width: 220rpx;
  height: 220rpx;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.14);
}

.avatar {
  position: relative;
  z-index: 1;
  width: 110rpx;
  height: 110rpx;
  border: 4rpx solid rgba(255, 255, 255, 0.55);
  border-radius: 50%;
  background: #fff;
  box-sizing: border-box;
}

.avatar.placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  color: #e60012;
  background: #fff;
  font-size: 42rpx;
  font-weight: 700;
}

.header-meta {
  position: relative;
  z-index: 1;
}

.name {
  display: block;
  color: #fff;
  font-size: 36rpx;
  font-weight: 800;
}

.sub {
  display: block;
  margin-top: 8rpx;
  color: rgba(255, 255, 255, 0.88);
  font-size: 22rpx;
}

.member-card {
  position: relative;
  z-index: 2;
  margin: -24rpx 24rpx 0;
  padding: 28rpx;
  border-radius: 28rpx;
  color: #fff;
  background:
    radial-gradient(circle at 88% 20%, rgba(255, 255, 255, 0.16), transparent 40%),
    linear-gradient(135deg, #1d3557, #274c77 60%, #16324f);
  box-shadow: var(--savor-shadow-strong);
}

.member-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
}

.tier {
  display: block;
  font-size: 34rpx;
  font-weight: 800;
}

.progress-track {
  width: 360rpx;
  height: 10rpx;
  margin-top: 18rpx;
  overflow: hidden;
  border-radius: 999rpx;
  background: rgba(255, 255, 255, 0.22);
}

.progress-bar {
  height: 100%;
  border-radius: 999rpx;
  background: linear-gradient(90deg, #ffd666, #fff);
}

.progress-text {
  display: block;
  margin-top: 10rpx;
  font-size: 20rpx;
  opacity: 0.85;
}

.privilege-card {
  margin-top: 24rpx;
  padding: 22rpx;
  border-radius: 20rpx;
  background: rgba(255, 255, 255, 0.96);
  color: #1a1a1a;
}

.privilege-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 24rpx;
  font-weight: 600;
}

.privilege-row {
  display: flex;
  margin-top: 18rpx;
}

.privilege-item {
  display: flex;
  flex: 1;
  flex-direction: column;
  align-items: center;
  gap: 10rpx;
  color: #595959;
  font-size: 18rpx;
}

.assets-card,
.services-card {
  margin: 20rpx 24rpx 0;
  padding: 28rpx 24rpx;
  background: #fff;
  border-radius: 24rpx;
}

.section-title {
  display: block;
  color: #1a1a1a;
  font-size: 28rpx;
  font-weight: 700;
}

.assets-grid,
.services-grid {
  display: flex;
  margin-top: 24rpx;
}

.asset,
.service {
  display: flex;
  flex: 1;
  flex-direction: column;
  align-items: center;
  gap: 10rpx;
}

.asset-num {
  color: #111111;
  font-size: 34rpx;
  font-weight: 800;
  line-height: 1.2;
}

.asset-label,
.service text {
  color: #595959;
  font-size: 22rpx;
}

.promo-banner {
  margin: 20rpx 24rpx 0;
  padding: 28rpx;
  border-radius: 24rpx;
  color: #fff;
  background: linear-gradient(135deg, #ff7a45, #e60012);
  box-shadow: 0 8rpx 20rpx rgba(230, 0, 18, 0.18);
}

.promo-title {
  display: block;
  font-size: 32rpx;
  font-weight: 800;
}

.promo-desc {
  display: block;
  margin-top: 8rpx;
  font-size: 22rpx;
  opacity: 0.92;
}

.promo-btn {
  width: fit-content;
  margin-top: 18rpx;
  padding: 10rpx 24rpx;
  border-radius: 999rpx;
  color: #e60012;
  background: #fff;
  font-size: 22rpx;
  font-weight: 700;
}

.logout-btn {
  width: auto;
  height: 84rpx;
  margin: 28rpx 24rpx 0;
  border-radius: 20rpx;
  color: #666;
  background: #fff;
  font-size: 28rpx;
  line-height: 84rpx;
}

.logout-btn::after {
  border: 0;
}

.footer {
  padding: 28rpx 0 48rpx;
  color: #bbb;
  font-size: 22rpx;
  text-align: center;
}
</style>
