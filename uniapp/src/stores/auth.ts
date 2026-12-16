import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { logoutCustomer, wechatLogin } from '@/api/auth'
import { ApiRequestError } from '@/api/request'
import type { CustomerUser } from '@/types/customer'
import {
  clearAuthStorage,
  getAccessToken,
  getRefreshToken,
  getStoredUser,
  saveAuthSession,
} from '@/utils/session'

export const useAuthStore = defineStore('auth', () => {
  const token = ref(getAccessToken())
  const user = ref<CustomerUser | null>(getStoredUser())
  const loggingIn = ref(false)

  const isLoggedIn = computed(() => token.value !== '')

  uni.$on('savor:auth-cleared', () => {
    token.value = ''
    user.value = null
  })

  async function loginWithWechat() {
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

    const session = await wechatLogin(loginResult.code)
    saveAuthSession(session)
    token.value = session.access_token
    user.value = session.user

    return session
  }

  async function ensureLogin(): Promise<boolean> {
    if (isLoggedIn.value) {
      return true
    }

    if (loggingIn.value) {
      return false
    }

    loggingIn.value = true

    try {
      await loginWithWechat()
      return true
    } catch (error) {
      if (error instanceof ApiRequestError) {
        uni.showToast({ title: error.message, icon: 'none' })
      } else {
        uni.showToast({ title: '微信登录未完成，请在小程序中重试', icon: 'none' })
      }

      return false
    } finally {
      loggingIn.value = false
    }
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
    ensureLogin,
    logout,
    clearLocalSession,
  }
})
