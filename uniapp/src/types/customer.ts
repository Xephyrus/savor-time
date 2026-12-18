export interface CustomerUser {
  id: number
  name: string | null
  nickname: string | null
  avatar_url: string | null
  phone: string | null
}

export interface AuthSession {
  access_token: string
  token_type: string
  expires_in: number
  refresh_token: string
  refresh_expires_in: number
  user: CustomerUser
}

export interface MenuSku {
  id: number
  spec_name: string
  price: number
  stock: number
  sold_out: boolean
  available: boolean
}

export interface MenuDish {
  id: number
  name: string
  description: string | null
  cover_url: string | null
  price: number
  is_recommend: boolean
  skus: MenuSku[]
}

export interface MenuCategory {
  id: number
  name: string
  sort: number
  dishes: MenuDish[]
}

export interface MenuTable {
  id: number
  table_no: string
  area_name: string | null
  status: number
  status_label: string
}

export interface MenuData {
  store: {
    id: number
    name: string
    address: string | null
    contact_phone: string | null
    banner_url: string | null
    business_hours: string | null
  }
  table: MenuTable | null
  categories: MenuCategory[]
}

export interface CartItem {
  sku_id: number
  dish_id: number
  dish_name: string
  spec_name: string
  unit_price: number
  quantity: number
  amount: number
  stock: number
  sold_out: boolean
  available: boolean
}

export interface CartSummary {
  store_id: number
  table_id: number | null
  items: CartItem[]
  total_amount: number
  total_quantity: number
  can_checkout: boolean
}

export type OrderStatus =
  | 'WAIT_PAY'
  | 'PAID'
  | 'PREPARING'
  | 'READY'
  | 'COMPLETED'
  | 'CLOSED'
  | 'REFUNDING'
  | 'REFUNDED'

export interface CustomerOrderItem {
  id: number
  dish_id: number
  sku_id: number
  dish_name: string
  spec_name: string
  unit_price: number
  quantity: number
  amount: number
  attrs: string[] | Record<string, string> | null
}

export interface CustomerOrder {
  order_no: string
  pickup_code: string | null
  user_coupon_id: number | null
  points_used: number
  points_earned: number
  stored_value_used: number
  store_id: number
  table_id: number | null
  table_no: string | null
  order_type: number | null
  order_type_label: string | null
  status: OrderStatus | null
  status_label: string | null
  total_amount: number
  discount_amount: number
  pay_amount: number
  paid_amount: number
  refund_amount: number
  remark: string | null
  tableware_count: number
  dining_count: number
  expire_at: string | null
  paid_at: string | null
  completed_at: string | null
  created_at: string | null
  version: number
  items: CustomerOrderItem[]
}

export interface OrderListResult {
  items: CustomerOrder[]
  pagination: {
    current_page: number
    per_page: number
    total: number
    last_page: number
  }
}

export interface PaymentParams {
  appId: string
  timeStamp: string
  nonceStr: string
  package: string
  signType: string
  paySign: string
}

export interface PaymentInitResult {
  order_no: string
  out_trade_no: string
  pay_amount: number
  payment: PaymentParams
}

export interface CreateOrderPayload {
  store_id: number
  order_type: number
  table_id?: number
  client_token: string
  remark?: string
  tableware_count?: number
  dining_count?: number
  user_coupon_id?: number
  points_to_use?: number
  stored_value_to_use?: number
}

export interface MemberPointTransaction {
  id: number
  order_id: number | null
  points: number
  type: number
  type_label: string
  remark: string | null
  created_at: string | null
}

export interface MemberPointSummary {
  store_id: number
  points: number
  lifetime_points: number
  transactions: MemberPointTransaction[]
}

export interface MemberStoredValueTransaction {
  id: number
  order_id: number | null
  amount: number
  type: number
  type_label: string
  remark: string | null
  created_at: string | null
}

export interface MemberStoredValueSummary {
  store_id: number
  balance: number
  lifetime_received: number
  transactions: MemberStoredValueTransaction[]
}

export interface OrderReview {
  id: number
  rating: number
  content: string | null
  images: string[]
  reply: string | null
  replied_at: string | null
  created_at: string | null
}

export interface CreateOrderReviewPayload {
  rating: number
  content?: string
  images?: string[]
}

export interface CustomerRefundApplication {
  id: number
  order_no: string | null
  reason: string
  status: number
  status_label: string
  review_note: string | null
  reviewed_at: string | null
  created_at: string | null
}

export interface CouponSummary {
  id: number
  name: string
  type: number
  type_label: string
  amount: number
  min_order_amount: number
  starts_at: string | null
  ends_at: string | null
  status: number
}

export interface AvailableCoupon extends CouponSummary {
  store_id: number
  total_quantity: number
  per_user_limit: number
  issued_count: number
  remaining_count: number | null
  created_at: string | null
}

export interface AvailableCouponList {
  items: AvailableCoupon[]
}

export interface UserCoupon {
  id: number
  coupon_id: number
  status: number
  status_label: string
  order_id: number | null
  used_at: string | null
  usable_now: boolean
  coupon: CouponSummary | null
}

export interface UserCouponList {
  items: UserCoupon[]
}
