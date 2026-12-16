<script setup lang="ts">
import { ref, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { fetchPrintJobs, retryPrintJob } from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type { Pagination, PrintJob } from '@/types/admin'
import { formatDateTime } from '@/utils/format'

type StatusFilter = 'ALL' | '0' | '1' | '2'
type TypeFilter = 'ALL' | '1' | '2'

const auth = useAuthStore()
const jobs = ref<PrintJob[]>([])
const pagination = ref<Pagination>({
  current_page: 1,
  per_page: 20,
  total: 0,
  last_page: 1,
})
const statusFilter = ref<StatusFilter>('ALL')
const typeFilter = ref<TypeFilter>('ALL')
const loading = ref(false)
const errorMessage = ref('')
const retryingId = ref<number | null>(null)
const statusTabs: Array<{ key: StatusFilter; label: string }> = [
  { key: 'ALL', label: '全部任务' },
  { key: '0', label: '待打印' },
  { key: '2', label: '打印失败' },
  { key: '1', label: '打印成功' },
]

function statusTone(status: number): string {
  return status === 0 ? 'pending' : status === 1 ? 'success' : 'failed'
}

function jobTone(job: PrintJob): string {
  return job.job_type === 1 ? 'kitchen' : 'front'
}

async function load(page = 1) {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    const result = await fetchPrintJobs({
      store_id: storeId,
      status: statusFilter.value === 'ALL' ? undefined : Number(statusFilter.value),
      job_type: typeFilter.value === 'ALL' ? undefined : Number(typeFilter.value),
      page,
      per_page: pagination.value.per_page,
    })
    jobs.value = result.items
    pagination.value = result.pagination
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '打印任务加载失败'
  } finally {
    loading.value = false
  }
}

function changeStatus(status: StatusFilter) {
  if (statusFilter.value === status) {
    return
  }

  statusFilter.value = status
  void load(1)
}

async function retry(job: PrintJob) {
  if (retryingId.value !== null) {
    return
  }

  retryingId.value = job.id

  try {
    await retryPrintJob(job.id)
    ElMessage.success(`打印任务 #${job.id} 已重新排队`)
    await load(pagination.value.current_page)
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '打印任务重试失败')
  } finally {
    retryingId.value = null
  }
}

watch(
  () => auth.currentStoreId,
  () => {
    jobs.value = []
    statusFilter.value = 'ALL'
    typeFilter.value = 'ALL'
    pagination.value.current_page = 1
    void load(1)
  },
  { immediate: true },
)
</script>

<template>
  <div class="print-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">KITCHEN / PRINTING</p>
        <h2>打印任务</h2>
        <p class="heading-desc">
          后厨单与前台小票统一列出。失败任务会按指数退避自动重试，也可以在这里立即重新排队。
        </p>
      </div>
      <el-button :loading="loading" @click="load(pagination.current_page)">刷新任务</el-button>
    </section>

    <div class="filter-row">
      <div class="status-tabs" role="tablist" aria-label="打印状态筛选">
        <button
          v-for="tab in statusTabs"
          :key="tab.key"
          type="button"
          class="status-tab"
          :class="{ active: statusFilter === tab.key }"
          @click="changeStatus(tab.key)"
        >
          {{ tab.label }}
        </button>
      </div>
      <div class="type-tools">
        <span class="total-note">共 {{ pagination.total }} 条</span>
        <el-select v-model="typeFilter" size="small" class="type-select" @change="load(1)">
          <el-option label="全部类型" value="ALL" />
          <el-option label="后厨单" value="1" />
          <el-option label="前台小票" value="2" />
        </el-select>
      </div>
    </div>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <div v-if="loading && jobs.length === 0" class="state-panel">正在读取打印任务…</div>
    <div v-else-if="jobs.length === 0" class="state-panel">
      <span class="state-mark">印</span>
      <strong>当前筛选下没有打印任务</strong>
      <p>订单支付成功后会自动生成后厨单与前台小票。</p>
    </div>
    <div v-else v-loading="loading" class="job-list">
      <article v-for="job in jobs" :key="job.id" class="job-card">
        <div class="job-main">
          <div class="job-title-row">
            <span class="job-type" :class="jobTone(job)">{{ job.job_type_label }}</span>
            <span class="job-id">#{{ job.id }}</span>
            <span class="status-pill" :class="statusTone(job.status)">{{ job.status_label }}</span>
          </div>
          <span class="job-order">订单 {{ job.order_no || '—' }}</span>
          <div class="job-meta">
            <span>创建 {{ formatDateTime(job.created_at) }}</span>
            <span>已重试 {{ job.retry_count }} 次</span>
            <span v-if="job.printer_id">打印机 {{ job.printer_id }}</span>
          </div>
          <p v-if="job.last_error" class="job-error">最近错误 · {{ job.last_error }}</p>
          <p v-if="job.next_retry_at" class="job-next">下次自动重试 {{ formatDateTime(job.next_retry_at) }}</p>
        </div>
        <el-button
          size="small"
          :type="job.status === 2 ? 'primary' : 'default'"
          :loading="retryingId === job.id"
          @click="retry(job)"
        >
          {{ job.status === 0 ? '立即处理' : '重新打印' }}
        </el-button>
      </article>
    </div>

    <div v-if="pagination.last_page > 1" class="pagination-bar">
      <el-button
        :disabled="pagination.current_page <= 1"
        @click="load(pagination.current_page - 1)"
      >
        上一页
      </el-button>
      <span>第 {{ pagination.current_page }} / {{ pagination.last_page }} 页</span>
      <el-button
        :disabled="pagination.current_page >= pagination.last_page"
        @click="load(pagination.current_page + 1)"
      >
        下一页
      </el-button>
    </div>
  </div>
</template>

<style scoped>
.print-page {
  display: grid;
  gap: 20px;
}

.page-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 20px;
}

.page-heading h2 {
  margin: 0;
  font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;
  font-size: clamp(28px, 3vw, 38px);
  letter-spacing: -0.02em;
}

.heading-desc {
  max-width: 680px;
  margin: 10px 0 0;
  color: #887668;
  font-size: 13px;
  line-height: 1.8;
}

.filter-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 15px;
}

.status-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  padding: 5px;
  border: 1px solid #e8ddd1;
  border-radius: 12px;
  background: #f0e8de;
}

.status-tab {
  padding: 8px 14px;
  border: 0;
  border-radius: 8px;
  color: #826f60;
  background: transparent;
  font-size: 12px;
  cursor: pointer;
}

.status-tab.active {
  color: #9b421f;
  background: #fffaf3;
  box-shadow: 0 2px 8px rgba(90, 55, 30, 0.08);
  font-weight: 600;
}

.type-tools {
  display: flex;
  align-items: center;
  gap: 12px;
}

.total-note {
  color: #927f70;
  font-size: 12px;
  white-space: nowrap;
}

.type-select {
  width: 116px;
}

.error-box {
  margin: 0;
  padding: 12px 16px;
  border: 1px solid #f0cabc;
  border-radius: 10px;
  color: #aa4627;
  background: #fff4ec;
  font-size: 13px;
}

.job-list {
  display: grid;
  gap: 13px;
}

.job-card {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 20px;
  padding: 20px 22px;
  border: 1px solid #e9ded2;
  border-radius: 15px;
  background: rgba(255, 253, 249, 0.94);
  box-shadow: 0 8px 20px rgba(70, 50, 36, 0.03);
}

.job-main {
  display: grid;
  min-width: 0;
  gap: 9px;
}

.job-title-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
}

.job-type {
  padding: 4px 8px;
  border-radius: 5px;
  color: #9a4825;
  background: #ffeadb;
  font-size: 11px;
  font-weight: 600;
}

.job-type.front {
  color: #486779;
  background: #e9f1f5;
}

.job-id {
  color: #9f8a78;
  font-family: ui-monospace, Consolas, monospace;
  font-size: 11px;
}

.status-pill {
  padding: 4px 8px;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 600;
}

.status-pill.pending {
  color: #8a6317;
  background: #fff2ce;
}

.status-pill.success {
  color: #3e7056;
  background: #e8f3eb;
}

.status-pill.failed {
  color: #a34527;
  background: #ffe9df;
}

.job-order {
  color: #49372a;
  font-size: 13px;
  font-weight: 600;
}

.job-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 15px;
  color: #9d8b7c;
  font-size: 11px;
}

.job-error {
  margin: 0;
  padding: 8px 10px;
  border-left: 2px solid #e19a77;
  border-radius: 0 6px 6px 0;
  color: #a34f2c;
  background: #fff3e9;
  font-size: 11px;
  line-height: 1.6;
}

.job-next {
  margin: 0;
  color: #8e765e;
  font-size: 11px;
}

.state-panel {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 64px 20px;
  border: 1px dashed #e4d6c5;
  border-radius: 15px;
  color: #958274;
  background: rgba(255, 253, 249, 0.66);
  font-size: 13px;
  text-align: center;
}

.state-mark {
  display: grid;
  width: 50px;
  height: 50px;
  place-items: center;
  border-radius: 50%;
  color: #ca9b78;
  background: #fff1e2;
  font-family: Georgia, serif;
  font-size: 20px;
}

.state-panel strong {
  color: #6f5b4b;
  font-size: 14px;
}

.state-panel p {
  margin: 0;
  font-size: 12px;
}

.pagination-bar {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 14px;
  color: #8e7a6a;
  font-size: 12px;
}

@media (max-width: 720px) {
  .page-heading,
  .filter-row {
    align-items: flex-start;
    flex-direction: column;
  }

  .job-card {
    flex-direction: column;
  }
}
</style>
