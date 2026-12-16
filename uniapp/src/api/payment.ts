import { request } from './request'
import type { PaymentInitResult } from '@/types/customer'

export function createOrderPayment(orderNo: string) {
  return request<PaymentInitResult>({
    url: `/orders/${encodeURIComponent(orderNo)}/pay`,
    method: 'POST',
  })
}
