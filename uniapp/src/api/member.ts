import { request } from './request'
import type { MemberPointSummary } from '@/types/customer'

export function fetchMemberPoints(storeId: number) {
  return request<MemberPointSummary>({
    url: '/member/points',
    query: { store_id: storeId },
  })
}
