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
        const envelope = response.data as ApiEnvelope<T> | null

        if (
          response.statusCode >= 200 &&
          response.statusCode < 300 &&
          envelope?.code === 0
        ) {
          resolve(envelope.data)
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
      fail: () => {
        reject(new ApiRequestError('网络开小差了，请确认 API 已启动', -1))
      },
    })
  })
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
        const envelope = response.data as ApiEnvelope<{
          access_token: string
          refresh_token: string
        }> | null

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
