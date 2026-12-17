import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { logoutCustomer, wechatLogin } from '@/api/auth'
import { ApiRequestError } from '@/api/request'
import type { CustomerUser } from '@/types/customer'
import { isCurrentRoute, safeReLaunch } from '@/utils/navigate'
import {
  clearAuthStorage,
  getAccessToken,
  getRefreshToken,
  getStoredUser,
  saveAuthSession,
} from '@/utils/session'

export type WechatLoginProfile = {
  nickname?: string
  avatarUrl?: string
}

function isPublicAvatarUrl(value: string | undefined): value is string {
  return !!value && /^https?:\/\//i.test(value)
}

function buildLoginUrl(redirect?: string) {
  const target = redirect && redirect.startsWith('/pages/')
    ? redirect
    : '/pages/index/index'

  return `/pages/login/login?redirect=${encodeURIComponent(target)}`
}

export const useAuthStore = defineStore('auth', () => {
  const token = ref(getAccessToken())
  const user = ref<CustomerUser | null>(getStoredUser())
  const loggingIn = ref(false)

  const isLoggedIn = computed(() => token.value !== '')

  uni.$on('savor:auth-cleared', () => {
    token.value = ''
    user.value = null
  })

  async function loginWithWechat(profile: WechatLoginProfile = {}) {
    if (loggingIn.value) {
      throw new ApiRequestError('登录进行中，请稍候', 40120)
    }

    loggingIn.value = true

    try {
      const loginResult = await new Promise<{ code?: string }>((resolve, reject) => {
        uni.login({
          provider: 'weixin',
          success: resolve,
          fail: reject,
        })
      })

      if (!loginResult.code) {
        throw new ApiRequestError('未获取到微信登录凭证', 40120)
      }

      const session = await wechatLogin(
        loginResult.code,
        profile.nickname?.trim() || undefined,
        isPublicAvatarUrl(profile.avatarUrl) ? profile.avatarUrl : undefined,
      )
      saveAuthSession(session)
      token.value = session.access_token
      user.value = session.user

      return session
    } finally {
      loggingIn.value = false
    }
  }

  /** 未登录时强制进入授权页（延迟 reLaunch，避免启动期路由竞态）。 */
  function requireLogin(redirect = '/pages/index/index'): boolean {
    if (isLoggedIn.value) {
      return true
    }

    // 已在登录页时不要再次 reLaunch，否则会触发 routeDone webviewId 错误。
    if (isCurrentRoute('/pages/login/login')) {
      return false
    }

    safeReLaunch(buildLoginUrl(redirect))
    return false
  }

  function openLoginPage(redirect?: string) {
    requireLogin(redirect)
  }

  /** 业务页兜底：不再静默登录，未登录则跳转授权页。 */
  async function ensureLogin(redirect = '/pages/index/index'): Promise<boolean> {
    return requireLogin(redirect)
  }

  async function logout() {
    try {
      if (token.value) {
        await logoutCustomer(getRefreshToken() || undefined)
      }
    } catch {
      // Local logout must work even when the network is unavailable.
    } finally {
      clearAuthStorage()
      token.value = ''
      user.value = null
      safeReLaunch('/pages/login/login')
    }
  }

  function clearLocalSession() {
    clearAuthStorage()
    token.value = ''
    user.value = null
  }

  return {
    token,
    user,
    loggingIn,
    isLoggedIn,
    loginWithWechat,
    requireLogin,
    openLoginPage,
    ensureLogin,
    logout,
    clearLocalSession,
  }
})
