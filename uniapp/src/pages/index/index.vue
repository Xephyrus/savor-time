<script setup lang="ts">
import { computed } from 'vue'
import { onLoad, onShow } from '@dcloudio/uni-app'
import { useSafeArea } from '@/composables/useSafeArea'
import { useAuthStore } from '@/stores/auth'
import { useDiningStore } from '@/stores/dining'
import { safeNavigateTo } from '@/utils/navigate'

const auth = useAuthStore()
const dining = useDiningStore()
const { cssVars: safeAreaVars } = useSafeArea()

const continueLabel = computed(() => {
  const { storeName, tableNo } = dining.context
  const store = storeName || '上次浏览的门店'

  return tableNo ? `${store} · ${tableNo} 桌` : store
})

function goMenu() {
  if (!dining.hasContext) {
    uni.showToast({ title: '请先扫描桌码', icon: 'none' })
    return
  }

  safeNavigateTo('/pages/menu/menu')
}

function goOrders() {
  safeNavigateTo('/pages/orders/orders')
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
    success: (result) => {
      handleDiningCode(result.result)
    },
    fail: () => {
      // Users may close the scanner without selecting a code.
    },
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

function goStoreMenu() {
  if (!dining.context.storeId) {
    uni.showToast({ title: '请先扫描门店或桌台二维码', icon: 'none' })
    return
  }

  safeNavigateTo('/pages/menu/menu')
}

async function handleLogout() {
  await auth.logout()
}

function resolveDiningFromLaunch(params: Record<string, unknown>): boolean {
  if (typeof params.scene === 'string' && params.scene !== '') {
    let scene = params.scene
    try {
      scene = decodeURIComponent(scene)
    } catch {
      // Keep the original scene when it is not URL encoded.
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

  // 推迟跳转，避免与首页自身挂载抢同一 webview。
  if (openedFromCode || dining.hasContext) {
    setTimeout(() => goMenu(), 80)
  }
})

onShow(() => {
  // onLoad 已处理未登录跳转；onShow 仅兜底，且登录页上不再二次 reLaunch。
  if (!auth.isLoggedIn) {
    auth.requireLogin(dining.hasContext ? '/pages/menu/menu' : '/pages/index/index')
  }
})
</script>

<template>
  <view class="home-page" :style="safeAreaVars">
    <view class="hero">
      <view class="hero-orbit orbit-one"></view>
      <view class="hero-orbit orbit-two"></view>
      <view class="hero-top">
        <view class="brand">
          <view class="brand-mark">S</view>
          <text class="brand-name">SavorTime</text>
        </view>
        <text class="edition">好食光 · 点餐</text>
      </view>
      <view class="hero-copy">
        <text class="hero-kicker">SAVOR EVERY BITE</text>
        <text class="hero-title">好食光</text>
        <text class="hero-subtitle">品味每一口，吃光每一盘。</text>
        <view class="hero-badges">
          <text class="hero-badge">扫码点餐</text>
          <text class="hero-badge">先下单 · 后出餐</text>
        </view>
      </view>
      <view class="hero-plate" aria-hidden="true">
        <view class="plate-ring"></view>
        <view class="plate-core">
          <text class="plate-char">食</text>
          <text class="plate-note">GOOD FOOD · GOOD TIME</text>
        </view>
      </view>
    </view>

    <view class="home-content">
      <view class="action-card">
        <text class="card-kicker">WELCOME TO TABLE</text>
        <text class="card-title">落座，慢慢吃。</text>
        <text class="card-desc">扫描餐桌上的二维码，选择喜欢的菜品，我们会在后厨为您准备。</text>
        <button class="action-button primary" @click="scanDiningCode">
          <text class="button-icon">⌗</text>
          扫描桌码点餐
        </button>
        <button class="action-button secondary" @click="goOrders">
          查看我的订单
          <text class="button-arrow">→</text>
        </button>
        <text class="manual-link" @click="manualDiningCode">无法扫码？手动输入桌码</text>
      </view>

      <view v-if="dining.hasContext" class="continue-card">
        <view class="continue-copy">
          <text class="continue-label">上次点餐</text>
          <text class="continue-value">{{ continueLabel }}</text>
        </view>
        <button class="continue-button" @click="goMenu">继续点餐</button>
      </view>

      <view v-if="dining.hasContext && dining.context.storeId && !dining.hasTable" class="browse-card">
        <text class="browse-label">没有桌码？也可以先看看菜单</text>
        <text class="browse-link" @click="goStoreMenu">浏览门店菜单 →</text>
      </view>

      <view class="welcome-strip">
        <view class="welcome-item">
          <text class="welcome-number">01</text>
          <text class="welcome-title">扫码入桌</text>
          <text class="welcome-desc">自动识别门店与桌号</text>
        </view>
        <view class="welcome-item">
          <text class="welcome-number">02</text>
          <text class="welcome-title">挑选好味</text>
          <text class="welcome-desc">按分类浏览、加购并备注</text>
        </view>
        <view class="welcome-item">
          <text class="welcome-number">03</text>
          <text class="welcome-title">等待出餐</text>
          <text class="welcome-desc">随时查看订单制作进度</text>
        </view>
      </view>

      <view class="account-line">
        <text class="account-note">
          已登录{{ auth.user?.nickname ? ` · ${auth.user.nickname}` : '' }}
        </text>
        <text class="account-action" @click="handleLogout">退出登录</text>
      </view>

      <view class="home-footer">
        <text class="footer-brand">SavorTime · 好食光</text>
        <text class="footer-note">Savor every bite. Clean every plate.</text>
      </view>
    </view>
  </view>
</template>

<style lang="scss" scoped>
.home-page {
  min-height: 100vh;
  padding-bottom: calc(54rpx + constant(safe-area-inset-bottom));
  padding-bottom: calc(54rpx + env(safe-area-inset-bottom));
  padding-bottom: calc(54rpx + var(--safe-area-bottom, 0px));
  background:
    radial-gradient(circle at 100% 0, rgba(242, 167, 105, 0.14), transparent 38%),
    #fbf5ed;
  box-sizing: border-box;
}

.hero {
  position: relative;
  min-height: 520rpx;
  padding: 38rpx 36rpx 60rpx;
  overflow: hidden;
  border-radius: 0 0 52rpx 52rpx;
  color: #fff8ef;
  background:
    radial-gradient(circle at 82% 95%, rgba(255, 181, 112, 0.55), transparent 36%),
    linear-gradient(145deg, #352418 0%, #5b3020 48%, #aa4c27 100%);
  box-sizing: border-box;
}

.hero-top {
  position: relative;
  z-index: 2;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.brand {
  display: flex;
  align-items: center;
  gap: 14rpx;
}

.brand-mark {
  display: flex;
  width: 52rpx;
  height: 52rpx;
  align-items: center;
  justify-content: center;
  border-radius: 16rpx 16rpx 16rpx 4rpx;
  color: #4f2a18;
  background: linear-gradient(145deg, #ffd09a, #ff9f59);
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 38rpx;
  font-weight: 700;
}

.brand-name {
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 33rpx;
  font-weight: 700;
  letter-spacing: 2rpx;
}

.edition {
  color: rgba(255, 241, 224, 0.6);
  font-size: 20rpx;
  letter-spacing: 3rpx;
}

.hero-copy {
  position: relative;
  z-index: 2;
  display: flex;
  width: 72%;
  margin-top: 76rpx;
  flex-direction: column;
  align-items: flex-start;
}

.hero-kicker {
  color: #ffc38e;
  font-size: 19rpx;
  font-weight: 700;
  letter-spacing: 4rpx;
}

.hero-title {
  margin-top: 10rpx;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 94rpx;
  font-weight: 700;
  line-height: 1.24;
  letter-spacing: 4rpx;
}

.hero-subtitle {
  margin-top: 8rpx;
  color: #f6dac5;
  font-size: 27rpx;
  line-height: 1.7;
  letter-spacing: 2rpx;
}

.hero-badges {
  display: flex;
  gap: 12rpx;
  margin-top: 26rpx;
}

.hero-badge {
  padding: 8rpx 18rpx;
  border: 1rpx solid rgba(255, 236, 216, 0.26);
  border-radius: 999rpx;
  color: #ffe5cf;
  background: rgba(255, 255, 255, 0.07);
  font-size: 21rpx;
}

.hero-plate {
  position: absolute;
  right: -76rpx;
  bottom: -92rpx;
  width: 330rpx;
  height: 330rpx;
  border: 1rpx solid rgba(255, 234, 212, 0.28);
  border-radius: 50%;
  transform: rotate(-10deg);
}

.plate-ring {
  position: absolute;
  inset: 26rpx;
  border: 1rpx dashed rgba(255, 234, 212, 0.34);
  border-radius: 50%;
}

.plate-core {
  position: absolute;
  inset: 70rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-direction: column;
  border-radius: 50%;
  color: #5d2b16;
  background: linear-gradient(145deg, #ffd198, #f29959);
  box-shadow: 0 18rpx 55rpx rgba(36, 15, 7, 0.28);
}

.plate-char {
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 72rpx;
  font-weight: 700;
  line-height: 1.15;
}

.plate-note {
  margin-top: 3rpx;
  font-family: Georgia, serif;
  font-size: 11rpx;
  font-weight: 700;
  letter-spacing: 1rpx;
  white-space: nowrap;
}

.hero-orbit {
  position: absolute;
  border-radius: 50%;
  pointer-events: none;
}

.orbit-one {
  top: -110rpx;
  right: -80rpx;
  width: 260rpx;
  height: 260rpx;
  border: 1rpx solid rgba(255, 207, 163, 0.18);
}

.orbit-two {
  top: -45rpx;
  right: -15rpx;
  width: 130rpx;
  height: 130rpx;
  background: rgba(255, 183, 117, 0.11);
}

.home-content {
  position: relative;
  z-index: 3;
  margin-top: -34rpx;
  padding: 0 28rpx;
}

.action-card {
  display: flex;
  flex-direction: column;
  padding: 38rpx 34rpx 32rpx;
  border: 1rpx solid #ecdfd2;
  border-radius: 30rpx;
  background: rgba(255, 253, 249, 0.98);
  box-shadow: 0 20rpx 56rpx -38rpx rgba(91, 54, 30, 0.48);
}

.card-kicker {
  color: #b5704d;
  font-size: 18rpx;
  font-weight: 700;
  letter-spacing: 3rpx;
}

.card-title {
  margin-top: 9rpx;
  color: #36251c;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 48rpx;
  font-weight: 700;
  line-height: 1.4;
}

.card-desc {
  margin: 12rpx 0 28rpx;
  color: #817064;
  font-size: 26rpx;
  line-height: 1.8;
}

.action-button {
  display: flex;
  height: 94rpx;
  align-items: center;
  justify-content: center;
  gap: 12rpx;
  margin: 0;
  padding: 0 24rpx;
  border-radius: 22rpx;
  font-size: 30rpx;
  font-weight: 600;
  line-height: 1;
}

.action-button::after {
  border: 0;
}

.action-button.primary {
  color: #fffaf4;
  background: linear-gradient(135deg, #d76a38, #b44e22);
  box-shadow: 0 12rpx 26rpx rgba(177, 77, 32, 0.22);
}

.action-button.secondary {
  margin-top: 16rpx;
  border: 1rpx solid #e5d5c2;
  color: #6e4d37;
  background: #fff9f1;
}

.button-icon {
  font-size: 36rpx;
  font-weight: 400;
}

.button-arrow {
  margin-left: auto;
  color: #b79e89;
  font-size: 28rpx;
}

.manual-link {
  align-self: center;
  margin-top: 23rpx;
  color: #b18a70;
  font-size: 23rpx;
  text-decoration: underline;
}

.continue-card {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20rpx;
  margin-top: 22rpx;
  padding: 25rpx 28rpx;
  border: 1rpx solid #ead7c0;
  border-radius: 24rpx;
  background: #fff6ea;
}

.continue-copy {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 4rpx;
}

.continue-label {
  color: #b18a70;
  font-size: 20rpx;
  letter-spacing: 2rpx;
}

.continue-value {
  overflow: hidden;
  color: #5d3b27;
  font-size: 27rpx;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.continue-button {
  flex: 0 0 auto;
  margin: 0;
  padding: 14rpx 24rpx;
  border-radius: 999rpx;
  color: #96502e;
  background: #ffe5ce;
  font-size: 24rpx;
  font-weight: 600;
  line-height: 1.4;
}

.continue-button::after {
  border: 0;
}

.browse-card {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16rpx;
  margin-top: 18rpx;
  padding: 18rpx 10rpx 4rpx;
  color: #9a806b;
  font-size: 23rpx;
}

.browse-link {
  color: #b0562f;
  white-space: nowrap;
}

.welcome-strip {
  display: flex;
  gap: 12rpx;
  margin-top: 32rpx;
}

.welcome-item {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  padding: 22rpx 17rpx;
  border: 1rpx solid #eee2d5;
  border-radius: 20rpx;
  background: rgba(255, 253, 249, 0.65);
}

.welcome-number {
  color: #c18b67;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 23rpx;
  font-style: italic;
}

.welcome-title {
  margin-top: 8rpx;
  color: #5c4537;
  font-size: 24rpx;
  font-weight: 600;
}

.welcome-desc {
  margin-top: 5rpx;
  color: #a08e7e;
  font-size: 19rpx;
  line-height: 1.6;
}

.account-line {
  display: flex;
  margin-top: 22rpx;
  align-items: center;
  justify-content: center;
  flex-direction: column;
  gap: 14rpx;
  text-align: center;
}

.account-note {
  color: #aa9381;
  font-size: 22rpx;
}

.account-action {
  color: #b0562f;
  font-size: 22rpx;
  text-decoration: underline;
}

.home-footer {
  display: flex;
  align-items: center;
  flex-direction: column;
  gap: 6rpx;
  padding: 48rpx 0 16rpx;
}

.footer-brand {
  color: #9c7c65;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 24rpx;
  font-weight: 700;
  letter-spacing: 2rpx;
}

.footer-note {
  color: #baa898;
  font-size: 20rpx;
  letter-spacing: 1rpx;
}
</style>
