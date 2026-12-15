import type { ApiEnvelope } from '@/types/api'

export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'DELETE'

export interface RequestOptions {
  url: string
  method?: HttpMethod
  data?: Record<string, unknown>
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
  return new Promise((resolve, reject) => {
    uni.request({
      url: `${baseUrl}${options.url}`,
      method: options.method ?? 'GET',
      data: options.data,
      timeout: 10_000,
      header: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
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
