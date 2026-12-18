<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
  ElAvatar,
  ElButton,
  ElDialog,
  ElForm,
  ElFormItem,
  ElInput,
  ElInputNumber,
  ElMessage,
  ElPagination,
  ElScrollbar,
  ElTable,
  ElTableColumn,
} from 'element-plus'
import { adjustStoreStoredValue, fetchStoreMembers } from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type { StoreMember } from '@/types/admin'
import { formatDateTime, formatMoney } from '@/utils/format'

const auth = useAuthStore()
const members = ref<StoreMember[]>([])
const total = ref(0)
const page = ref(1)
const perPage = 10
const keyword = ref('')
const loading = ref(false)
const errorMessage = ref('')
const dialogVisible = ref(false)
const editingMember = ref<StoreMember | null>(null)
const amountYuan = ref<number | undefined>(500)
const remark = ref('')
const saving = ref(false)

const previewBalance = computed(() => {
  const current = editingMember.value?.stored_value_balance ?? 0
  const delta = Math.round((amountYuan.value ?? 0) * 100)

  return current + delta
})

async function load() {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    const result = await fetchStoreMembers(storeId, {
      page: page.value,
      per_page: perPage,
      ...(keyword.value.trim() ? { keyword: keyword.value.trim() } : {}),
    })
    members.value = result.items
    total.value = result.total
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '会员列表加载失败'
  } finally {
    loading.value = false
  }
}

function search() {
  page.value = 1
  void load()
}

function resetSearch() {
  keyword.value = ''
  page.value = 1
  void load()
}

function openAdjust(rawMember: unknown) {
  const member = rawMember as StoreMember
  editingMember.value = member
  amountYuan.value = 500
  remark.value = ''
  dialogVisible.value = true
}

async function submitAdjust() {
  if (saving.value || !editingMember.value) {
    return
  }

  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  const delta = Math.round((amountYuan.value ?? 0) * 100)
  if (delta === 0) {
    ElMessage.warning('调整金额不能为 0')
    return
  }

  if (previewBalance.value < 0) {
    ElMessage.warning('调减金额不能超过当前储值余额')
    return
  }

  saving.value = true

  try {
    await adjustStoreStoredValue(
      storeId,
      editingMember.value.user_id,
      delta,
      remark.value.trim() || undefined,
    )
    ElMessage.success('会员储值已调整')
    dialogVisible.value = false
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '储值调整失败')
  } finally {
    saving.value = false
  }
}

function changePage(nextPage: number) {
  page.value = nextPage
  void load()
}

function memberName(rawMember: unknown): string {
  const member = rawMember as StoreMember
  return member.nickname || member.name || `会员 #${member.user_id}`
}

watch(
  () => auth.currentStoreId,
  () => {
    page.value = 1
    members.value = []
    void load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="members-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">MEMBERS / STORED VALUE</p>
        <h2>会员储值</h2>
        <p class="heading-desc">
          查看会员积分与储值余额，支持前台收款后人工充值或修正余额；顾客下单时可直接使用储值余额抵扣。
        </p>
      </div>
      <el-button :loading="loading" @click="load">刷新</el-button>
    </section>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <section class="toolbar">
      <el-input
        v-model="keyword"
        placeholder="搜索昵称 / 姓名 / 手机号"
        clearable
        maxlength="100"
        class="keyword-input"
        @keyup.enter="search"
        @clear="search"
      />
      <el-button type="primary" @click="search">搜索</el-button>
      <el-button @click="resetSearch">重置</el-button>
      <span class="total-note">共 {{ total }} 位会员</span>
    </section>

    <section class="table-panel">
      <el-table v-if="members.length > 0" v-loading="loading" :data="members" stripe>
        <el-table-column label="会员" min-width="190">
          <template #default="{ row }">
            <div class="member-cell">
              <el-avatar :size="34" :src="row.avatar_url || undefined">
                {{ memberName(row).slice(0, 1) }}
              </el-avatar>
              <div>
                <strong>{{ memberName(row) }}</strong>
                <span v-if="row.name && row.nickname" class="member-real-name">{{ row.name }}</span>
              </div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="手机号" min-width="125">
          <template #default="{ row }">{{ row.phone || '—' }}</template>
        </el-table-column>
        <el-table-column label="积分" width="100" align="right">
          <template #default="{ row }">{{ row.points }}</template>
        </el-table-column>
        <el-table-column label="储值余额" width="130" align="right">
          <template #default="{ row }">
            <strong class="balance-value">{{ formatMoney(row.stored_value_balance) }}</strong>
          </template>
        </el-table-column>
        <el-table-column label="累计充入" width="130" align="right">
          <template #default="{ row }">{{ formatMoney(row.lifetime_stored_value) }}</template>
        </el-table-column>
        <el-table-column label="最近变动" width="155">
          <template #default="{ row }">
            {{ row.updated_at ? formatDateTime(row.updated_at) : '—' }}
          </template>
        </el-table-column>
        <el-table-column label="操作" width="112" fixed="right">
          <template #default="{ row }">
            <el-button size="small" type="primary" plain @click="openAdjust(row)">调整储值</el-button>
          </template>
        </el-table-column>
      </el-table>
      <div v-else-if="loading" class="state-panel">正在读取会员…</div>
      <div v-else class="state-panel">
        {{ keyword.trim() ? '没有找到匹配的会员，试试其他关键词。' : '还没有会员账户；顾客首次消费获得积分或人工充值后会出现在这里。' }}
      </div>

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
      v-model="dialogVisible"
      title="调整会员储值"
      width="min(500px, 94vw)"
      align-center
      :close-on-click-modal="false"
    >
      <template v-if="editingMember">
        <el-scrollbar class="dialog-body-scroll" max-height="60vh">
          <div class="member-summary">
            <div>
              <strong>{{ memberName(editingMember) }}</strong>
              <span>积分 {{ editingMember.points }}</span>
            </div>
            <div class="summary-balance">
              <span>当前储值余额</span>
              <strong>{{ formatMoney(editingMember.stored_value_balance) }}</strong>
            </div>
          </div>

          <el-form label-position="top">
            <el-form-item label="调整金额（元，正数为充值，负数为扣减）">
              <el-input-number
                v-model="amountYuan"
                :precision="2"
                :step="100"
                :min="-1000000"
                :max="1000000"
                controls-position="right"
                style="width: 100%"
              />
            </el-form-item>
            <el-form-item label="备注（选填）">
              <el-input
                v-model="remark"
                maxlength="255"
                placeholder="例如：前台现金充值 / 赠送 / 余额修正"
              />
            </el-form-item>
          </el-form>
          <div class="preview-line" :class="{ danger: previewBalance < 0 }">
            <span>调整后余额</span>
            <strong>{{ formatMoney(previewBalance) }}</strong>
          </div>
          <p class="dialog-hint">
            人工充值仅记录到本门店的储值余额；储值可在顾客结算时抵扣，取消、超时或退款会原路返还到余额。当前不包含微信在线充值。
          </p>
        </el-scrollbar>
      </template>
      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="submitAdjust">确认调整</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.members-page {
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
  font-size: clamp(28px, 3vw, 38px);
  letter-spacing: -0.02em;
}

.heading-desc {
  max-width: 760px;
  margin: var(--space-2) 0 0;
  color: var(--ink-soft);
  font-size: 13px;
  line-height: 1.7;
}

.error-box {
  margin: 0;
  padding: var(--space-3) var(--space-4);
  border: 1px solid #f0cabc;
  border-radius: 10px;
  color: #aa4627;
  background: #fff4ec;
  font-size: 13px;
}

.toolbar {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: var(--space-2);
  padding: var(--space-4) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 14px;
  background: var(--surface);
}

.keyword-input {
  width: min(320px, 100%);
}

.total-note {
  margin-left: auto;
  color: var(--ink-muted);
  font-size: 12px;
  white-space: nowrap;
}

.table-panel {
  padding: var(--space-4) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 16px;
  background: var(--surface);
}

.member-cell {
  display: flex;
  align-items: center;
  gap: var(--space-2);
}

.member-cell strong {
  color: var(--ink);
  font-size: 13px;
}

.member-real-name {
  display: block;
  margin-top: 2px;
  color: var(--ink-muted);
  font-size: 12px;
}

.balance-value {
  color: var(--brand);
  font-size: 14px;
}

.state-panel {
  padding: var(--space-9) var(--space-5);
  border: 1px dashed var(--line);
  border-radius: 12px;
  color: var(--ink-soft);
  font-size: 13px;
  text-align: center;
}

.pagination-row {
  display: flex;
  justify-content: flex-end;
  padding-top: var(--space-4);
}

.member-summary {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-4);
  margin-bottom: var(--space-4);
  padding: var(--space-3) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 12px;
  background: var(--paper);
}

.member-summary strong {
  display: block;
  color: var(--ink);
  font-size: 15px;
}

.member-summary span {
  display: block;
  margin-top: var(--space-1);
  color: var(--ink-soft);
  font-size: 12px;
}

.summary-balance {
  text-align: right;
}

.summary-balance strong {
  color: var(--brand);
  font-size: 20px;
}

.preview-line {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: var(--space-3) var(--space-3);
  border-radius: 10px;
  color: var(--brand);
  background: var(--brand-soft);
  font-size: 13px;
}

.preview-line strong {
  font-size: 20px;
}

.preview-line.danger {
  color: #b42318;
  background: #fff0ee;
}

.dialog-hint {
  margin: var(--space-3) 0 0;
  color: var(--ink-soft);
  font-size: 12px;
  line-height: 1.8;
}

@media (max-width: 680px) {
  .page-heading {
    align-items: flex-start;
    flex-direction: column;
  }

  .total-note {
    width: 100%;
    margin-left: 0;
  }
}
</style>
