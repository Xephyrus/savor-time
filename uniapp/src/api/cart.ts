import { request } from './request'
import type { CartSummary } from '@/types/customer'

export function fetchCart(storeId: number, tableId: number | null) {
  return request<CartSummary>({
    url: `/stores/${storeId}/cart`,
    query: { table_id: tableId ?? undefined },
  })
}

export function setCartItem(
  storeId: number,
  skuId: number,
  quantity: number,
  tableId: number | null,
) {
  return request<CartSummary>({
    url: `/stores/${storeId}/cart/items/${skuId}`,
    method: 'PUT',
    data: {
      quantity,
      ...(tableId ? { table_id: tableId } : {}),
    },
  })
}

export function removeCartItem(
  storeId: number,
  skuId: number,
  tableId: number | null,
) {
  return request<CartSummary>({
    url: `/stores/${storeId}/cart/items/${skuId}`,
    method: 'DELETE',
    query: { table_id: tableId ?? undefined },
  })
}

export function clearCart(storeId: number, tableId: number | null) {
  return request<CartSummary>({
    url: `/stores/${storeId}/cart`,
    method: 'DELETE',
    query: { table_id: tableId ?? undefined },
  })
}
