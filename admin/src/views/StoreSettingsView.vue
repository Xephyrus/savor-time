<script setup lang="ts">
import { reactive, ref, watch } from 'vue'
import { Plus } from '@element-plus/icons-vue'
import { ElButton, ElDialog, ElForm, ElFormItem, ElInput, ElMessage, ElScrollbar } from 'element-plus'
import {
  createStore,
  fetchStoreProfile,
  updateStoreProfile,
} from '@/api/admin'
import { ApiError } from '@/api/http'
import ImageUploadField from '@/components/ImageUploadField.vue'
import { useAuthStore } from '@/stores/auth'
import type { StoreProfilePayload } from '@/types/admin'

interface ProfileForm {
  name: string
  contact_phone: string
  address: string
  banner_url: string
  business_hours_open: string
  business_hours_close: string
}

const auth = useAuthStore()
const loading = ref(false)
const saving = ref(false)
const creating = ref(false)
const errorMessage = ref('')
const createDialogVisible = ref(false)
const form = reactive<ProfileForm>({
  name: '',
  contact_phone: '',
  address: '',
  banner_url: '',
  business_hours_open: '',
  business_hours_close: '',
})
const createForm = reactive<ProfileForm>({
  name: '',
  contact_phone: '',
  address: '',
  banner_url: '',
  business_hours_open: '10:00',
  business_hours_close: '22:00',
})

function fillForm(
  target: ProfileForm,
  source: Partial<Record<keyof ProfileForm, string | null>>,
) {
  Object.assign(target, {
    name: source.name ?? '',
    contact_phone: source.contact_phone ?? '',
    address: source.address ?? '',
    banner_url: source.banner_url ?? '',
    business_hours_open: source.business_hours_open ?? '',
    business_hours_close: source.business_hours_close ?? '',
  })
}

function buildPayload(target: ProfileForm): StoreProfilePayload | null {
  const open = target.business_hours_open.trim() || null
  const close = target.business_hours_close.trim() || null

  if ((open === null) !== (close === null)) {
    ElMessage.warning('营业开始时间与结束时间需要同时填写或同时留空')
    return null
  }

  return {
    name: target.name.trim(),
    contact_phone: target.contact_phone.trim() || null,
    address: target.address.trim() || null,
    banner_url: target.banner_url.trim() || null,
    business_hours_open: open,
    business_hours_close: close,
  }
}

async function load() {
  const storeId = auth.currentStoreId
  if (!storeId) {
    return
  }

  loading.value = true
  errorMessage.value = ''

  try {
    const profile = await fetchStoreProfile(storeId)
    fillForm(form, profile)
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '门店资料加载失败'
  } finally {
    loading.value = false
  }
}

async function saveProfile() {
  const storeId = auth.currentStoreId
  if (!storeId || saving.value) {
    return
  }

  if (!form.name.trim()) {
    ElMessage.warning('请输入门店名称')
    return
  }

  const payload = buildPayload(form)
  if (!payload) {
    return
  }

  saving.value = true

  try {
    await updateStoreProfile(storeId, payload)
    ElMessage.success('门店资料已更新')
    await auth.fetchMe()
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '门店资料保存失败')
  } finally {
    saving.value = false
  }
}

function openCreate() {
  fillForm(createForm, {
    name: '',
    contact_phone: '',
    address: '',
    banner_url: '',
    business_hours_open: '10:00',
    business_hours_close: '22:00',
  })
  createDialogVisible.value = true
}

async function submitCreate() {
  if (creating.value) {
    return
  }

  if (!createForm.name.trim()) {
    ElMessage.warning('请输入新门店名称')
    return
  }

  const payload = buildPayload(createForm)
  if (!payload || !payload.name) {
    return
  }

  creating.value = true

  try {
    const result = await createStore({ ...payload, name: payload.name })
    ElMessage.success(`门店「${result.store.name}」已创建，您已成为该门店所有者`)
    createDialogVisible.value = false
    await auth.fetchMe()
    auth.setStore(result.store.id)
    await load()
  } catch (error) {
    ElMessage.error(error instanceof ApiError ? error.message : '创建门店失败')
  } finally {
    creating.value = false
  }
}

watch(
  () => auth.currentStoreId,
  () => {
    void load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="store-settings-page">
    <section class="page-heading">
      <div>
        <p class="eyebrow">STORE / SETTINGS</p>
        <h2>门店设置</h2>
        <p class="heading-desc">维护当前门店的基础信息与营业时间；多门店所有者可以在这里创建新门店。</p>
      </div>
      <el-button class="refresh-button" :loading="loading" @click="load">刷新</el-button>
    </section>

    <p v-if="errorMessage" class="error-box" role="alert">{{ errorMessage }}</p>

    <div class="settings-grid">
      <section v-loading="loading" class="panel profile-panel">
        <div class="panel-heading">
          <div>
            <p class="eyebrow">CURRENT STORE</p>
            <h3>{{ auth.currentStoreName || '当前门店' }}</h3>
          </div>
          <span class="role-pill">{{ auth.currentMembership?.role_label || '员工' }}</span>
        </div>

        <el-form label-position="top" class="profile-form">
          <el-form-item label="门店名称">
            <el-input v-model="form.name" maxlength="100" placeholder="请输入门店名称" />
          </el-form-item>
          <div class="form-row">
            <el-form-item label="联系电话">
              <el-input v-model="form.contact_phone" maxlength="20" placeholder="选填" />
            </el-form-item>
            <el-form-item label="门店地址">
              <el-input v-model="form.address" maxlength="255" placeholder="选填" />
            </el-form-item>
          </div>
          <el-form-item label="首页 Banner">
            <ImageUploadField
              v-model="form.banner_url"
              purpose="banner"
              placeholder="https://example.com/banner.jpg"
              hint="建议横图；支持 jpg / png / webp，最大 2MB。保存门店资料后才会写入门店。"
            />
          </el-form-item>
          <div class="form-row">
            <el-form-item label="营业开始时间（HH:mm）">
              <el-input v-model="form.business_hours_open" maxlength="5" placeholder="例如 10:00" />
            </el-form-item>
            <el-form-item label="营业结束时间（HH:mm）">
              <el-input v-model="form.business_hours_close" maxlength="5" placeholder="例如 22:00" />
            </el-form-item>
          </div>
          <p class="form-hint">营业时间需同时填写开始和结束时间，格式为 24 小时制 HH:mm；留空表示暂不展示营业时间。</p>
        </el-form>
        <div class="panel-actions">
          <el-button type="primary" :loading="saving" @click="saveProfile">保存门店资料</el-button>
        </div>
      </section>

      <section class="panel create-panel">
        <div class="panel-heading">
          <div>
            <p class="eyebrow">MULTI-STORE</p>
            <h3>创建新门店</h3>
          </div>
          <span class="store-count">{{ auth.memberships.length }} 家门店</span>
        </div>
        <p class="create-copy">
          新门店会拥有独立的菜单、桌台、订单与员工。创建后您将成为新门店的所有者，可在顶栏切换当前门店继续配置。
        </p>
        <ul class="create-list">
          <li><span>01</span>创建门店基础资料</li>
          <li><span>02</span>在菜单管理中配置菜品与规格</li>
          <li><span>03</span>在员工管理中邀请伙伴加入</li>
        </ul>
        <el-button type="primary" plain :icon="Plus" @click="openCreate">创建新门店</el-button>
      </section>
    </div>

    <el-dialog
      v-model="createDialogVisible"
      title="创建新门店"
      width="min(560px, 94vw)"
      align-center
      :close-on-click-modal="false"
    >
      <el-scrollbar class="dialog-body-scroll" max-height="60vh">
        <el-form label-position="top">
          <el-form-item label="门店名称">
            <el-input v-model="createForm.name" maxlength="100" placeholder="例如：好食光二店" />
          </el-form-item>
          <div class="form-row">
            <el-form-item label="联系电话">
              <el-input v-model="createForm.contact_phone" maxlength="20" placeholder="选填" />
            </el-form-item>
            <el-form-item label="门店地址">
              <el-input v-model="createForm.address" maxlength="255" placeholder="选填" />
            </el-form-item>
          </div>
          <div class="form-row">
            <el-form-item label="营业开始时间（HH:mm）">
              <el-input v-model="createForm.business_hours_open" maxlength="5" placeholder="例如 10:00" />
            </el-form-item>
            <el-form-item label="营业结束时间（HH:mm）">
              <el-input v-model="createForm.business_hours_close" maxlength="5" placeholder="例如 22:00" />
            </el-form-item>
          </div>
          <p class="form-hint">创建者会自动成为新门店所有者。时间格式为 24 小时制 HH:mm；开始与结束时间需同时填写。</p>
        </el-form>
      </el-scrollbar>
      <template #footer>
        <el-button @click="createDialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="creating" @click="submitCreate">创建门店</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.store-settings-page {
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

.error-box {
  margin: 0;
  padding: var(--space-3) var(--space-4);
  border: 1px solid var(--line);
  border-radius: 10px;
  color: var(--brand-dark);
  background: var(--brand-soft);
  font-size: 13px;
}

.settings-grid {
  display: grid;
  align-items: start;
  gap: var(--space-4);
  grid-template-columns: minmax(0, 1.3fr) minmax(280px, 0.7fr);
}

.panel {
  padding: var(--space-6);
  border: 1px solid var(--line);
  border-radius: 16px;
  background: var(--surface);
}

.panel-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-4);
  margin-bottom: var(--space-4);
}

.panel-heading h3 {
  margin: 0;
  font-family: var(--font-sans);
  font-size: 22px;
}

.role-pill,
.store-count {
  padding: var(--space-1) var(--space-2);
  border: 1px solid var(--line);
  border-radius: 999px;
  color: var(--ink-muted);
  background: var(--accent-soft);
  font-size: var(--text-xs);
  white-space: nowrap;
}

.form-row {
  display: grid;
  gap: var(--space-3);
  grid-template-columns: 1fr 1fr;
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

.panel-actions {
  display: flex;
  justify-content: flex-end;
  margin-top: var(--space-5);
}

.create-copy {
  margin: 0;
  color: var(--ink-soft);
  font-size: 13px;
  line-height: 1.9;
}

.create-list {
  display: grid;
  gap: var(--space-3);
  margin: var(--space-5) 0 var(--space-6);
  padding: 0;
  color: var(--ink-soft);
  font-size: 12px;
  list-style: none;
}

.create-list li {
  display: flex;
  align-items: center;
  gap: var(--space-2);
}

.create-list li span {
  color: var(--ink-muted);
  font-family: var(--font-sans);
  font-style: italic;
}

@media (max-width: 960px) {
  .settings-grid {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 620px) {
  .page-heading {
    align-items: center;
  }

  .form-row {
    grid-template-columns: 1fr;
  }
}
</style>
