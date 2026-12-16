import { request } from './request'
import type { MenuData } from '@/types/customer'

export function fetchMenu(params: {
  store_id?: number
  table_token?: string
}) {
  return request<MenuData>({
    url: '/menu',
    query: {
      store_id: params.store_id,
      table_token: params.table_token,
    },
  })
}
