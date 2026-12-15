export interface ApiEnvelope<T> {
  code: number
  message: string
  data: T
  traceId: string
}

export interface HealthData {
  status: 'ok'
  service: string
  version: string
  timestamp: string
}
