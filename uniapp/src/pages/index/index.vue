<script setup lang="ts">
import { storeToRefs } from 'pinia'
import { useAppStore } from '@/stores/app'

const appStore = useAppStore()
const { apiStatus, apiMessage } = storeToRefs(appStore)

const stack = ['Vue 3', 'TypeScript', 'Pinia', 'Wot Design']

const nextSteps = [
  ['01', '菜单与桌台', '先打通扫码识别门店与桌号'],
  ['02', '购物车与下单', '把选菜、加购、确认串成完整链路'],
  ['03', '支付与出餐', '再做回调、打印与订单状态流转'],
]
</script>

<template>
  <view class="page">
    <view class="hero">
      <view class="hero-orbit orbit-one"></view>
      <view class="hero-orbit orbit-two"></view>
      <view class="hero-top">
        <view class="brand">
          <view class="brand-mark">S</view>
          <text class="brand-name">SavorTime</text>
        </view>
        <text class="edition">FOUNDATION · 01</text>
      </view>

      <view class="hero-copy">
        <text class="kicker">SAVOR EVERY BITE</text>
        <text class="hero-title">好食光</text>
        <text class="hero-subtitle">品味每一口，吃光每一盘。</text>
        <view class="hero-badges">
          <text class="hero-badge">点餐小程序</text>
          <text class="hero-badge">工程骨架</text>
        </view>
      </view>

      <view class="dish" aria-hidden="true">
        <view class="dish-ring"></view>
        <view class="dish-core">
          <text class="dish-char">食</text>
          <text class="dish-note">GOOD FOOD · GOOD TIME</text>
        </view>
      </view>
    </view>

    <view class="content">
      <view class="panel intro-panel">
        <text class="panel-kicker">READY TO GROW</text>
        <text class="panel-title">项目骨架已就绪</text>
        <text class="panel-desc">
          顾客端工程已初始化。菜单、购物车、下单与支付暂未实现，将在核心闭环阶段逐一接入。
        </text>
        <view class="stack-list">
          <text v-for="item in stack" :key="item" class="stack-item">{{ item }}</text>
        </view>
      </view>

      <view class="panel check-panel">
        <view class="check-heading">
          <view>
            <text class="panel-kicker">API CONNECTION</text>
            <text class="check-title">后端联通性</text>
          </view>
          <text class="endpoint">GET /api/health</text>
        </view>
        <view class="status-line">
          <view class="status-dot" :class="`is-${apiStatus}`"></view>
          <text class="status-text">{{ apiMessage }}</text>
        </view>
        <wd-button
          type="primary"
          block
          :loading="apiStatus === 'checking'"
          @click="appStore.checkApi()"
        >
          检查后端连接
        </wd-button>
      </view>

      <view class="next-section">
        <view class="section-heading">
          <view>
            <text class="panel-kicker">WHAT COMES NEXT</text>
            <text class="section-title">接下来的核心闭环</text>
          </view>
          <text class="section-count">03 STEPS</text>
        </view>
        <view class="step-list">
          <view v-for="([number, title, desc], index) in nextSteps" :key="number" class="step-row">
            <text class="step-number">{{ number }}</text>
            <view class="step-copy">
              <text class="step-title">{{ title }}</text>
              <text class="step-desc">{{ desc }}</text>
            </view>
            <text class="step-mark">{{ index === 0 ? '→' : '·' }}</text>
          </view>
        </view>
      </view>

      <view class="footer">
        <text class="footer-brand">SavorTime · 好食光</text>
        <text class="footer-note">Savor every bite. Clean every plate.</text>
      </view>
    </view>
  </view>
</template>

<style lang="scss" scoped>
.page {
  min-height: 100vh;
  padding-bottom: calc(48rpx + env(safe-area-inset-bottom));
  background:
    radial-gradient(circle at 100% 0, rgba(242, 167, 105, 0.13), transparent 38%),
    #fbf5ed;
}

.hero {
  position: relative;
  min-height: 490rpx;
  padding: 38rpx 36rpx 54rpx;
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
  font-size: 34rpx;
  font-weight: 700;
  letter-spacing: 2rpx;
}

.edition {
  color: rgba(255, 241, 224, 0.56);
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 18rpx;
  letter-spacing: 2rpx;
}

.hero-copy {
  position: relative;
  z-index: 2;
  display: flex;
  width: 68%;
  margin-top: 78rpx;
  flex-direction: column;
  align-items: flex-start;
}

.kicker,
.panel-kicker {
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
  margin-top: 28rpx;
}

.hero-badge {
  padding: 8rpx 18rpx;
  border: 1rpx solid rgba(255, 236, 216, 0.26);
  border-radius: 999rpx;
  color: #ffe5cf;
  background: rgba(255, 255, 255, 0.07);
  font-size: 21rpx;
}

.dish {
  position: absolute;
  right: -72rpx;
  bottom: -84rpx;
  width: 330rpx;
  height: 330rpx;
  border: 1rpx solid rgba(255, 234, 212, 0.28);
  border-radius: 50%;
  transform: rotate(-10deg);
}

.dish-ring {
  position: absolute;
  inset: 26rpx;
  border: 1rpx dashed rgba(255, 234, 212, 0.34);
  border-radius: 50%;
}

.dish-core {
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

.dish-char {
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 72rpx;
  font-weight: 700;
  line-height: 1.15;
}

.dish-note {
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

.content {
  position: relative;
  z-index: 3;
  margin-top: -30rpx;
  padding: 0 28rpx;
}

.panel {
  padding: 34rpx 32rpx;
  border: 1rpx solid #ecdfd2;
  border-radius: 28rpx;
  background: rgba(255, 253, 249, 0.97);
  box-shadow: 0 18rpx 50rpx -38rpx rgba(91, 54, 30, 0.45);
}

.panel + .panel {
  margin-top: 22rpx;
}

.panel-kicker {
  display: block;
  color: #b5704d;
  font-size: 18rpx;
  letter-spacing: 3rpx;
}

.panel-title {
  display: block;
  margin-top: 9rpx;
  color: #36251c;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 44rpx;
  font-weight: 700;
  line-height: 1.4;
}

.panel-desc {
  display: block;
  margin-top: 12rpx;
  color: #817064;
  font-size: 26rpx;
  line-height: 1.85;
}

.stack-list {
  display: flex;
  flex-wrap: wrap;
  gap: 12rpx;
  margin-top: 26rpx;
}

.stack-item {
  padding: 8rpx 18rpx;
  border-radius: 10rpx;
  color: #9f532f;
  background: #fff2e6;
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 21rpx;
  line-height: 1.5;
}

.check-panel {
  background: #fff9f2;
  border-color: #f0d6c2;
}

.check-heading,
.section-heading {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 20rpx;
}

.check-title,
.section-title {
  display: block;
  margin-top: 5rpx;
  color: #36251c;
  font-family: 'Songti SC', 'Noto Serif SC', STSong, serif;
  font-size: 38rpx;
  font-weight: 700;
  line-height: 1.45;
}

.endpoint {
  color: #b28266;
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 19rpx;
  white-space: nowrap;
}

.status-line {
  display: flex;
  align-items: center;
  gap: 14rpx;
  margin: 24rpx 0 26rpx;
}

.status-dot {
  flex: 0 0 auto;
  width: 14rpx;
  height: 14rpx;
  border-radius: 50%;
  background: #b9a99b;
}

.status-dot.is-checking {
  background: #dc953f;
}

.status-dot.is-online {
  background: #4f946b;
  box-shadow: 0 0 0 7rpx rgba(79, 148, 107, 0.14);
}

.status-dot.is-offline {
  background: #c1543a;
  box-shadow: 0 0 0 7rpx rgba(193, 84, 58, 0.12);
}

.status-text {
  color: #786457;
  font-size: 25rpx;
  line-height: 1.65;
}

.next-section {
  margin-top: 42rpx;
  padding: 0 8rpx;
}

.section-count {
  color: #ad9480;
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 18rpx;
  letter-spacing: 2rpx;
  white-space: nowrap;
}

.step-list {
  margin-top: 20rpx;
  padding: 4rpx 28rpx;
  border: 1rpx solid #ecdfd2;
  border-radius: 26rpx;
  background: rgba(255, 253, 249, 0.86);
}

.step-row {
  display: flex;
  align-items: center;
  gap: 22rpx;
  min-height: 124rpx;
  border-bottom: 1rpx solid #f0e5da;
}

.step-row:last-child {
  border-bottom: 0;
}

.step-number {
  flex: 0 0 auto;
  color: #b36d49;
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 32rpx;
  font-style: italic;
}

.step-copy {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 5rpx;
}

.step-title {
  color: #443327;
  font-size: 29rpx;
  font-weight: 600;
  line-height: 1.5;
}

.step-desc {
  color: #958477;
  font-size: 23rpx;
  line-height: 1.55;
}

.step-mark {
  flex: 0 0 auto;
  color: #bda896;
  font-size: 28rpx;
}

.footer {
  display: flex;
  align-items: center;
  flex-direction: column;
  gap: 6rpx;
  padding: 52rpx 0 18rpx;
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
