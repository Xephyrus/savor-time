<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { Plus, Ticket } from '@element-plus/icons-vue'
import {
  ElButton,
  ElDatePicker,
  ElDialog,
  ElForm,
  ElFormItem,
  ElIcon,
  ElInput,
  ElInputNumber,
  ElMessage,
  ElMessageBox,
  ElScrollbar,
  ElSwitch,
} from 'element-plus'
import {
  createStoreCoupon,
  deleteStoreCoupon,
  fetchStoreCoupons,
  updateStoreCoupon,
} from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type { StoreCoupon, StoreCouponPayload } from '@/types/admin'
import { formatDateTime, formatMoney } from '@/utils/format'

interface CouponForm {
  name: string
  amountYuan: number | undefined
  minOrderYuan: number | undefined
  totalQuantity: number | undefined
  perUserLimit: number | undefined
  starts_at: string
  ends_at: string
  status: number
}

const auth = useAuthStore()
const coupons = ref<StoreCoupon[]>([])
const loading = ref(false)
const errorMessage = ref('')
const statusFilter = ref<'ALL' | '1' | '0'>('ALL')
const statusTabs = [
  { key: 'ALL', label: '全部优惠券' },
  { key: '1', label: '启用中' },
  { key: '0', label: '已停用' },
] as const
const activeTabIndex = computed(() =>
  Math.max(0, statusTabs.findIndex((tab) => tab.key === statusFilter.value)),
)
const dialogVisible = ref(false)
const editingCoupon = ref<StoreCoupon | null>(null)
const saving = ref(false)
const busyId = ref<number | null>(null)
const form = reactive<CouponForm>({
  name: '',
  amountYuan: 5,
  minOrderYuan: 0,
  totalQuantity: 0,
  perUserLimit: 1,
  starts_at: '',
  ends_at: '',
  status: 1,
})

function toDateTimeInput(value: string | null): string {
  if (!value) {
    return ''
  }

  const date = new Date(value)
  if (Number.isNaN(date.getTime())) {
    return value
  }

  const pad = (n: number) => String(n).padStart(2, '0')

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`
}

function openCreate() {
  editingCoupon.value = null
  const start = new Date()
  const end = new Date()
  end.setDate(end.getDate() + 30)
  Object.assign(form, {
    name: '',
    amountYuan: 5,
    minOrderYuan: 0,
    totalQuantity: 0,
    perUserLimit: 1,
    starts_at: toDateTimeInput(start.toISOString()),
    ends_at: toDateTimeInput(end.toISOString()),
    status: 1,
  })
  dialogVisible.value = true
}

function openEdit(coupon: StoreCoupon) {
  editingCoupon.value = coupon
  Object.assign(form, {
    name: coupon.name,
    amountYuan: coupon.amount / 100,
    minOrderYuan: coupon.min_order_amount / 100,
    totalQuantity: coupon.total_quantity,
    perUserLimit: coupon.per_user_limit,
    starts_at: toDateTimeInput(coupon.starts_at),
    ends_at: toDateTimeInput(coupon.ends_at),
    status: coupon.status,
  })
  dialogVisible.value = true
}

async function load() {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    const result = await fetchStoreCoupons(
      storeId,
      statusFilter.value === 'ALL' ? undefined : Number(statusFilter.value),
    )
    coupons.value = result.items
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '优惠券列表加载失败'
  } finally {
    loading.value = false
  }
}

function changeStatusFilter(status: 'ALL' | '1' | '0') {
  if (statusFilter.value === status) {
    return
  }

  statusFilter.value = status
  coupons.value = []
  void load()
}

async function save() {
  if (saving.value) {
    return
  }

  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  if (!form.name.trim()) {
    ElMessage.warning('请输入优惠券名称')
    return
  }

  const amountYuan = form.amountYuan ?? 0
  if (amountYuan <= 0) {
    ElMessage.warning('优惠金额需要大于 0')
    return
  }

  const payload: StoreCouponPayload = {
    name: form.name.trim(),
    amount: Math.round(amountYuan * 100),
    min_order_amount: Math.round((form.minOrderYuan ?? 0) * 100),
    total_quantity: form.totalQuantity ?? 0,
    per_user_limit: form.perUserLimit ?? 1,
    starts_at: form.starts_at || null,
    ends_at: form.ends_at || null,
    status: form.status,
  }
  saving.value = true

  try {
    if (editingCoupon.value) {
      await updateStoreCoupon(editingCoupon.value.id, payload)
      ElMessage.success('优惠券已更新')
    } else {
      await createStoreCoupon({ ...payload, store_id: storeId })
      ElMessage.success('优惠券已创建')
    }
    dialogVisible.value = false
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '优惠券保存失败')
  } finally {
    saving.value = false
  }
}

async function toggleStatus(coupon: StoreCoupon, value: string | number | boolean) {
  if (busyId.value !== null) {
    return
  }

  busyId.value = coupon.id

  try {
    await updateStoreCoupon(coupon.id, { status: value ? 1 : 0 })
    ElMessage.success(value ? '优惠券已启用' : '优惠券已停用')
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '优惠券状态更新失败')
    await load()
  } finally {
    busyId.value = null
  }
}

async function remove(coupon: StoreCoupon) {
  try {
    await ElMessageBox.confirm(
      `确定删除优惠券「${coupon.name}」吗？已经有领取记录的优惠券只能停用，不能删除。`,
      '删除优惠券',
      {
        confirmButtonText: '删除',
        cancelButtonText: '取消',
        type: 'warning',
      },
    )
  } catch {
    return
  }

  busyId.value = coupon.id

  try {
    await deleteStoreCoupon(coupon.id)
    ElMessage.success('优惠券已删除')
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '优惠券删除失败')
  } finally {
    busyId.value = null
  }
}

watch(
  () => auth.currentStoreId,
  () => {
    coupons.value = []
    statusFilter.value = 'ALL'
    void load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="coupons-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">MARKETING / COUPONS</p>
        <h2>优惠券管理</h2>
        <p class="heading-desc">
          创建满减券，顾客领取后可在结算时抵扣；取消、超时关闭或退款成功后会返还优惠券。
        </p>
      </div>
      <div class="heading-tools">
        <el-button class="refresh-button" :loading="loading" @click="load">刷新</el-button>
        <el-button type="primary" :icon="Plus" @click="openCreate">新增优惠券</el-button>
      </div>
    </section>

    <div class="filter-row">
      <div
        class="status-tabs"
        role="tablist"
        aria-label="优惠券状态筛选"
        :style="{ '--tab-count': statusTabs.length, '--tab-active': activeTabIndex }"
      >
        <button
          v-for="tab in statusTabs"
          :key="tab.key"
          type="button"
          role="tab"
          class="status-tab"
          :class="{ active: statusFilter === tab.key }"
          :aria-selected="statusFilter === tab.key"
          @click="changeStatusFilter(tab.key)"
        >
          {{ tab.label }}
        </button>
      </div>
      <span class="total-note">共 {{ coupons.length }} 张</span>
    </div>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <div class="list-shell">
      <Transition name="list-state" mode="out-in">
        <div v-if="loading && coupons.length === 0" key="loading" class="state-panel">
          正在读取优惠券…
        </div>
        <div v-else-if="coupons.length === 0" key="empty" class="state-panel">
          <span class="state-mark" aria-hidden="true"><el-icon :size="22"><Ticket /></el-icon></span>
          <strong>还没有优惠券</strong>
          <p>点击“新增优惠券”，创建一张满减券开始营销。</p>
        </div>
        <div v-else key="list" v-loading="loading" class="coupon-list">
          <article v-for="coupon in coupons" :key="coupon.id" class="coupon-card" :class="{ inactive: coupon.status === 0 }">
            <div class="coupon-ticket">
              <span class="ticket-amount">{{ formatMoney(coupon.amount) }}</span>
              <span class="ticket-threshold">
                {{ coupon.min_order_amount > 0 ? `满 ${formatMoney(coupon.min_order_amount)} 可用` : '无门槛使用' }}
              </span>
            </div>
            <div class="coupon-main">
              <div class="coupon-title-row">
                <h3>{{ coupon.name }}</h3>
                <span class="type-tag">{{ coupon.type_label }}</span>
                <span class="status-pill" :class="coupon.status === 1 ? 'on' : 'off'">
                  {{ coupon.status === 1 ? '启用中' : '已停用' }}
                </span>
              </div>
              <div class="coupon-meta">
                <span>有效期 {{ coupon.starts_at ? formatDateTime(coupon.starts_at) : '立即生效' }} 至 {{ coupon.ends_at ? formatDateTime(coupon.ends_at) : '长期有效' }}</span>
                <span>已领 {{ coupon.issued_count }} / {{ coupon.total_quantity > 0 ? coupon.total_quantity : '不限量' }}</span>
                <span>每人限领 {{ coupon.per_user_limit }} 张</span>
                <span v-if="coupon.remaining_count !== null">剩余 {{ coupon.remaining_count }} 张</span>
              </div>
            </div>
            <div class="coupon-actions">
              <el-switch
                :model-value="coupon.status === 1"
                :loading="busyId === coupon.id"
                inline-prompt
                active-text="启用"
                inactive-text="停用"
                @change="toggleStatus(coupon, $event)"
              />
              <el-button size="small" @click="openEdit(coupon)">编辑</el-button>
              <el-button size="small" type="danger" plain :disabled="busyId === coupon.id" @click="remove(coupon)">
                删除
              </el-button>
            </div>
          </article>
        </div>
      </Transition>
    </div>

    <el-dialog
      v-model="dialogVisible"
      :title="editingCoupon ? '编辑优惠券' : '新增优惠券'"
      width="min(620px, 94vw)"
      align-center
      :close-on-click-modal="false"
    >
      <el-scrollbar class="dialog-body-scroll" max-height="60vh">
        <el-form label-position="top">
          <el-form-item label="优惠券名称">
            <el-input v-model="form.name" maxlength="100" placeholder="例如：午餐满减券" />
          </el-form-item>
          <div class="form-row three">
            <el-form-item label="优惠金额（元）">
              <el-input-number v-model="form.amountYuan" :min="0.01" :precision="2" :step="1" controls-position="right" />
            </el-form-item>
            <el-form-item label="使用门槛（元，0 无门槛）">
              <el-input-number v-model="form.minOrderYuan" :min="0" :precision="2" :step="1" controls-position="right" />
            </el-form-item>
            <el-form-item label="每人限领（张）">
              <el-input-number v-model="form.perUserLimit" :min="1" :max="100" :step="1" controls-position="right" />
            </el-form-item>
          </div>
          <div class="form-row three">
            <el-form-item label="发放总量（0 表示不限量）">
              <el-input-number v-model="form.totalQuantity" :min="0" :max="1000000" :step="10" controls-position="right" />
            </el-form-item>
            <el-form-item label="开始时间（留空立即生效）">
              <el-date-picker
                v-model="form.starts_at"
                type="datetime"
                value-format="YYYY-MM-DD HH:mm:ss"
                placeholder="立即生效"
                style="width: 100%"
              />
            </el-form-item>
            <el-form-item label="结束时间（留空长期有效）">
              <el-date-picker
                v-model="form.ends_at"
                type="datetime"
                value-format="YYYY-MM-DD HH:mm:ss"
                placeholder="长期有效"
                style="width: 100%"
              />
            </el-form-item>
          </div>
          <el-form-item label="启用状态">
            <el-switch v-model="form.status" :active-value="1" :inactive-value="0" active-text="启用" inactive-text="停用" />
          </el-form-item>
          <p class="form-hint">
            优惠金额会直接抵扣订单金额，但订单实付至少保留 ¥0.01；若顾客取消、订单超时关闭或全额退款，优惠券会自动返还。
          </p>
        </el-form>
      </el-scrollbar>
      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="save">
          {{ editingCoupon ? '保存优惠券' : '创建优惠券' }}
        </el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.coupons-page {
  display: grid;
  gap: var(--space-5);
}

.page-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-5);
}

.page-heading h2 {
  margin: 0;
  font-family: var(--font-sans);
  font-size: clamp(28px, 3vw, 38px);
  letter-spacing: -0.02em;
}

.heading-desc {
  max-width: 700px;
  margin: var(--space-2) 0 0;
  color: var(--ink-soft);
  font-size: 13px;
  line-height: 1.7;
}

.heading-tools {
  display: flex;
  gap: var(--space-2);
}

.filter-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-4);
}

.total-note {
  color: var(--ink-soft);
  font-size: 12px;
  white-space: nowrap;
}

.error-box {
  margin: 0;
  padding: var(--space-3) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 10px;
  color: var(--brand-dark);
  background: var(--brand-soft);
  font-size: 13px;
}

.coupon-list {
  display: grid;
  gap: var(--space-3);
}

.coupon-card {
  display: flex;
  align-items: center;
  gap: var(--space-5);
  padding: var(--space-4) var(--space-5);
  border: 1px solid var(--line);
  border-radius: 15px;
  background: rgba(255, 253, 249, 0.94);
  box-shadow: var(--shadow-sm);
}

.coupon-card.inactive {
  background: var(--paper);
}

.coupon-ticket {
  display: grid;
  width: 112px;
  flex: 0 0 auto;
  justify-items: center;
  gap: var(--space-1);
  padding: var(--space-4) var(--space-2);
  border-right: 1px dashed var(--line);
  color: var(--danger);
}

.ticket-amount {
  font-family: var(--font-sans);
  font-size: 28px;
  font-weight: 700;
  line-height: 1.1;
}

.ticket-threshold {
  color: var(--ink-muted);
  font-size: var(--text-xs);
  white-space: nowrap;
}

.coupon-main {
  display: grid;
  min-width: 0;
  flex: 1;
  gap: var(--space-2);
}

.coupon-title-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: var(--space-2);
}

.coupon-title-row h3 {
  margin: 0;
  color: var(--ink);
  font-family: var(--font-sans);
  font-size: 20px;
}

.type-tag,
.status-pill {
  padding: 3px var(--space-2);
  border-radius: 5px;
  font-size: var(--text-xs);
}

.type-tag {
  color: var(--danger);
  background: var(--accent-soft);
}

.status-pill.on {
  color: var(--brand);
  background: var(--brand-soft);
}

.status-pill.off {
  color: var(--ink-muted);
  background: var(--paper);
}

.coupon-meta {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-1) var(--space-4);
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.coupon-actions {
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  gap: var(--space-2);
}

.list-shell {
  min-height: 280px;
}

.list-state-enter-active,
.list-state-leave-active {
  transition:
    opacity 0.18s ease,
    transform 0.18s ease;
}

.list-state-enter-from,
.list-state-leave-to {
  opacity: 0;
  transform: translateY(6px);
}

.state-panel {
  display: grid;
  min-height: 280px;
  align-content: center;
  justify-items: center;
  gap: var(--space-2);
  padding: var(--space-10) var(--space-5);
  border: 1px dashed var(--line);
  border-radius: 15px;
  color: var(--ink-muted);
  background: rgba(255, 253, 249, 0.66);
  font-size: 13px;
  text-align: center;
  box-sizing: border-box;
}

.state-mark {
  display: grid;
  width: 50px;
  height: 50px;
  place-items: center;
  border-radius: 50%;
  color: var(--accent);
  background: var(--accent-soft);
}

.state-panel strong {
  color: var(--ink-soft);
  font-size: 14px;
}

.state-panel p {
  margin: 0;
  font-size: 12px;
}

.form-row {
  display: grid;
  gap: var(--space-3);
}

.form-row.three {
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.form-row :deep(.el-input-number) {
  width: 100%;
}

.form-hint {
  margin: 0;
  padding: var(--space-2) var(--space-3);
  border-left: 2px solid var(--accent);
  border-radius: 0 7px 7px 0;
  color: var(--ink-soft);
  background: var(--accent-soft);
  font-size: 12px;
  line-height: 1.75;
}

@media (prefers-reduced-motion: reduce) {
  .list-state-enter-active,
  .list-state-leave-active {
    transition: none;
  }
}

@media (max-width: 900px) {
  .coupon-card {
    align-items: flex-start;
    flex-wrap: wrap;
  }

  .coupon-main {
    min-width: 240px;
  }

  .coupon-actions {
    width: 100%;
    justify-content: flex-end;
  }
}

@media (max-width: 720px) {
  .page-heading,
  .filter-row {
    align-items: flex-start;
    flex-direction: column;
  }

  .form-row.three {
    grid-template-columns: 1fr;
  }

  .heading-tools {
    align-self: stretch;
  }
}
</style>
