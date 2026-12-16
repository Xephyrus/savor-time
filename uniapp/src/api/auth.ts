import { request } from './request'
import type { AuthSession, CustomerUser } from '@/types/customer'

export function wechatLogin(
  code: string,
  nickname?: string,
  avatarUrl?: string,
) {
  return request<AuthSession>({
    url: '/auth/wechat',
    method: 'POST',
    data: {
      code,
      ...(nickname ? { nickname } : {}),
      ...(avatarUrl ? { avatar_url: avatarUrl } : {}),
    },
  })
}

export function logoutCustomer(refreshToken?: string) {
  return request<null>({
    url: '/auth/logout',
    method: 'POST',
    data: refreshToken ? { refresh_token: refreshToken } : {},
  })
}

export function fetchCurrentCustomer() {
  return request<{ user: CustomerUser }>({ url: '/auth/me' })
}
