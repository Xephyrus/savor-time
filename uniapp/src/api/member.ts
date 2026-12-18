import { request } from './request'
import type {
  MemberPointSummary,
  MemberStoredValueSummary,
} from '@/types/customer'

export function fetchMemberPoints(storeId: number) {
  return request<MemberPointSummary>({
    url: '/member/points',
    query: { store_id: storeId },
  })
}

export function fetchMemberStoredValue(storeId: number) {
  return request<MemberStoredValueSummary>({
    url: '/member/stored-value',
    query: { store_id: storeId },
  })
}
