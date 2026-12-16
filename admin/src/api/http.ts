import axios, {
  type AxiosError,
  type AxiosRequestConfig,
} from 'axios'
import type { ApiEnvelope } from '@/types/api'

export const ADMIN_TOKEN_KEY = 'savor_admin_token'
export const ADMIN_REFRESH_KEY = 'savor_admin_refresh'
export const ADMIN_STORE_KEY = 'savor_admin_store'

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

http.interceptors.request.use((config) => {
  const token = localStorage.getItem(ADMIN_TOKEN_KEY)

  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }

  return config
})

http.interceptors.response.use(
  (response) => response,
  (error: AxiosError<ApiEnvelope<unknown>>) => {
    const envelope = error.response?.data
    const fallbackMessage =
      error.code === 'ECONNABORTED'
        ? '请求超时，请稍后重试'
        : '无法连接后端服务，请确认 API 已启动'

    if (
      error.response?.status === 401 &&
      !error.config?.url?.includes('/admin/auth/login')
    ) {
      localStorage.removeItem(ADMIN_TOKEN_KEY)
      localStorage.removeItem(ADMIN_REFRESH_KEY)

      if (window.location.pathname !== '/login') {
        window.location.assign('/login')
      }
    }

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

export async function apiRequest<T>(config: AxiosRequestConfig): Promise<T> {
  const { data: envelope } = await http.request<ApiEnvelope<T>>(config)

  if (envelope.code !== 0) {
    throw new ApiError(envelope.message, envelope.code, envelope.traceId, 200)
  }

  return envelope.data
}

export function apiGet<T>(url: string, config?: AxiosRequestConfig): Promise<T> {
  return apiRequest<T>({ ...config, url, method: 'GET' })
}

export function apiPost<T>(url: string, data?: unknown): Promise<T> {
  return apiRequest<T>({ url, data, method: 'POST' })
}

export function apiPatch<T>(url: string, data?: unknown): Promise<T> {
  return apiRequest<T>({ url, data, method: 'PATCH' })
}

export function apiDelete<T>(url: string, config?: AxiosRequestConfig): Promise<T> {
  return apiRequest<T>({ ...config, url, method: 'DELETE' })
}
