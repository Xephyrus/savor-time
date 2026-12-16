import type { CustomerUser } from '@/types/customer'

export const ACCESS_TOKEN_KEY = 'savor_access_token'
export const REFRESH_TOKEN_KEY = 'savor_refresh_token'
export const CUSTOMER_USER_KEY = 'savor_customer_user'

function storageText(key: string): string {
  const value = uni.getStorageSync(key) as unknown
  return typeof value === 'string' ? value : ''
}

export function getAccessToken(): string {
  return storageText(ACCESS_TOKEN_KEY)
}

export function getRefreshToken(): string {
  return storageText(REFRESH_TOKEN_KEY)
}

export function getStoredUser(): CustomerUser | null {
  const raw = storageText(CUSTOMER_USER_KEY)

  if (!raw) {
    return null
  }

  try {
    return JSON.parse(raw) as CustomerUser
  } catch {
    return null
  }
}

export function saveTokens(tokens: {
  access_token: string
  refresh_token: string
}): void {
  uni.setStorageSync(ACCESS_TOKEN_KEY, tokens.access_token)
  uni.setStorageSync(REFRESH_TOKEN_KEY, tokens.refresh_token)
}

export function saveAuthSession(session: {
  access_token: string
  refresh_token: string
  user: CustomerUser
}): void {
  saveTokens(session)
  uni.setStorageSync(CUSTOMER_USER_KEY, JSON.stringify(session.user))
}

export function clearAuthStorage(): void {
  uni.removeStorageSync(ACCESS_TOKEN_KEY)
  uni.removeStorageSync(REFRESH_TOKEN_KEY)
  uni.removeStorageSync(CUSTOMER_USER_KEY)
}
