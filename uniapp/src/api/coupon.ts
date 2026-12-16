import { request } from './request'
import type {
  AvailableCouponList,
  UserCoupon,
  UserCouponList,
} from '@/types/customer'

export function fetchAvailableCoupons(storeId: number) {
  return request<AvailableCouponList>({
    url: '/coupons',
    query: { store_id: storeId },
  })
}

export function claimCoupon(couponId: number) {
  return request<UserCoupon>({
    url: `/coupons/${couponId}/claim`,
    method: 'POST',
  })
}

export function fetchMyCoupons(
  storeId: number,
  status: 'unused' | 'used' | 'all' = 'unused',
) {
  return request<UserCouponList>({
    url: '/coupons/my',
    query: { store_id: storeId, status },
  })
}
