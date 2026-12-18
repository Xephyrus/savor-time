export interface AdminUser {
  id: number
  name: string
  email: string
}

export interface Membership {
  store_id: number
  store_name: string
  role: string
  role_label: string
  permissions: string[]
}

export interface AdminLoginResult {
  access_token: string
  token_type: string
  expires_in: number
  refresh_token: string
  refresh_expires_in: number
  user: AdminUser
  memberships: Membership[]
}

export interface AdminProfile {
  user: AdminUser
  memberships: Membership[]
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

export interface StoreOrderItem {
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

export interface StoreOrder {
  order_no: string
  pickup_code: string | null
  user_coupon_id: number | null
  store_id: number
  store_name: string | null
  table_id: number | null
  table_no: string | null
  order_type: number
  order_type_label: string
  status: OrderStatus
  status_label: string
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
  items: StoreOrderItem[]
}

export interface Pagination {
  current_page: number
  per_page: number
  total: number
  last_page: number
}

export interface StoreOrderList {
  items: StoreOrder[]
  pagination: Pagination
}

export interface StoreRefund {
  id: number
  out_refund_no: string
  refund_id: string | null
  amount: number
  status: number
  status_label: string
}

export interface StoreRefundResult {
  order: StoreOrder
  refund: StoreRefund
}

export interface PrintJob {
  id: number
  store_id: number
  order_id: number
  order_no: string | null
  job_type: number
  job_type_label: string
  status: number
  status_label: string
  retry_count: number
  last_error: string | null
  next_retry_at: string | null
  printer_id: string | null
  created_at: string | null
}

export interface PrintJobList {
  items: PrintJob[]
  pagination: Pagination
}

export type StoreRoleKey = 'owner' | 'manager' | 'cashier' | 'kitchen'

export interface StoreStaffMember {
  id: number
  user_id: number
  name: string | null
  email: string | null
  role: StoreRoleKey
  role_label: string
  status: number
  is_self: boolean
  permissions: string[]
}

export interface StoreStaffList {
  items: StoreStaffMember[]
}

export interface StoreReportSummary {
  order_count: number
  paid_order_count: number
  revenue_amount: number
  refund_amount: number
  net_revenue_amount: number
  average_ticket_amount: number
  refund_order_count: number
}

export interface StoreReportDaily {
  date: string
  order_count: number
  paid_order_count: number
  revenue_amount: number
  refund_amount: number
}

export interface StoreReport {
  store: { id: number; name: string }
  start_date: string
  end_date: string
  summary: StoreReportSummary
  status_counts: Record<OrderStatus, number>
  daily: StoreReportDaily[]
  top_dishes: Array<{
    dish_name: string
    quantity: number
    amount: number
  }>
}

export interface StoreCoupon {
  id: number
  store_id: number
  name: string
  type: number
  type_label: string
  amount: number
  min_order_amount: number
  total_quantity: number
  per_user_limit: number
  starts_at: string | null
  ends_at: string | null
  status: number
  issued_count: number
  remaining_count: number | null
  created_at: string | null
}

export interface StoreCouponList {
  items: StoreCoupon[]
}

export interface StoreCouponPayload {
  store_id?: number
  name?: string
  amount?: number
  min_order_amount?: number
  total_quantity?: number
  per_user_limit?: number
  starts_at?: string | null
  ends_at?: string | null
  status?: number
}

export interface StoreProfile {
  id: number
  name: string
  contact_phone: string | null
  address: string | null
  banner_url: string | null
  business_hours_open: string | null
  business_hours_close: string | null
  business_hours: string | null
  status: number
}

export interface StoreProfilePayload {
  name?: string
  contact_phone?: string | null
  address?: string | null
  banner_url?: string | null
  business_hours_open?: string | null
  business_hours_close?: string | null
}

export interface StoreCreateResult {
  store: StoreProfile
  role: string
}

export interface StoreReview {
  id: number
  rating: number
  content: string | null
  images: string[]
  reply: string | null
  replied_at: string | null
  created_at: string | null
  order_no: string | null
  user: {
    id: number | null
    nickname: string
    avatar_url: string | null
  }
}

export interface StoreReviewListResult {
  items: StoreReview[]
  total: number
  page: number
  per_page: number
  average_rating: number | null
}

export interface StoreTable {
  id: number
  store_id: number
  area_name: string | null
  table_no: string
  capacity: number
  status: number
  status_label: string
  current_order_id: number | null
  version: number
}

export interface StoreTableList {
  items: StoreTable[]
}

export interface TableOperationResult {
  order: {
    order_no: string
    status: OrderStatus
    status_label: string
    table_id: number
    table_no: string
  }
  source_table: StoreTable
  target_table: StoreTable
}

export interface MenuCategory {
  id: number
  store_id: number
  name: string
  sort: number
  status: number
}

export interface MenuSku {
  id: number
  dish_id: number
  spec_name: string
  price: number
  stock: number
  sold_out: boolean
  status: number
  version: number
}

export interface MenuDish {
  id: number
  store_id: number
  category_id: number
  name: string
  description: string | null
  cover_url: string | null
  price: number
  is_recommend: boolean
  status: number
  sort: number
  skus: MenuSku[]
}

export interface AdminMenuCategory extends MenuCategory {
  dishes: MenuDish[]
}

export interface StoreMenuAdmin {
  store: { id: number; name: string }
  categories: AdminMenuCategory[]
}

export interface StoreDashboard {
  date: string
  order_count: number
  paid_order_count: number
  revenue_amount: number
  average_ticket_amount: number
  status_counts: Record<OrderStatus, number>
  table_counts: {
    total: number
    free: number
    occupied: number
    needs_cleaning: number
  }
  top_dishes: Array<{
    dish_name: string
    quantity: number
    amount: number
  }>
}

export interface OrderListQuery {
  store_id?: number
  status?: OrderStatus
  page?: number
  per_page?: number
}

export interface SkuPayload {
  spec_name?: string
  price?: number
  stock?: number
  sold_out?: boolean
  status?: number
}

export interface CreateSkuPayload extends SkuPayload {
  spec_name: string
  price: number
}

export interface UpdateCategoryPayload {
  name?: string
  sort?: number
  status?: number
}

export interface CreateCategoryPayload extends UpdateCategoryPayload {
  store_id: number
  name: string
}

export interface UpdateDishPayload {
  category_id?: number
  name?: string
  description?: string | null
  cover_url?: string | null
  price?: number
  is_recommend?: boolean
  status?: number
  sort?: number
}

export interface CreateDishPayload extends UpdateDishPayload {
  store_id: number
  category_id: number
  name: string
  price: number
  skus: CreateSkuPayload[]
}

export interface StoreShiftSummary {
  orders_count: number
  completed_orders_count: number
  paid_amount: number
  refund_amount: number
  net_amount: number
}

export interface StoreShiftUser {
  id: number | null
  name: string | null
}

export interface StoreShift {
  id: number
  store_id: number
  status: number
  status_label: string
  opening_note: string | null
  closing_note: string | null
  opened_at: string | null
  closed_at: string | null
  opened_by: StoreShiftUser | null
  closed_by: StoreShiftUser | null
  summary: StoreShiftSummary
}

export interface StoreShiftListResult {
  items: StoreShift[]
  total: number
  page: number
  per_page: number
}

export interface StoreMember {
  user_id: number
  name: string | null
  nickname: string | null
  phone: string | null
  avatar_url: string | null
  points: number
  lifetime_points: number
  stored_value_balance: number
  lifetime_stored_value: number
  updated_at: string | null
}

export interface StoreMemberListResult {
  items: StoreMember[]
  total: number
  page: number
  per_page: number
}

export interface RefundApplication {
  id: number
  store_id: number
  order_no: string | null
  order: {
    id: number
    status: string | null
    status_label: string | null
    total_amount: number
    pay_amount: number
    paid_amount: number
  } | null
  user: {
    id: number | null
    nickname: string | null
    name: string | null
    phone: string | null
  }
  reason: string
  status: number
  status_label: string
  review_note: string | null
  reviewed_by: {
    id: number | null
    name: string | null
  } | null
  reviewed_at: string | null
  created_at: string | null
}

export interface RefundApplicationListResult {
  items: RefundApplication[]
  total: number
  page: number
  per_page: number
}
