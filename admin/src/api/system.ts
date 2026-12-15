import { apiGet } from './http'
import type { HealthData } from '@/types/api'

export function getHealth() {
  return apiGet<HealthData>('/health')
}
