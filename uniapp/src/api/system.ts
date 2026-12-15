import { request } from './request'
import type { HealthData } from '@/types/api'

export function getHealth() {
  return request<HealthData>({ url: '/health' })
}
