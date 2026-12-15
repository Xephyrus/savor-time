import axios, { type AxiosError } from 'axios'
import type { ApiEnvelope } from '@/types/api'

export class ApiError extends Error {
  readonly code: number
  readonly traceId: string
  readonly status: number | null

  constructor(message: string, code: number, traceId = '', status: number | null = null) {
    super(message)
    this.name = 'ApiError'
    this.code = code
    this.traceId = traceId
    this.status = status
  }
}

const http = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api',
  timeout: 10_000,
  headers: {
    Accept: 'application/json',
  },
})

http.interceptors.response.use(
  (response) => response,
  (error: AxiosError<ApiEnvelope<unknown>>) => {
    const envelope = error.response?.data
    const fallbackMessage =
      error.code === 'ECONNABORTED'
        ? '请求超时，请稍后重试'
        : '无法连接后端服务，请确认 API 已启动'

    return Promise.reject(
      new ApiError(
        envelope?.message || fallbackMessage,
        envelope?.code ?? -1,
        envelope?.traceId ?? '',
        error.response?.status ?? null,
      ),
    )
  },
)

export async function apiGet<T>(url: string): Promise<T> {
  const { data: envelope } = await http.get<ApiEnvelope<T>>(url)

  if (envelope.code !== 0) {
    throw new ApiError(envelope.message, envelope.code, envelope.traceId, 200)
  }

  return envelope.data
}
