import { apiDelete, apiGet, apiPatch, apiPost, apiRequest } from './http'

export type StoreUploadPurpose = 'dish' | 'banner' | 'general'

export interface StoreUploadResult {
  url: string
  path: string
  purpose: StoreUploadPurpose
}
import type {
  AdminLoginResult,
  AdminProfile,
  CreateCategoryPayload,
  CreateDishPayload,
  CreateSkuPayload,
  MenuCategory,
  MenuDish,
  MenuSku,
  OrderListQuery,
  PrintJob,
  PrintJobList,
  StoreDashboard,
  StoreMenuAdmin,
  StoreOrder,
  StoreOrderList,
  StoreReport,
  StoreProfile,
  StoreProfilePayload,
  StoreCreateResult,
  StoreReview,
  StoreReviewListResult,
  StoreShift,
  StoreShiftListResult,
  StoreMemberListResult,
  RefundApplication,
  RefundApplicationListResult,
  StoreCoupon,
  StoreCouponList,
  StoreCouponPayload,
  StoreStaffList,
  StoreStaffMember,
  StoreRoleKey,
  TableOperationResult,
  StoreRefundResult,
  StoreTable,
  StoreTableList,
  UpdateCategoryPayload,
  UpdateDishPayload,
  SkuPayload,
} from '@/types/admin'

export function loginAdmin(payload: { email: string; password: string }) {
  return apiPost<AdminLoginResult>('/admin/auth/login', payload)
}

export function fetchAdminMe() {
  return apiGet<AdminProfile>('/admin/auth/me')
}

export function logoutAdmin(refreshToken?: string) {
  return apiPost<null>('/auth/logout', {
    refresh_token: refreshToken || undefined,
  })
}

export function fetchStoreOrders(query: OrderListQuery) {
  return apiGet<StoreOrderList>('/store/orders', { params: query })
}

export function acceptStoreOrder(orderNo: string) {
  return apiPost<StoreOrder>(`/store/orders/${encodeURIComponent(orderNo)}/accept`)
}

export function readyStoreOrder(orderNo: string) {
  return apiPost<StoreOrder>(`/store/orders/${encodeURIComponent(orderNo)}/ready`)
}

export function completeStoreOrder(orderNo: string) {
  return apiPost<StoreOrder>(`/store/orders/${encodeURIComponent(orderNo)}/complete`)
}

export function verifyStoreOrderPickup(orderNo: string, pickupCode: string) {
  return apiPost<StoreOrder>(
    `/store/orders/${encodeURIComponent(orderNo)}/verify`,
    { pickup_code: pickupCode },
  )
}

export function refundStoreOrder(orderNo: string, reason?: string) {
  return apiPost<StoreRefundResult>(
    `/store/orders/${encodeURIComponent(orderNo)}/refund`,
    reason ? { reason } : {},
  )
}

export function fetchPrintJobs(query: {
  store_id?: number
  status?: number
  job_type?: number
  page?: number
  per_page?: number
}) {
  return apiGet<PrintJobList>('/store/print-jobs', { params: query })
}

export function retryPrintJob(jobId: number) {
  return apiPost<PrintJob>(`/store/print-jobs/${jobId}/retry`)
}

export function fetchStoreReport(params: {
  store_id: number
  start_date?: string
  end_date?: string
}) {
  return apiGet<StoreReport>('/store/reports', { params })
}

export function fetchStoreStaff(storeId: number) {
  return apiGet<StoreStaffList>('/store/staff', { params: { store_id: storeId } })
}

export function createStoreStaff(payload: {
  store_id: number
  name: string
  email: string
  password: string
  role: StoreRoleKey
}) {
  return apiPost<StoreStaffMember>('/store/staff', payload)
}

export function updateStoreStaff(
  memberId: number,
  payload: { role?: StoreRoleKey; status?: number },
) {
  return apiPatch<StoreStaffMember>(`/store/staff/${memberId}`, payload)
}

export function deleteStoreStaff(memberId: number) {
  return apiDelete<null>(`/store/staff/${memberId}`)
}

export function fetchStoreCoupons(storeId: number, status?: number) {
  return apiGet<StoreCouponList>('/store/coupons', {
    params: { store_id: storeId, status },
  })
}

export function createStoreCoupon(payload: StoreCouponPayload) {
  return apiPost<StoreCoupon>('/store/coupons', payload)
}

export function updateStoreCoupon(couponId: number, payload: StoreCouponPayload) {
  return apiPatch<StoreCoupon>(`/store/coupons/${couponId}`, payload)
}

export function deleteStoreCoupon(couponId: number) {
  return apiDelete<null>(`/store/coupons/${couponId}`)
}

export function uploadStoreImage(
  storeId: number,
  file: File,
  purpose: StoreUploadPurpose = 'general',
) {
  const form = new FormData()
  form.append('store_id', String(storeId))
  form.append('purpose', purpose)
  form.append('file', file)

  return apiRequest<StoreUploadResult>({
    url: '/store/uploads',
    method: 'POST',
    data: form,
    timeout: 30_000,
  })
}

export function fetchStoreProfile(storeId: number) {
  return apiGet<StoreProfile>('/store/profile', { params: { store_id: storeId } })
}

export function updateStoreProfile(storeId: number, payload: StoreProfilePayload) {
  return apiPatch<StoreProfile>('/store/profile', { store_id: storeId, ...payload })
}

export function createStore(payload: StoreProfilePayload & { name: string }) {
  return apiPost<StoreCreateResult>('/stores', payload)
}

export function fetchStoreReviews(
  storeId: number,
  params: { rating?: number; page?: number; per_page?: number } = {},
) {
  return apiGet<StoreReviewListResult>('/store/reviews', {
    params: { store_id: storeId, ...params },
  })
}

export function replyStoreReview(reviewId: number, reply: string) {
  return apiPost<StoreReview>(`/store/reviews/${reviewId}/reply`, { reply })
}

export function fetchStoreTables(storeId: number) {
  return apiGet<StoreTableList>('/store/tables', { params: { store_id: storeId } })
}

export function cleanStoreTable(tableId: number) {
  return apiPost<StoreTable>(`/store/tables/${tableId}/clean`)
}

export function openStoreTable(tableId: number) {
  return apiPost<StoreTable>(`/store/tables/${tableId}/open`)
}

export function transferStoreTable(tableId: number, targetTableId: number) {
  return apiPost<TableOperationResult>(`/store/tables/${tableId}/transfer`, {
    target_table_id: targetTableId,
  })
}

export function mergeStoreTable(tableId: number, targetTableId: number) {
  return apiPost<TableOperationResult>(`/store/tables/${tableId}/merge`, {
    target_table_id: targetTableId,
  })
}

export function fetchStoreDashboard(storeId: number) {
  return apiGet<StoreDashboard>('/store/dashboard', { params: { store_id: storeId } })
}

export function fetchStoreMenu(storeId: number) {
  return apiGet<StoreMenuAdmin>('/store/menu', { params: { store_id: storeId } })
}

export function createStoreCategory(payload: CreateCategoryPayload) {
  return apiPost<MenuCategory>('/store/categories', payload)
}

export function updateStoreCategory(categoryId: number, payload: UpdateCategoryPayload) {
  return apiPatch<MenuCategory>(`/store/categories/${categoryId}`, payload)
}

export function deleteStoreCategory(categoryId: number) {
  return apiDelete<null>(`/store/categories/${categoryId}`)
}

export function createStoreDish(payload: CreateDishPayload) {
  return apiPost<MenuDish>('/store/dishes', payload)
}

export function updateStoreDish(dishId: number, payload: UpdateDishPayload) {
  return apiPatch<MenuDish>(`/store/dishes/${dishId}`, payload)
}

export function deleteStoreDish(dishId: number) {
  return apiDelete<null>(`/store/dishes/${dishId}`)
}

export function createStoreSku(dishId: number, payload: CreateSkuPayload) {
  return apiPost<MenuSku>(`/store/dishes/${dishId}/skus`, payload)
}

export function updateStoreSku(skuId: number, payload: SkuPayload) {
  return apiPatch<MenuSku>(`/store/skus/${skuId}`, payload)
}

export function deleteStoreSku(skuId: number) {
  return apiDelete<null>(`/store/skus/${skuId}`)
}

export function fetchCurrentShift(storeId: number) {
  return apiGet<StoreShift | null>('/store/shifts/current', {
    params: { store_id: storeId },
  })
}

export function fetchStoreShifts(
  storeId: number,
  params: { page?: number; per_page?: number } = {},
) {
  return apiGet<StoreShiftListResult>('/store/shifts', {
    params: { store_id: storeId, ...params },
  })
}

export function openStoreShift(storeId: number, note?: string) {
  return apiPost<StoreShift>('/store/shifts/open', {
    store_id: storeId,
    ...(note ? { note } : {}),
  })
}

export function closeStoreShift(shiftId: number, note?: string) {
  return apiPost<StoreShift>(`/store/shifts/${shiftId}/close`, {
    ...(note ? { note } : {}),
  })
}

export function fetchStoreMembers(
  storeId: number,
  params: { keyword?: string; page?: number; per_page?: number } = {},
) {
  return apiGet<StoreMemberListResult>('/store/members', {
    params: { store_id: storeId, ...params },
  })
}

export function adjustStoreStoredValue(
  storeId: number,
  userId: number,
  amountDelta: number,
  remark?: string,
) {
  return apiPost<{
    store_id: number
    user_id: number
    balance: number
    lifetime_received: number
  }>('/store/members/stored-value/adjust', {
    store_id: storeId,
    user_id: userId,
    amount_delta: amountDelta,
    ...(remark ? { remark } : {}),
  })
}

export function fetchRefundApplications(
  storeId: number,
  params: { status?: number; page?: number; per_page?: number } = {},
) {
  return apiGet<RefundApplicationListResult>('/store/refund-applications', {
    params: { store_id: storeId, ...params },
  })
}

export function approveRefundApplication(applicationId: number) {
  return apiPost<unknown>(`/store/refund-applications/${applicationId}/approve`)
}

export function rejectRefundApplication(applicationId: number, note: string) {
  return apiPost<RefundApplication>(`/store/refund-applications/${applicationId}/reject`, { note })
}
