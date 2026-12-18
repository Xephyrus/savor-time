import { request } from './request'
import type {
  CreateOrderPayload,
  CreateOrderReviewPayload,
  CartSummary,
  CustomerOrder,
  CustomerRefundApplication,
  OrderReview,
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

export function fetchOrderReview(orderNo: string) {
  return request<OrderReview | null>({
    url: `/orders/${encodeURIComponent(orderNo)}/review`,
  })
}

export function createOrderReview(
  orderNo: string,
  payload: CreateOrderReviewPayload,
) {
  return request<OrderReview>({
    url: `/orders/${encodeURIComponent(orderNo)}/review`,
    method: 'POST',
    data: payload as unknown as Record<string, unknown>,
  })
}

export function reorderOrder(orderNo: string, tableId: number | null) {
  return request<CartSummary>({
    url: `/orders/${encodeURIComponent(orderNo)}/reorder`,
    method: 'POST',
    data: tableId ? { table_id: tableId } : {},
  })
}

export function fetchOrderRefundApplication(orderNo: string) {
  return request<CustomerRefundApplication | null>({
    url: `/orders/${encodeURIComponent(orderNo)}/refund-application`,
  })
}

export function applyOrderRefund(orderNo: string, reason: string) {
  return request<CustomerRefundApplication>({
    url: `/orders/${encodeURIComponent(orderNo)}/refund-application`,
    method: 'POST',
    data: { reason },
  })
}
