import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import {
  fetchAdminMe,
  loginAdmin,
  logoutAdmin,
} from '@/api/admin'
import {
  ADMIN_REFRESH_KEY,
  ADMIN_STORE_KEY,
  ADMIN_TOKEN_KEY,
} from '@/api/http'
import type { AdminUser, Membership } from '@/types/admin'

export const useAuthStore = defineStore('auth', () => {
  const token = ref(localStorage.getItem(ADMIN_TOKEN_KEY) || '')
  const refreshToken = ref(localStorage.getItem(ADMIN_REFRESH_KEY) || '')
  const user = ref<AdminUser | null>(null)
  const memberships = ref<Membership[]>([])
  const currentStoreId = ref<number | null>(
    Number(localStorage.getItem(ADMIN_STORE_KEY)) || null,
  )
  const loaded = ref(false)

  const isAuthenticated = computed(() => token.value !== '')
  const currentMembership = computed(
    () =>
      memberships.value.find((item) => item.store_id === currentStoreId.value) ??
      memberships.value[0] ??
      null,
  )
  const permissions = computed(() => currentMembership.value?.permissions ?? [])
  const currentStoreName = computed(() => currentMembership.value?.store_name ?? '')

  function can(permission: string): boolean {
    return permissions.value.includes(permission)
  }

  function firstAllowedPath(): string {
    const candidates: Array<[string, string]> = [
      ['reports.view', '/dashboard'],
      ['orders.view', '/orders'],
      ['tables.manage', '/tables'],
      ['menu.manage', '/menu'],
    ]
    const first = candidates.find(([permission]) => can(permission))

    return first ? first[1] : '/login'
  }

  function setStore(storeId: number) {
    currentStoreId.value = storeId
    localStorage.setItem(ADMIN_STORE_KEY, String(storeId))
  }

  function applySession(
    nextToken: string,
    nextRefreshToken: string,
    nextUser: AdminUser,
    nextMemberships: Membership[],
  ) {
    token.value = nextToken
    refreshToken.value = nextRefreshToken
    user.value = nextUser
    memberships.value = nextMemberships
    localStorage.setItem(ADMIN_TOKEN_KEY, nextToken)
    localStorage.setItem(ADMIN_REFRESH_KEY, nextRefreshToken)

    const selected = nextMemberships.find((item) => item.store_id === currentStoreId.value)
      ?? (nextMemberships.length === 1 ? nextMemberships[0] : undefined)
    if (selected) {
      setStore(selected.store_id)
    } else if (nextMemberships[0]) {
      setStore(nextMemberships[0].store_id)
    } else {
      currentStoreId.value = null
      localStorage.removeItem(ADMIN_STORE_KEY)
    }
  }

  function clearSession() {
    token.value = ''
    refreshToken.value = ''
    user.value = null
    memberships.value = []
    currentStoreId.value = null
    loaded.value = false
    localStorage.removeItem(ADMIN_TOKEN_KEY)
    localStorage.removeItem(ADMIN_REFRESH_KEY)
    localStorage.removeItem(ADMIN_STORE_KEY)
  }

  async function login(email: string, password: string) {
    const result = await loginAdmin({ email, password })
    applySession(
      result.access_token,
      result.refresh_token,
      result.user,
      result.memberships,
    )
    loaded.value = true
  }

  async function fetchMe() {
    if (!token.value) {
      return
    }

    try {
      const result = await fetchAdminMe()
      user.value = result.user
      memberships.value = result.memberships

      if (!memberships.value.some((item) => item.store_id === currentStoreId.value)) {
        const firstStore = memberships.value[0]
        if (firstStore) {
          setStore(firstStore.store_id)
        }
      }

      loaded.value = true
    } catch (error) {
      clearSession()
      throw error
    }
  }

  async function logout() {
    try {
      if (token.value) {
        await logoutAdmin(refreshToken.value || undefined)
      }
    } catch {
      // Clear local credentials even when the network request fails.
    } finally {
      clearSession()
    }
  }

  return {
    token,
    user,
    memberships,
    currentStoreId,
    loaded,
    isAuthenticated,
    currentMembership,
    permissions,
    currentStoreName,
    can,
    firstAllowedPath,
    setStore,
    clearSession,
    login,
    fetchMe,
    logout,
  }
})
