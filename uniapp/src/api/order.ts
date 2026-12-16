import { request } from './request'
import type {
  CreateOrderPayload,
  CustomerOrder,
  OrderListResult,
} from '@/types/customer'

export function fetchOrders(params: {
  scope?: 'all' | 'active' | 'history'
  page?: number
  per_page?: number
}) {
  return request<OrderListResult>({
    url: '/orders',
    query: params,
  })
}

export function fetchOrderDetail(orderNo: string) {
  return request<CustomerOrder>({
    url: `/orders/${encodeURIComponent(orderNo)}`,
  })
}

export function createOrder(payload: CreateOrderPayload) {
  return request<CustomerOrder>({
    url: '/orders',
    method: 'POST',
    data: payload as unknown as Record<string, unknown>,
  })
}

export function cancelOrder(orderNo: string) {
  return request<CustomerOrder>({
    url: `/orders/${encodeURIComponent(orderNo)}/cancel`,
    method: 'POST',
  })
}
