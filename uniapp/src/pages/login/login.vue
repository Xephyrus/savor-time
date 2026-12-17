<script setup lang="ts">
import { ref } from 'vue'
import { onLoad } from '@dcloudio/uni-app'
import { ApiRequestError } from '@/api/request'
import { useSafeArea } from '@/composables/useSafeArea'
import { useAuthStore } from '@/stores/auth'
import { isCurrentRoute, isTabPage, safeReLaunch } from '@/utils/navigate'

const auth = useAuthStore()
const { cssVars: safeAreaVars } = useSafeArea()
const nickname = ref('')
const avatarUrl = ref('')
const submitting = ref(false)
const redirect = ref('/pages/index/index')
const ready = ref(false)

onLoad((options) => {
  const raw = typeof options?.redirect === 'string' ? options.redirect : ''

  if (raw) {
    try {
      redirect.value = decodeURIComponent(raw)
    } catch {
      redirect.value = raw
    }
  }

  if (!redirect.value.startsWith('/pages/')) {
    redirect.value = '/pages/index/index'
  }

  if (auth.isLoggedIn) {
    leaveAfterLogin()
    return
  }

  ready.value = true
})

function onChooseAvatar(event: unknown) {
  const detail = (event as { detail?: { avatarUrl?: string } }).detail
  const next = detail?.avatarUrl

  if (next) {
    avatarUrl.value = next
  }
}

function onNicknameInput(event: unknown) {
  const detail = (event as { detail?: { value?: string } }).detail
  nickname.value = detail?.value || ''
}

function onNicknameBlur(event: unknown) {
  const detail = (event as { detail?: { value?: string } }).detail
  const next = detail?.value?.trim()

  if (next) {
    nickname.value = next
  }
}

function leaveAfterLogin() {
  const target = redirect.value.startsWith('/pages/')
    ? redirect.value
    : '/pages/index/index'

  if (isCurrentRoute(target.split('?')[0])) {
    return
  }

  const path = target.split('?')[0]

  if (isTabPage(path)) {
    uni.switchTab({
      url: path,
      fail: () => {
        uni.reLaunch({ url: path })
      },
    })
    return
  }

  uni.reLaunch({
    url: target,
    fail: () => {
      safeReLaunch(target, 120)
    },
  })
}

async function submitLogin() {
  if (submitting.value || auth.loggingIn) {
    return
  }

  submitting.value = true

  try {
    await auth.loginWithWechat({
      nickname: nickname.value.trim() || undefined,
      avatarUrl: avatarUrl.value || undefined,
    })
    uni.showToast({ title: '登录成功', icon: 'success' })
    // 等 toast 短暂展示后再跳转，避免与路由竞态
    setTimeout(() => leaveAfterLogin(), 500)
  } catch (error) {
    const message = error instanceof ApiRequestError
      ? error.message
      : '微信授权登录失败，请重试'
    console.error('[login]', error)
    uni.showToast({ title: message, icon: 'none', duration: 3000 })
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <view class="login-page" :style="safeAreaVars">
    <view v-if="!ready" class="boot-panel">
      <text class="boot-text">正在进入…</text>
    </view>

    <template v-else>
      <view class="hero">
        <view class="brand">
          <view class="brand-mark">S</view>
          <text class="brand-name">SavorTime</text>
        </view>
        <text class="hero-title">欢迎来到好食光</text>
        <text class="hero-desc">首次使用请先完成微信授权，我们将为你创建点餐账号，之后可直接扫码点餐。</text>
      </view>

      <view class="card">
        <button class="avatar-button" open-type="chooseAvatar" @chooseavatar="onChooseAvatar">
          <image
            v-if="avatarUrl"
            class="avatar-image"
            :src="avatarUrl"
            mode="aspectFill"
          />
          <view v-else class="avatar-placeholder">
            <text class="avatar-plus">+</text>
            <text class="avatar-hint">选择头像</text>
          </view>
        </button>

        <view class="field">
          <text class="field-label">昵称</text>
          <input
            class="field-input"
            type="nickname"
            maxlength="32"
            placeholder="点击填写微信昵称（可选）"
            :value="nickname"
            @blur="onNicknameBlur"
            @input="onNicknameInput"
          />
        </view>

        <button
          class="login-button"
          :loading="submitting || auth.loggingIn"
          :disabled="submitting || auth.loggingIn"
          @click="submitLogin"
        >
          微信授权并进入
        </button>

        <text class="privacy-note">授权仅用于注册本店点餐账号，同步购物车与订单，不会公开你的微信资料。</text>
      </view>
    </template>
  </view>
</template>

<style lang="scss" scoped>
.login-page {
  min-height: 100vh;
  padding: 28rpx 28rpx 48rpx;
  padding-bottom: calc(48rpx + constant(safe-area-inset-bottom));
  padding-bottom: calc(48rpx + env(safe-area-inset-bottom));
  padding-bottom: calc(48rpx + var(--safe-area-bottom, 0px));
  background: #f5f5f5;
  box-sizing: border-box;
}

.boot-panel {
  display: flex;
  min-height: 60vh;
  align-items: center;
  justify-content: center;
}

.boot-text {
  color: #8c8c8c;
  font-size: 26rpx;
}

.hero {
  padding: 28rpx 12rpx 36rpx;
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
  color: #ffffff;
  background: linear-gradient(145deg, #e60012, #ff4d4f);
  font-size: 38rpx;
  font-weight: 700;
}

.brand-name {
  color: #1a1a1a;
  font-size: 30rpx;
  font-weight: 700;
  letter-spacing: 2rpx;
}

.hero-title {
  display: block;
  margin-top: 36rpx;
  color: #1a1a1a;
  font-size: 56rpx;
  font-weight: 700;
  line-height: 1.3;
}

.hero-desc {
  display: block;
  margin-top: 14rpx;
  color: #8c8c8c;
  font-size: 26rpx;
  line-height: 1.7;
}

.card {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 42rpx 34rpx 36rpx;
  border: 1rpx solid #eeeeee;
  border-radius: 30rpx;
  background: #ffffff;
  box-shadow: 0 8rpx 24rpx rgba(0, 0, 0, 0.04);
}

.avatar-button {
  width: 168rpx;
  height: 168rpx;
  margin: 0;
  padding: 0;
  overflow: hidden;
  border-radius: 50%;
  background: #fff5f5;
  line-height: 1;
}

.avatar-button::after {
  border: 0;
}

.avatar-image {
  width: 168rpx;
  height: 168rpx;
}

.avatar-placeholder {
  display: flex;
  height: 100%;
  align-items: center;
  justify-content: center;
  flex-direction: column;
  gap: 6rpx;
  color: #e60012;
}

.avatar-plus {
  font-size: 44rpx;
  line-height: 1;
}

.avatar-hint {
  font-size: 22rpx;
}

.field {
  display: flex;
  width: 100%;
  align-items: center;
  gap: 18rpx;
  margin-top: 36rpx;
  padding: 0 22rpx;
  border: 1rpx solid #eeeeee;
  border-radius: 20rpx;
  background: #f5f5f5;
  box-sizing: border-box;
}

.field-label {
  flex: 0 0 auto;
  color: #8c8c8c;
  font-size: 26rpx;
}

.field-input {
  flex: 1;
  height: 92rpx;
  color: #1a1a1a;
  font-size: 28rpx;
}

.login-button {
  width: 100%;
  height: 96rpx;
  margin: 28rpx 0 0;
  border-radius: 48rpx;
  color: #fff;
  background: #e60012;
  font-size: 30rpx;
  font-weight: 700;
  line-height: 96rpx;
  box-shadow: 0 12rpx 26rpx rgba(230, 0, 18, 0.22);
}

.login-button::after {
  border: 0;
}

.login-button[disabled] {
  opacity: 0.72;
}

.privacy-note {
  margin-top: 22rpx;
  color: #8c8c8c;
  font-size: 22rpx;
  line-height: 1.6;
  text-align: center;
}
</style>
