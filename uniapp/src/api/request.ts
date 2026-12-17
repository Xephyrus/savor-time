import type { ApiEnvelope } from '@/types/api'
import {
  clearAuthStorage,
  getAccessToken,
  getRefreshToken,
  saveTokens,
} from '@/utils/session'

export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'DELETE'

export type QueryValue = string | number | boolean | null | undefined

export interface RequestOptions {
  url: string
  method?: HttpMethod
  data?: Record<string, unknown> | string | ArrayBuffer
  query?: Record<string, QueryValue>
  retried?: boolean
}

export class ApiRequestError extends Error {
  readonly code: number
  readonly traceId: string

  constructor(message: string, code: number, traceId = '') {
    super(message)
    this.name = 'ApiRequestError'
    this.code = code
    this.traceId = traceId
  }
}

const baseUrl = (
  import.meta.env.VITE_API_BASE_URL || 'http://127.0.0.1:8000/api'
).replace(/\/$/, '')

export function request<T>(options: RequestOptions): Promise<T> {
  return send<T>(options).catch(async (error: unknown) => {
    if (
      error instanceof ApiRequestError &&
      error.code === 40100 &&
      !options.retried
    ) {
      const refreshed = await refreshAccessToken()

      if (refreshed) {
        return request<T>({ ...options, retried: true })
      }

      clearAuthStorage()
      uni.$emit('savor:auth-cleared')
    }

    throw error
  })
}

function send<T>(options: RequestOptions): Promise<T> {
  return new Promise((resolve, reject) => {
    const token = getAccessToken()
    const query = buildQuery(options.query)

    uni.request({
      url: `${baseUrl}${options.url}${query}`,
      method: options.method ?? 'GET',
      data: options.data,
      timeout: 10_000,
      header: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      success: (response) => {
        const envelope = parseEnvelope<T>(response.data)

        if (
          response.statusCode >= 200 &&
          response.statusCode < 300 &&
          envelope?.code === 0
        ) {
          resolve(envelope.data as T)
          return
        }

        reject(
          new ApiRequestError(
            envelope?.message || '服务暂时不可用，请稍后重试',
            envelope?.code ?? response.statusCode,
            envelope?.traceId ?? '',
          ),
        )
      },
      fail: (error) => {
        const detail = typeof error?.errMsg === 'string' ? error.errMsg : ''
        const hint = detail.includes('timeout')
          ? '请求超时，请确认手机与电脑同一 Wi‑Fi，且 API 已用 0.0.0.0:8000 启动'
          : '网络请求失败。若开了 Clash 等代理，请对 192.168.1.5 / localhost 设直连，或暂时关闭系统代理'

        console.error('[api]', baseUrl + options.url, detail || error)
        reject(new ApiRequestError(hint, -1))
      },
    })
  })
}

function parseEnvelope<T>(raw: unknown): ApiEnvelope<T> | null {
  if (raw == null) {
    return null
  }

  if (typeof raw === 'string') {
    try {
      return JSON.parse(raw) as ApiEnvelope<T>
    } catch {
      return null
    }
  }

  if (typeof raw === 'object') {
    return raw as ApiEnvelope<T>
  }

  return null
}

function buildQuery(query?: Record<string, QueryValue>): string {
  if (!query) {
    return ''
  }

  const parts: string[] = []

  for (const [key, value] of Object.entries(query)) {
    if (value === undefined || value === null || value === '') {
      continue
    }

    parts.push(`${encodeURIComponent(key)}=${encodeURIComponent(String(value))}`)
  }

  return parts.length > 0 ? `?${parts.join('&')}` : ''
}

let refreshPromise: Promise<boolean> | null = null

function refreshAccessToken(): Promise<boolean> {
  if (refreshPromise) {
    return refreshPromise
  }

  const refreshToken = getRefreshToken()

  if (!refreshToken) {
    return Promise.resolve(false)
  }

  refreshPromise = new Promise<boolean>((resolve) => {
    uni.request({
      url: `${baseUrl}/auth/refresh`,
      method: 'POST',
      data: { refresh_token: refreshToken },
      timeout: 10_000,
      header: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
      },
      success: (response) => {
        const envelope = parseEnvelope<{
          access_token: string
          refresh_token: string
        }>(response.data)

        if (
          response.statusCode >= 200 &&
          response.statusCode < 300 &&
          envelope?.code === 0 &&
          envelope.data?.access_token &&
          envelope.data.refresh_token
        ) {
          saveTokens(envelope.data)
          resolve(true)
          return
        }

        resolve(false)
      },
      fail: () => resolve(false),
    })
  }).finally(() => {
    refreshPromise = null
  })

  return refreshPromise
}
