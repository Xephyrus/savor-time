<script setup lang="ts">
import { computed, ref } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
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
const couponCount = ref(0)

const displayName = computed(
  () => auth.user?.nickname || auth.user?.name || '好食光会员',
)

const continueLabel = computed(() => {
  const { storeName, tableNo } = dining.context
  const store = storeName || '上次浏览的门店'
  return tableNo ? `${store} · ${tableNo} 桌` : store
})

const bannerUrl = computed(() => dining.context.bannerUrl.trim())

const memberProgress = computed(() => {
  const earned = Math.min(points.value, 349)
  return {
    current: earned,
    target: 349,
    percent: Math.min(100, Math.round((earned / 349) * 100)),
  }
})

async function loadMemberSummary() {
  const storeId = dining.context.storeId
  if (!storeId || !auth.isLoggedIn) {
    points.value = 0
    couponCount.value = 0
    return
  }

  try {
    const summary = await fetchMemberPoints(storeId)
    points.value = summary.points
  } catch {
    points.value = 0
  }

  try {
    const coupons = await fetchMyCoupons(storeId, 'unused')
    couponCount.value = coupons.items?.length ?? 0
  } catch {
    couponCount.value = 0
  }
}

function goMenu() {
  switchTab('/pages/menu/menu')
}

function goOrders() {
  switchTab('/pages/orders/orders')
}

function goMine() {
  switchTab('/pages/mine/mine')
}

function goCoupons() {
  uni.navigateTo({ url: '/pages/coupons/coupons' })
}

function toastSoon(title: string) {
  uni.showToast({ title, icon: 'none' })
}

function handleDiningCode(raw: string) {
  if (dining.setFromCode(raw)) {
    goMenu()
    return
  }

  uni.showToast({ title: '没有识别到有效的桌码', icon: 'none' })
}

function scanDiningCode() {
  uni.scanCode({
    onlyFromCamera: false,
    scanType: ['qrCode'],
    success: (result) => handleDiningCode(result.result),
    fail: () => {},
  })
}

function manualDiningCode() {
  uni.showModal({
    title: '输入桌码',
    editable: true,
    placeholderText: '粘贴桌码链接、32 位桌码或门店参数',
    confirmText: '进入点餐',
    success: (result) => {
      if (result.confirm && result.content) {
        handleDiningCode(result.content)
      }
    },
  })
}

function startDineIn() {
  if (dining.hasContext) {
    goMenu()
    return
  }

  uni.showActionSheet({
    itemList: ['扫描桌码', '手动输入桌码'],
    success: (res) => {
      if (res.tapIndex === 0) scanDiningCode()
      if (res.tapIndex === 1) manualDiningCode()
    },
  })
}

function browseMenu() {
  if (dining.context.storeId) {
    goMenu()
    return
  }

  uni.showToast({ title: '请先扫描门店或桌台二维码', icon: 'none' })
}

function resolveDiningFromLaunch(params: Record<string, unknown>): boolean {
  if (typeof params.scene === 'string' && params.scene !== '') {
    let scene = params.scene
    try {
      scene = decodeURIComponent(scene)
    } catch {
      // keep original
    }

    if (dining.setFromCode(scene)) {
      return true
    }
  }

  return dining.setFromParams(params)
}

onLoad((options) => {
  const params = (options ?? {}) as Record<string, unknown>
  const openedFromCode = resolveDiningFromLaunch(params)
  const redirect = openedFromCode || dining.hasContext
    ? '/pages/menu/menu'
    : '/pages/index/index'

  if (!auth.requireLogin(redirect)) {
    return
  }

  if (openedFromCode || dining.hasContext) {
    setTimeout(() => goMenu(), 80)
  }
})

onShow(() => {
  if (!auth.isLoggedIn) {
    auth.requireLogin(dining.hasContext ? '/pages/menu/menu' : '/pages/index/index')
    return
  }

  void loadMemberSummary()
})
</script>

<template>
  <scroll-view class="home-page" scroll-y :style="safeAreaVars">
    <view class="hero" :class="{ 'has-banner': !!bannerUrl }">
      <image
        v-if="bannerUrl"
        class="hero-banner"
        :src="bannerUrl"
        mode="aspectFill"
      />
      <view class="hero-glow"></view>
      <view class="hero-copy">
        <text class="hero-kicker">好食光会员日</text>
        <text class="hero-title">扫码落座</text>
        <text class="hero-title accent">先点后出餐</text>
        <text class="hero-desc">实付满额可领券 · 积分兑换好味道</text>
        <button class="hero-cta" @click="goCoupons">马上参与</button>
      </view>
      <view v-if="!bannerUrl" class="hero-art">
        <view class="hero-orb"></view>
        <view class="hero-orb soft"></view>
        <view class="hero-mark">
          <SavorIcon name="dine" tone="plain" size="lg" variant="bare" />
        </view>
      </view>
    </view>

    <view class="member-card savor-card">
      <view class="member-main">
        <image
          v-if="auth.user?.avatar_url"
          class="avatar"
          :src="auth.user.avatar_url"
          mode="aspectFill"
        />
        <view v-else class="avatar placeholder">{{ displayName.slice(0, 1) }}</view>
        <view class="member-meta">
          <view class="member-row">
            <text class="member-name">{{ displayName }}</text>
            <text class="member-badge">好食光会员</text>
          </view>
          <view class="progress-track">
            <view class="progress-bar" :style="{ width: `${memberProgress.percent}%` }"></view>
          </view>
          <text class="progress-text">
            积分 {{ memberProgress.current }}/{{ memberProgress.target }}
          </text>
        </view>
      </view>
      <view class="member-stats">
        <view class="stat" @click="goMine">
          <text class="stat-num">{{ points }}</text>
          <text class="stat-label">积分</text>
        </view>
        <view class="stat" @click="goCoupons">
          <text class="stat-num">{{ couponCount }}</text>
          <text class="stat-label">优惠券</text>
        </view>
      </view>
    </view>

    <view class="dual-card savor-card">
      <view class="dual-item left" @click="startDineIn">
        <SavorIcon name="dine" tone="green" size="md" />
        <view class="dual-copy">
          <text class="dual-title">到店点餐</text>
          <text class="dual-desc">扫码免排队</text>
        </view>
      </view>
      <view class="dual-divider"></view>
      <view class="dual-item right" @click="browseMenu">
        <SavorIcon name="browse" tone="brand" size="md" />
        <view class="dual-copy">
          <text class="dual-title">浏览菜单</text>
          <text class="dual-desc">先看看再下单</text>
        </view>
      </view>
    </view>

    <view v-if="dining.hasContext" class="continue-card savor-card" @click="goMenu">
      <view>
        <text class="continue-label">继续上次</text>
        <text class="continue-value">{{ continueLabel }}</text>
      </view>
      <view class="continue-arrow">
        <text>去点餐</text>
        <SavorIcon name="chevron" variant="bare" size="xs" tone="brand" />
      </view>
    </view>

    <view class="grid-card savor-card">
      <view class="grid-item" @click="goMine">
        <SavorIcon name="member" tone="navy" size="md" />
        <text class="grid-title">会员权益</text>
        <text class="grid-sub">积分兑换</text>
      </view>
      <view class="grid-item" @click="goCoupons">
        <SavorIcon name="coupon" tone="brand" size="md" />
        <text class="grid-title">领券中心</text>
        <text class="grid-sub">优惠不停</text>
      </view>
      <view class="grid-item" @click="goOrders">
        <SavorIcon name="order" tone="green" size="md" />
        <text class="grid-title">我的订单</text>
        <text class="grid-sub">出餐进度</text>
      </view>
      <view class="grid-item" @click="toastSoon('敬请期待')">
        <SavorIcon name="delivery" tone="warm" size="md" />
        <text class="grid-title">外送服务</text>
        <text class="grid-sub">即将上线</text>
      </view>
    </view>

    <view class="promo-row">
      <view class="promo-large savor-card" @click="goMenu">
        <text class="promo-kicker">今日推荐</text>
        <text class="promo-title">堂食现点现做</text>
        <view class="promo-btn">立即下单</view>
        <view class="promo-deco"></view>
      </view>
      <view class="promo-stack">
        <view class="promo-small savor-card member" @click="goMine">
          <SavorIcon name="gift" tone="navy" size="sm" />
          <text class="promo-small-title">会员专享</text>
          <text class="promo-small-desc">积分兑好礼</text>
        </view>
        <view class="promo-small savor-card coupon" @click="goCoupons">
          <SavorIcon name="coupon" tone="brand" size="sm" />
          <text class="promo-small-title">优惠将至</text>
          <text class="promo-small-desc">去领券中心</text>
        </view>
      </view>
    </view>

    <view class="home-footer">
      <text>SavorTime · 好食光</text>
    </view>
  </scroll-view>
</template>

<style lang="scss" scoped>
.home-page {
  height: 100vh;
  background: #f5f5f5;
  box-sizing: border-box;
}

.hero {
  position: relative;
  z-index: 1;
  display: flex;
  min-height: 380rpx;
  padding: 40rpx 32rpx 72rpx;
  overflow: hidden;
  color: #fff;
  background: linear-gradient(145deg, #c40010 0%, #e60012 42%, #ff5a3c 78%, #ff8a4c 100%);
}

.hero.has-banner {
  background: #8f0a12;
}

.hero-banner {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  z-index: 0;
}

.hero.has-banner::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
  background: linear-gradient(
    115deg,
    rgba(140, 8, 16, 0.78) 0%,
    rgba(198, 0, 16, 0.52) 48%,
    rgba(0, 0, 0, 0.18) 100%
  );
}

.hero-glow {
  position: absolute;
  top: -80rpx;
  left: -60rpx;
  width: 280rpx;
  height: 280rpx;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.12);
}

.hero-copy {
  position: relative;
  z-index: 2;
  flex: 1;
  padding-right: 160rpx;
}

.hero.has-banner .hero-copy {
  padding-right: 0;
}

.hero-kicker {
  display: block;
  font-size: 24rpx;
  letter-spacing: 2rpx;
  opacity: 0.92;
}

.hero-title {
  display: block;
  margin-top: 10rpx;
  font-size: 56rpx;
  font-weight: 800;
  line-height: 1.18;
}

.hero-title.accent {
  color: #ffe566;
}

.hero-desc {
  display: block;
  margin-top: 14rpx;
  font-size: 24rpx;
  line-height: 1.5;
  opacity: 0.9;
}

.hero-cta {
  width: 220rpx;
  height: 68rpx;
  margin: 28rpx 0 0;
  border-radius: 999rpx;
  color: #e60012;
  background: #fff;
  box-shadow: 0 8rpx 20rpx rgba(0, 0, 0, 0.12);
  font-size: 26rpx;
  font-weight: 700;
  line-height: 68rpx;
}

.hero-cta::after {
  border: 0;
}

.hero-art {
  position: absolute;
  right: -12rpx;
  bottom: 36rpx;
  z-index: 1;
  display: flex;
  width: 240rpx;
  height: 240rpx;
  align-items: center;
  justify-content: center;
}

.hero-orb {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.16);
}

.hero-orb.soft {
  inset: 28rpx;
  background: rgba(255, 229, 102, 0.18);
}

.hero-mark {
  position: relative;
  z-index: 1;
  display: flex;
  width: 120rpx;
  height: 120rpx;
  align-items: center;
  justify-content: center;
  color: #fff;
}

.member-card {
  position: relative;
  z-index: 3;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20rpx;
  margin: -36rpx 24rpx 24rpx;
  padding: 28rpx;
  background: #fff;
  border-radius: 24rpx;
  box-shadow: 0 8rpx 24rpx rgba(0, 0, 0, 0.08);
}

.member-main {
  display: flex;
  min-width: 0;
  flex: 1;
  align-items: center;
  gap: 18rpx;
}

.avatar {
  width: 88rpx;
  height: 88rpx;
  border-radius: 50%;
  background: #f5f5f5;
}

.avatar.placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  background: linear-gradient(135deg, #e60012, #ff7a45);
  font-size: 36rpx;
  font-weight: 700;
}

.member-meta {
  min-width: 0;
  flex: 1;
}

.member-row {
  display: flex;
  align-items: center;
  gap: 12rpx;
}

.member-name {
  overflow: hidden;
  color: #1a1a1a;
  font-size: 30rpx;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.member-badge {
  flex-shrink: 0;
  padding: 4rpx 12rpx;
  border-radius: 999rpx;
  color: #fff;
  background: #1d3557;
  font-size: 18rpx;
}

.progress-track {
  height: 10rpx;
  margin-top: 14rpx;
  overflow: hidden;
  border-radius: 999rpx;
  background: #f0f0f0;
}

.progress-bar {
  height: 100%;
  border-radius: 999rpx;
  background: #e60012;
}

.progress-text {
  display: block;
  margin-top: 8rpx;
  color: #8c8c8c;
  font-size: 20rpx;
}

.member-stats {
  display: flex;
  flex-shrink: 0;
  gap: 24rpx;
}

.stat {
  display: flex;
  flex-direction: column;
  align-items: center;
}

.stat-num {
  color: #111111;
  font-size: 34rpx;
  font-weight: 800;
  line-height: 1.2;
}

.stat-label {
  margin-top: 6rpx;
  color: #595959;
  font-size: 22rpx;
}

.dual-card {
  display: flex;
  margin: 0 24rpx;
  overflow: hidden;
  background: #fff;
  border-radius: 24rpx;
  box-shadow: var(--savor-shadow);
}

.dual-item {
  display: flex;
  flex: 1;
  align-items: center;
  gap: 16rpx;
  padding: 32rpx 24rpx;
}

.dual-item.left {
  background: linear-gradient(135deg, rgba(47, 155, 90, 0.1), transparent 72%);
}

.dual-item.right {
  background: linear-gradient(225deg, rgba(230, 0, 18, 0.08), transparent 72%);
}

.dual-divider {
  width: 1rpx;
  margin: 28rpx 0;
  background: #eeeeee;
}

.dual-copy {
  display: flex;
  min-width: 0;
  flex-direction: column;
}

.dual-title {
  color: #1a1a1a;
  font-size: 32rpx;
  font-weight: 800;
}

.dual-desc {
  margin-top: 6rpx;
  color: #595959;
  font-size: 22rpx;
}

.continue-card {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin: 20rpx 24rpx 0;
  padding: 24rpx 28rpx;
  background: #fff;
  border-radius: 24rpx;
}

.continue-label {
  display: block;
  color: #8c8c8c;
  font-size: 20rpx;
}

.continue-value {
  display: block;
  margin-top: 4rpx;
  color: #1a1a1a;
  font-size: 28rpx;
  font-weight: 600;
}

.continue-arrow {
  display: flex;
  align-items: center;
  gap: 4rpx;
  color: #e60012;
  font-size: 26rpx;
  font-weight: 600;
}

.grid-card {
  display: flex;
  margin: 20rpx 24rpx 0;
  padding: 32rpx 12rpx 28rpx;
  background: #fff;
  border-radius: 24rpx;
  box-shadow: var(--savor-shadow);
}

.grid-item {
  display: flex;
  flex: 1;
  flex-direction: column;
  align-items: center;
}

.grid-title {
  margin-top: 14rpx;
  color: #1a1a1a;
  font-size: 24rpx;
  font-weight: 600;
}

.grid-sub {
  margin-top: 4rpx;
  color: #8c8c8c;
  font-size: 18rpx;
}

.promo-row {
  display: flex;
  gap: 16rpx;
  margin: 20rpx 24rpx 0;
}

.promo-large {
  position: relative;
  display: flex;
  width: 0;
  flex: 1.15;
  flex-direction: column;
  overflow: hidden;
  min-height: 300rpx;
  padding: 28rpx;
  background: linear-gradient(160deg, #fff 36%, rgba(230, 0, 18, 0.1) 100%);
  border-radius: 24rpx;
  box-shadow: var(--savor-shadow);
}

.promo-kicker {
  position: relative;
  z-index: 1;
  color: #e60012;
  font-size: 22rpx;
  font-weight: 700;
}

.promo-title {
  position: relative;
  z-index: 1;
  margin-top: 10rpx;
  color: #1a1a1a;
  font-size: 32rpx;
  font-weight: 800;
}

.promo-btn {
  position: relative;
  z-index: 1;
  width: fit-content;
  margin-top: auto;
  padding: 12rpx 24rpx;
  border-radius: 999rpx;
  color: #fff;
  background: #e60012;
  font-size: 22rpx;
  font-weight: 600;
}

.promo-deco {
  position: absolute;
  right: -40rpx;
  bottom: -40rpx;
  width: 180rpx;
  height: 180rpx;
  border-radius: 50%;
  background: rgba(230, 0, 18, 0.1);
}

.promo-stack {
  display: flex;
  width: 0;
  flex: 0.85;
  flex-direction: column;
  gap: 16rpx;
}

.promo-small {
  display: flex;
  flex: 1;
  flex-direction: column;
  justify-content: center;
  gap: 8rpx;
  padding: 22rpx;
  background: #fff;
  border-radius: 24rpx;
  box-shadow: var(--savor-shadow);
}

.promo-small.member {
  background: linear-gradient(145deg, #fff 50%, rgba(29, 53, 87, 0.06));
}

.promo-small.coupon {
  background: linear-gradient(145deg, #fff 50%, rgba(230, 0, 18, 0.06));
}

.promo-small-title {
  color: #1a1a1a;
  font-size: 26rpx;
  font-weight: 700;
}

.promo-small-desc {
  color: #595959;
  font-size: 20rpx;
}

.home-footer {
  padding: 40rpx 0 48rpx;
  color: #b3b3b3;
  font-size: 22rpx;
  text-align: center;
}
</style>
