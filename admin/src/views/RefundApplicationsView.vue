<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
  ElButton,
  ElDialog,
  ElInput,
  ElMessage,
  ElMessageBox,
  ElPagination,
  ElScrollbar,
  ElTable,
  ElTableColumn,
} from 'element-plus'
import {
  approveRefundApplication,
  fetchRefundApplications,
  rejectRefundApplication,
} from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type { RefundApplication } from '@/types/admin'
import { formatDateTime, formatMoney } from '@/utils/format'

type FilterKey = 'pending' | 'approved' | 'rejected' | 'all'

const statusTabs: Array<{ key: FilterKey; label: string; value?: number }> = [
  { key: 'pending', label: '待处理', value: 0 },
  { key: 'approved', label: '已同意', value: 1 },
  { key: 'rejected', label: '已拒绝', value: 2 },
  { key: 'all', label: '全部' },
]

const auth = useAuthStore()
const applications = ref<RefundApplication[]>([])
const total = ref(0)
const page = ref(1)
const perPage = 10
const statusFilter = ref<FilterKey>('pending')
const loading = ref(false)
const errorMessage = ref('')
const actionId = ref<number | null>(null)
const rejectDialogVisible = ref(false)
const rejectingApplication = ref<RefundApplication | null>(null)
const rejectNote = ref('')

const activeTabIndex = computed(() =>
  Math.max(0, statusTabs.findIndex((tab) => tab.key === statusFilter.value)),
)

async function load() {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    const status = statusTabs.find((tab) => tab.key === statusFilter.value)?.value
    const result = await fetchRefundApplications(storeId, {
      page: page.value,
      per_page: perPage,
      ...(status !== undefined ? { status } : {}),
    })
    applications.value = result.items
    total.value = result.total
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '退款申请加载失败'
  } finally {
    loading.value = false
  }
}

function changeFilter(key: FilterKey) {
  if (statusFilter.value === key) {
    return
  }

  statusFilter.value = key
  page.value = 1
  applications.value = []
  void load()
}

function changePage(nextPage: number) {
  page.value = nextPage
  void load()
}

function statusTone(status: number): string {
  return status === 0 ? 'pending' : status === 1 ? 'approved' : 'rejected'
}

function userLabel(row: unknown): string {
  const application = row as RefundApplication
  return application.user.nickname || application.user.name || `用户 #${application.user.id ?? '—'}`
}

async function approveRow(row: unknown) {
  const application = row as RefundApplication

  if (actionId.value !== null) {
    return
  }

  try {
    await ElMessageBox.confirm(
      `确认同意顾客的退款申请吗？将立即发起 ¥${(application.order?.paid_amount ?? 0) / 100} 的全额退款，订单进入退款中。`,
      '同意退款申请',
      {
        confirmButtonText: '同意并退款',
        cancelButtonText: '取消',
        type: 'warning',
        closeOnClickModal: false,
      },
    )
  } catch {
    return
  }

  actionId.value = application.id

  try {
    await approveRefundApplication(application.id)
    ElMessage.success('已同意退款，退款已提交')
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '同意退款失败，请稍后重试')
  } finally {
    actionId.value = null
  }
}

function openRejectRow(row: unknown) {
  rejectingApplication.value = row as RefundApplication
  rejectNote.value = ''
  rejectDialogVisible.value = true
}

async function submitReject() {
  if (actionId.value !== null || !rejectingApplication.value) {
    return
  }

  const note = rejectNote.value.trim()
  if (!note) {
    ElMessage.warning('请填写拒绝原因')
    return
  }

  actionId.value = rejectingApplication.value.id

  try {
    await rejectRefundApplication(rejectingApplication.value.id, note)
    rejectDialogVisible.value = false
    ElMessage.success('已拒绝退款申请')
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '拒绝退款失败，请稍后重试')
  } finally {
    actionId.value = null
  }
}

function timeText(value: string | null): string {
  return value ? formatDateTime(value) : '—'
}

watch(
  () => auth.currentStoreId,
  () => {
    page.value = 1
    statusFilter.value = 'pending'
    applications.value = []
    void load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="refund-applications-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">ORDERS / REFUND REQUESTS</p>
        <h2>退款申请</h2>
        <p class="heading-desc">
          审核顾客提交的退款申请。同意后会调用现有全额退款流程并原路退回；拒绝需要填写原因供顾客查看。
        </p>
      </div>
      <el-button :loading="loading" @click="load">刷新</el-button>
    </section>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <div class="filter-row">
      <div
        class="status-tabs"
        role="tablist"
        aria-label="退款申请状态筛选"
        :style="{ '--tab-count': statusTabs.length, '--tab-active': activeTabIndex }"
      >
        <button
          v-for="tab in statusTabs"
          :key="tab.key"
          type="button"
          role="tab"
          class="status-tab"
          :class="{ active: statusFilter === tab.key }"
          @click="changeFilter(tab.key)"
        >
          {{ tab.label }}
        </button>
      </div>
      <span class="total-note">共 {{ total }} 条</span>
    </div>

    <section class="table-panel">
      <div v-if="loading && applications.length === 0" class="state-panel">正在读取退款申请…</div>
      <div v-else-if="applications.length === 0" class="state-panel">
        {{ statusFilter === 'pending' ? '当前没有待处理的退款申请' : '没有符合条件的退款申请' }}
      </div>
      <el-table v-else v-loading="loading" :data="applications" stripe>
        <el-table-column label="申请时间" width="150">
          <template #default="{ row }">{{ timeText(row.created_at) }}</template>
        </el-table-column>
        <el-table-column label="顾客" min-width="130">
          <template #default="{ row }">
            <strong>{{ userLabel(row) }}</strong>
            <span v-if="row.user.phone" class="sub-line">{{ row.user.phone }}</span>
          </template>
        </el-table-column>
        <el-table-column label="订单" min-width="170">
          <template #default="{ row }">
            <strong class="order-no">{{ row.order_no || '—' }}</strong>
            <span class="sub-line">
              {{ row.order?.status_label || '—' }} · 实付 {{ formatMoney(row.order?.paid_amount ?? 0) }}
            </span>
          </template>
        </el-table-column>
        <el-table-column label="退款理由" min-width="200">
          <template #default="{ row }">
            <p class="reason-cell">{{ row.reason }}</p>
          </template>
        </el-table-column>
        <el-table-column label="状态" width="118">
          <template #default="{ row }">
            <span class="refund-status" :class="statusTone(row.status)">{{ row.status_label }}</span>
          </template>
        </el-table-column>
        <el-table-column label="审核" min-width="160">
          <template #default="{ row }">
            <template v-if="row.status === 0">
              <div class="action-row">
                <el-button
                  size="small"
                  type="primary"
                  :loading="actionId === row.id"
                  @click="approveRow(row)"
                >
                  同意退款
                </el-button>
                <el-button size="small" type="danger" plain @click="openRejectRow(row)">
                  拒绝
                </el-button>
              </div>
            </template>
            <template v-else>
              <span class="sub-line">{{ row.reviewed_by?.name || '—' }} · {{ timeText(row.reviewed_at) }}</span>
              <span v-if="row.review_note" class="sub-line review-note">{{ row.review_note }}</span>
            </template>
          </template>
        </el-table-column>
      </el-table>

      <div v-if="total > perPage" class="pagination-row">
        <el-pagination
          background
          layout="prev, pager, next"
          :current-page="page"
          :page-size="perPage"
          :total="total"
          @current-change="changePage"
        />
      </div>
    </section>

    <el-dialog
      v-model="rejectDialogVisible"
      title="拒绝退款申请"
      width="min(520px, 94vw)"
      align-center
      :close-on-click-modal="false"
    >
      <template v-if="rejectingApplication">
        <el-scrollbar class="dialog-body-scroll" max-height="60vh">
          <div class="reject-summary">
            <div>
              <strong>{{ userLabel(rejectingApplication) }}</strong>
              <span>订单 {{ rejectingApplication.order_no || '—' }}</span>
            </div>
            <span class="refund-status pending">{{ formatMoney(rejectingApplication.order?.paid_amount ?? 0) }}</span>
          </div>
          <p class="reject-reason"><span>顾客退款理由</span>{{ rejectingApplication.reason }}</p>
          <el-input
            v-model="rejectNote"
            type="textarea"
            :rows="4"
            maxlength="255"
            show-word-limit
            placeholder="请填写拒绝原因，顾客会在退款申请中看到"
          />
        </el-scrollbar>
      </template>
      <template #footer>
        <el-button @click="rejectDialogVisible = false">取消</el-button>
        <el-button type="danger" :loading="actionId !== null" @click="submitReject">确认拒绝</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.refund-applications-page {
  display: grid;
  gap: var(--page-gap);
}

.table-panel {
  padding: var(--card-padding-compact);
  border: 1px solid var(--line);
  border-radius: var(--radius-lg);
  background: var(--surface);
}

.sub-line {
  display: block;
  margin-top: var(--space-1);
  color: var(--ink-muted);
  font-size: var(--text-xs);
  line-height: 1.5;
}

.order-no {
  color: var(--ink);
  font-size: var(--text-sm);
  overflow-wrap: anywhere;
}

.reason-cell {
  margin: 0;
  color: var(--ink-soft);
  font-size: var(--text-sm);
  line-height: 1.65;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.review-note {
  color: var(--ink-soft);
}

.refund-status {
  display: inline-flex;
  align-items: center;
  padding: var(--space-1) var(--space-2);
  border-radius: 999px;
  font-size: var(--text-xs);
  font-weight: 600;
  line-height: 1.4;
  white-space: nowrap;
}

.refund-status.pending {
  color: var(--accent-dark);
  background: var(--accent-soft);
}

.refund-status.approved {
  color: var(--success);
  background: var(--success-soft);
}

.refund-status.rejected {
  color: var(--danger);
  background: var(--danger-soft);
}

.action-row {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}

.reject-summary {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-4);
  padding: var(--space-3);
  border: 1px solid var(--line);
  border-radius: var(--radius-md);
  background: var(--paper);
}

.reject-summary strong {
  display: block;
  color: var(--ink);
  font-size: var(--text-md);
}

.reject-summary span.sub-line,
.reject-summary > div > span {
  display: block;
  margin-top: var(--space-1);
  color: var(--ink-muted);
  font-size: var(--text-xs);
}

.reject-reason {
  margin: var(--space-4) 0;
  color: var(--ink-soft);
  font-size: var(--text-sm);
  line-height: 1.7;
  white-space: pre-wrap;
}

.reject-reason span {
  display: block;
  margin-bottom: var(--space-1);
  color: var(--ink-muted);
  font-size: var(--text-xs);
}
</style>
