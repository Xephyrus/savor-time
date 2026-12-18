<script setup lang="ts">
import { reactive, ref, watch } from 'vue'
import { Plus, User } from '@element-plus/icons-vue'
import {
  ElButton,
  ElDialog,
  ElForm,
  ElFormItem,
  ElIcon,
  ElInput,
  ElMessage,
  ElMessageBox,
  ElOption,
  ElScrollbar,
  ElSelect,
  ElSwitch,
} from 'element-plus'
import {
  createStoreStaff,
  deleteStoreStaff,
  fetchStoreStaff,
  updateStoreStaff,
} from '@/api/admin'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import type { StoreRoleKey, StoreStaffMember } from '@/types/admin'

interface NewStaffForm {
  name: string
  email: string
  password: string
  role: StoreRoleKey
}

const roleOptions: Array<{ value: StoreRoleKey; label: string; hint: string }> = [
  { value: 'owner', label: '门店所有者', hint: '拥有门店全部权限，包括员工管理' },
  { value: 'manager', label: '店长', hint: '订单、桌台、菜单、经营报表；不能管理员工' },
  { value: 'cashier', label: '收银 / 前台', hint: '订单处理、桌台与清台；不能退款或改菜单' },
  { value: 'kitchen', label: '后厨', hint: '查看订单、制作出餐与打印任务' },
]

const auth = useAuthStore()
const staff = ref<StoreStaffMember[]>([])
const loading = ref(false)
const errorMessage = ref('')
const updatingId = ref<number | null>(null)
const dialogVisible = ref(false)
const creating = ref(false)
const form = reactive<NewStaffForm>({
  name: '',
  email: '',
  password: '',
  role: 'cashier',
})

function roleHint(role: StoreRoleKey): string {
  return roleOptions.find((option) => option.value === role)?.hint ?? ''
}

async function load() {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    const result = await fetchStoreStaff(storeId)
    staff.value = result.items
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '员工列表加载失败'
  } finally {
    loading.value = false
  }
}

function openCreate() {
  Object.assign(form, {
    name: '',
    email: '',
    password: '',
    role: 'cashier',
  })
  dialogVisible.value = true
}

async function create() {
  if (creating.value) {
    return
  }

  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  if (!form.name.trim() || !form.email.trim()) {
    ElMessage.warning('请填写姓名和登录邮箱')
    return
  }

  if (form.password.length < 8) {
    ElMessage.warning('初始密码至少需要 8 个字符')
    return
  }

  creating.value = true

  try {
    await createStoreStaff({
      store_id: storeId,
      name: form.name.trim(),
      email: form.email.trim(),
      password: form.password,
      role: form.role,
    })
    ElMessage.success('员工已创建，可使用邮箱和初始密码登录')
    dialogVisible.value = false
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '员工创建失败')
  } finally {
    creating.value = false
  }
}

async function updateMember(
  member: StoreStaffMember,
  payload: { role?: StoreRoleKey; status?: number },
) {
  if (updatingId.value !== null) {
    return
  }

  updatingId.value = member.id

  try {
    await updateStoreStaff(member.id, payload)
    ElMessage.success('员工权限已更新')
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '员工权限更新失败')
    await load()
  } finally {
    updatingId.value = null
  }
}

async function onRoleChange(member: StoreStaffMember, value: string | number | boolean) {
  const role = String(value) as StoreRoleKey
  if (role === member.role) {
    return
  }

  await updateMember(member, { role })
}

async function onStatusChange(member: StoreStaffMember, value: string | number | boolean) {
  const status = value ? 1 : 0
  if (status === member.status) {
    return
  }

  await updateMember(member, { status })
}

async function removeMember(member: StoreStaffMember) {
  try {
    await ElMessageBox.confirm(
      `确定移除员工「${member.name || member.email || '未命名'}」吗？移除后该账号将无法进入本门店，但不会删除其历史订单。`,
      '移除员工',
      {
        confirmButtonText: '确认移除',
        cancelButtonText: '取消',
        type: 'warning',
      },
    )
  } catch {
    return
  }

  updatingId.value = member.id

  try {
    await deleteStoreStaff(member.id)
    ElMessage.success('员工已移除')
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '员工移除失败')
  } finally {
    updatingId.value = null
  }
}

watch(
  () => auth.currentStoreId,
  () => {
    staff.value = []
    void load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="staff-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">TEAM / STAFF</p>
        <h2>员工管理</h2>
        <p class="heading-desc">为门店员工分配角色与访问权限，仅门店所有者可以管理员工。</p>
      </div>
      <div class="heading-tools">
        <el-button class="refresh-button" :loading="loading" @click="load">刷新</el-button>
        <el-button type="primary" :icon="Plus" @click="openCreate">新增员工</el-button>
      </div>
    </section>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <div class="info-strip">
      <span class="info-dot"></span>
      <span>角色权限即时生效；停用后员工无法登录当前门店，重新启用即可恢复。</span>
      <span class="info-strong">门店至少保留一名启用中的所有者</span>
    </div>

    <div v-if="loading && staff.length === 0" class="state-panel">正在读取员工…</div>
    <div v-else-if="staff.length === 0" class="state-panel">
      <span class="state-mark" aria-hidden="true"><el-icon :size="22"><User /></el-icon></span>
      <strong>还没有员工账号</strong>
      <p>点击右上角“新增员工”为门店添加第一位伙伴。</p>
    </div>
    <div v-else v-loading="loading" class="staff-list">
      <article v-for="member in staff" :key="member.id" class="staff-card">
        <div class="staff-person">
          <span class="avatar">{{ (member.name || member.email || '员').slice(0, 1) }}</span>
          <div class="person-copy">
            <strong>
              {{ member.name || '未命名员工' }}
              <em v-if="member.is_self">我</em>
            </strong>
            <span>{{ member.email }}</span>
          </div>
        </div>
        <div class="staff-controls">
          <label class="control">
            <span>角色</span>
            <el-select
              :model-value="member.role"
              size="small"
              class="role-select"
              :disabled="updatingId === member.id"
              @change="onRoleChange(member, $event)"
            >
              <el-option
                v-for="option in roleOptions"
                :key="option.value"
                :label="option.label"
                :value="option.value"
              />
            </el-select>
          </label>
          <label class="control status-control">
            <span>状态</span>
            <el-switch
              :model-value="member.status === 1"
              inline-prompt
              active-text="启用"
              inactive-text="停用"
              :loading="updatingId === member.id"
              @change="onStatusChange(member, $event)"
            />
          </label>
          <el-button
            type="danger"
            plain
            size="small"
            :disabled="updatingId === member.id"
            @click="removeMember(member)"
          >
            移除
          </el-button>
        </div>
      </article>
    </div>

    <el-dialog
      v-model="dialogVisible"
      title="新增员工"
      width="min(520px, 94vw)"
      align-center
      :close-on-click-modal="false"
    >
      <el-scrollbar class="dialog-body-scroll" max-height="60vh">
        <el-form label-position="top">
          <div class="form-row">
            <el-form-item label="姓名">
              <el-input v-model="form.name" maxlength="60" placeholder="例如：小王" />
            </el-form-item>
            <el-form-item label="门店角色">
              <el-select v-model="form.role" style="width: 100%">
                <el-option
                  v-for="option in roleOptions"
                  :key="option.value"
                  :label="option.label"
                  :value="option.value"
                />
              </el-select>
            </el-form-item>
          </div>
          <el-form-item label="登录邮箱">
            <el-input v-model="form.email" type="email" autocomplete="off" placeholder="name@example.com" />
          </el-form-item>
          <el-form-item label="初始密码（至少 8 位）">
            <el-input
              v-model="form.password"
              type="password"
              show-password
              autocomplete="new-password"
              placeholder="请为员工设置初始登录密码"
            />
          </el-form-item>
          <p class="role-hint">{{ roleHint(form.role) }}</p>
          <p class="form-note">创建后请将登录邮箱和初始密码安全地告知员工，并提醒其妥善保管。</p>
        </el-form>
      </el-scrollbar>
      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="creating" @click="create">创建员工</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.staff-page {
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
  margin: var(--space-2) 0 0;
  color: var(--ink-soft);
  font-size: 13px;
  line-height: 1.7;
}

.heading-tools {
  display: flex;
  gap: var(--space-2);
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

.info-strip {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  padding: var(--space-3) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 11px;
  color: var(--ink-soft);
  background: var(--accent-soft);
  font-size: 12px;
  line-height: 1.6;
}

.info-dot {
  width: 7px;
  height: 7px;
  flex: 0 0 auto;
  border-radius: 50%;
  background: var(--accent);
}

.info-strong {
  margin-left: auto;
  color: var(--brand-dark);
  font-weight: 600;
  white-space: nowrap;
}

.staff-list {
  display: grid;
  gap: var(--space-3);
}

.staff-card {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-5);
  padding: var(--space-4) var(--space-5);
  border: 1px solid var(--line);
  border-radius: 15px;
  background: rgba(255, 253, 249, 0.94);
  box-shadow: var(--shadow-sm);
}

.staff-person {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: var(--space-3);
}

.avatar {
  display: grid;
  width: 43px;
  height: 43px;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 13px 13px 13px 4px;
  color: var(--brand-dark);
  background: var(--accent-soft);
  font-family: var(--font-sans);
  font-size: 19px;
  font-weight: 700;
}

.person-copy {
  display: grid;
  min-width: 0;
  gap: var(--space-1);
}

.person-copy strong {
  overflow: hidden;
  color: var(--ink);
  font-size: 14px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.person-copy strong em {
  margin-left: var(--space-1);
  padding: 2px var(--space-1);
  border-radius: 4px;
  color: var(--brand-dark);
  background: var(--accent-soft);
  font-size: var(--text-xs);
  font-style: normal;
  font-weight: 500;
}

.person-copy span {
  overflow: hidden;
  color: var(--ink-muted);
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.staff-controls {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--space-3);
}

.control {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  color: var(--ink-muted);
  font-size: var(--text-xs);
  white-space: nowrap;
}

.role-select {
  width: 125px;
}

.state-panel {
  display: grid;
  justify-items: center;
  gap: var(--space-2);
  padding: var(--space-10) var(--space-5);
  border: 1px dashed var(--line);
  border-radius: 15px;
  color: var(--ink-muted);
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
  grid-template-columns: 1fr 1fr;
}

.role-hint {
  margin: 0 0 var(--space-2);
  padding: var(--space-2) var(--space-3);
  border-left: 2px solid var(--accent);
  border-radius: 0 6px 6px 0;
  color: var(--accent-dark);
  background: var(--brand-soft);
  font-size: 12px;
  line-height: 1.7;
}

.form-note {
  margin: 0;
  color: var(--ink-muted);
  font-size: 12px;
  line-height: 1.7;
}

@media (max-width: 900px) {
  .staff-card {
    align-items: flex-start;
    flex-direction: column;
  }

  .staff-controls {
    justify-content: flex-start;
  }

  .info-strip {
    align-items: flex-start;
    flex-wrap: wrap;
  }

  .info-strong {
    margin-left: var(--space-4);
  }
}

@media (max-width: 620px) {
  .page-heading {
    align-items: center;
  }

  .heading-tools {
    flex: 0 0 auto;
    flex-direction: column;
  }

  .form-row {
    grid-template-columns: 1fr;
  }
}
</style>
