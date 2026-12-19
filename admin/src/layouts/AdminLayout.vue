<script setup lang="ts">
import { computed, ref, watch, type Component } from 'vue'
import {
  Clock,
  ChatDotRound,
  DataAnalysis,
  DataLine,
  Dish,
  Grid,
  List,
  Monitor,
  Printer,
  RefreshLeft,
  Shop,
  Ticket,
  User,
  Wallet,
} from '@element-plus/icons-vue'
import { ElIcon, ElOption, ElScrollbar, ElSelect } from 'element-plus'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const workspaceScrollRef = ref<InstanceType<typeof ElScrollbar> | null>(null)

watch(
  () => route.path,
  () => {
    workspaceScrollRef.value?.setScrollTop(0)
  },
  { flush: 'post' },
)

const allModules: Array<{
  path: string
  label: string
  icon: Component
  permission: string
  index: string
}> = [
  { path: '/dashboard', label: '经营概览', icon: DataAnalysis, permission: 'reports.view', index: '01' },
  { path: '/orders', label: '订单工作台', icon: List, permission: 'orders.view', index: '02' },
  { path: '/kds', label: 'KDS 看板', icon: Monitor, permission: 'orders.view', index: '03' },
  { path: '/tables', label: '桌台管理', icon: Grid, permission: 'tables.manage', index: '04' },
  { path: '/menu', label: '菜单管理', icon: Dish, permission: 'menu.manage', index: '05' },
  { path: '/coupons', label: '优惠券管理', icon: Ticket, permission: 'marketing.manage', index: '06' },
  { path: '/reports', label: '经营报表', icon: DataLine, permission: 'reports.view', index: '07' },
  { path: '/print-jobs', label: '打印任务', icon: Printer, permission: 'orders.view', index: '08' },
  { path: '/staff', label: '员工管理', icon: User, permission: 'staff.manage', index: '09' },
  { path: '/store-settings', label: '门店设置', icon: Shop, permission: 'staff.manage', index: '10' },
  { path: '/reviews', label: '评价管理', icon: ChatDotRound, permission: 'orders.view', index: '11' },
  { path: '/shifts', label: '交接班', icon: Clock, permission: 'orders.view', index: '12' },
  { path: '/members', label: '会员储值', icon: Wallet, permission: 'marketing.manage', index: '13' },
  { path: '/refund-applications', label: '退款申请', icon: RefreshLeft, permission: 'orders.refund', index: '14' },
]

const modules = computed(() =>
  allModules.filter((item) => auth.can(item.permission)),
)

function onStoreChange(value: number | string) {
  const storeId = Number(value)
  auth.setStore(storeId)
  const permission = typeof route.meta.permission === 'string' ? route.meta.permission : undefined

  if (permission && !auth.can(permission)) {
    const fallback = auth.firstAllowedPath()
    if (fallback === '/login') {
      void handleLogout()
    } else {
      void router.replace(fallback)
    }
  }
}

async function handleLogout() {
  await auth.logout()
  await router.replace('/login')
}
</script>

<template>
  <div class="admin-shell">
    <aside class="sidebar">
      <RouterLink :to="auth.firstAllowedPath()" class="brand">
        <img class="brand-mark" src="/brand-mark-64.png" width="42" height="42" alt="" />
        <span>
          <strong>SavorTime</strong>
          <small>好食光 · 门店工作台</small>
        </span>
      </RouterLink>

      <div class="nav-caption">门店运营</div>
      <el-scrollbar class="sidebar-scroll" height="100%">
        <nav class="nav" aria-label="后台导航">
          <RouterLink
            v-for="item in modules"
            :key="item.path"
            :to="item.path"
            class="nav-item"
            :class="{ active: route.path === item.path }"
          >
            <span class="nav-index">{{ item.index }}</span>
            {{ item.label }}
            <span class="nav-mark" aria-hidden="true">
              <el-icon :size="16"><component :is="item.icon" /></el-icon>
            </span>
          </RouterLink>
        </nav>
      </el-scrollbar>

      <div class="sidebar-user">
        <span class="user-avatar">{{ auth.user?.name?.slice(0, 1) || 'S' }}</span>
        <span class="user-copy">
          <strong>{{ auth.user?.name || '员工' }}</strong>
          <small>{{ auth.currentMembership?.role_label || '门店员工' }}</small>
        </span>
        <button class="logout-button" type="button" @click="handleLogout">退出</button>
      </div>
    </aside>

    <div class="workspace">
      <header class="topbar">
        <div class="topbar-title">
          <span class="topbar-label">SavorTime / Admin</span>
          <h1>{{ route.meta.title }}</h1>
        </div>
        <div class="topbar-tools">
          <label class="store-switch">
            <span>当前门店</span>
            <el-select
              :model-value="auth.currentStoreId ?? undefined"
              size="small"
              class="store-select"
              :disabled="auth.memberships.length <= 1"
              @change="onStoreChange"
            >
              <el-option
                v-for="membership in auth.memberships"
                :key="membership.store_id"
                :label="membership.store_name"
                :value="membership.store_id"
              />
            </el-select>
          </label>
          <span class="role-pill">{{ auth.currentMembership?.role_label || '门店员工' }}</span>
        </div>
      </header>

      <el-scrollbar ref="workspaceScrollRef" class="workspace-scroll" height="100%">
        <main class="main-content">
          <RouterView v-slot="{ Component, route: viewRoute }">
            <!-- Dense live boards (KDS) skip the fade so polling-driven columns paint directly. -->
            <component
              :is="Component"
              v-if="viewRoute.meta.pageTransition === false"
              :key="viewRoute.path"
            />
            <Transition v-else name="page">
              <component :is="Component" :key="viewRoute.path" />
            </Transition>
          </RouterView>
        </main>
      </el-scrollbar>
    </div>
  </div>
</template>

<style scoped>
.admin-shell {
  display: flex;
  height: 100vh;
  overflow: hidden;
}

.sidebar {
  position: fixed;
  inset: 0 auto 0 0;
  z-index: 2;
  display: flex;
  width: 256px;
  height: 100vh;
  flex-direction: column;
  padding: var(--space-6) var(--space-4) var(--space-5);
  color: var(--sidebar-text);
  background:
      linear-gradient(165deg, rgba(52, 82, 184, 0.28), transparent 42%),
    var(--sidebar);
}

.sidebar-scroll {
  flex: 1;
  min-height: 0;
  margin-bottom: var(--space-3);
}

/* Reserve a gutter so the vertical bar never covers nav icons */
.sidebar-scroll :deep(.el-scrollbar__view) {
  box-sizing: border-box;
  padding-right: 10px;
}

.brand {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  margin-bottom: var(--space-9);
}

.brand-mark {
  display: block;
  width: 42px;
  height: 42px;
  flex: 0 0 auto;
  object-fit: contain;
}

.brand strong,
.brand small {
  display: block;
}

.brand strong {
  font-family: var(--font-sans);
  font-size: var(--text-lg);
  font-weight: 700;
  letter-spacing: 0.01em;
  color: var(--on-dark-strong);
}

.brand small {
  margin-top: var(--space-1);
  color: var(--sidebar-muted);
  font-size: var(--text-xs);
  letter-spacing: 0.04em;
}

.nav-caption {
  margin-bottom: var(--space-3);
  padding-left: var(--space-3);
  color: var(--sidebar-muted);
  font-size: var(--text-xs);
  font-weight: 700;
  letter-spacing: 0.12em;
  text-transform: uppercase;
}

.nav {
  display: grid;
  gap: var(--space-1);
}

.nav-item {
  display: flex;
  min-height: 46px;
  align-items: center;
  gap: var(--space-2);
  padding: 0 10px 0 var(--space-3);
  border-radius: 10px;
  color: var(--sidebar-text);
  font-size: var(--text-md);
  font-weight: 600;
  letter-spacing: 0.01em;
  transition:
    color 0.2s,
    background 0.2s;
}

.nav-item:hover {
  color: var(--on-dark-strong);
  background: rgba(255, 255, 255, 0.1);
}

.nav-item.active {
  color: var(--on-dark-strong);
  background: var(--sidebar-active);
  box-shadow: inset 3px 0 0 var(--sidebar-active-border);
  font-weight: 700;
}

.nav-index {
  flex: 0 0 auto;
  min-width: 1.5em;
  color: var(--sidebar-muted);
  font-family: var(--font-mono);
  font-size: var(--text-xs);
  font-weight: 600;
}

.nav-item.active .nav-index {
  color: var(--on-dark-accent);
}

.nav-mark {
  display: grid;
  margin-left: auto;
  place-items: center;
  color: var(--sidebar-muted);
  opacity: 0.92;
}

.nav-item.active .nav-mark {
  color: var(--on-dark-accent);
}

.sidebar-user {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  margin-top: auto;
  padding: var(--space-3) var(--space-3);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 13px;
  background: rgba(255, 255, 255, 0.03);
}

.user-avatar {
  display: grid;
  width: 32px;
  height: 32px;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 50%;
  color: var(--on-dark-strong);
  background: var(--brand);
  font-family: var(--font-sans);
  font-weight: 700;
}

.user-copy {
  min-width: 0;
  flex: 1;
}

.user-copy strong,
.user-copy small {
  display: block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.user-copy strong {
  color: var(--on-dark-strong);
  font-size: var(--text-md);
}

.user-copy small {
  margin-top: 2px;
  color: var(--sidebar-muted);
  font-size: var(--text-xs);
}

.logout-button {
  flex: 0 0 auto;
  padding: var(--space-1) var(--space-2);
  border: 0;
  color: var(--sidebar-text);
  background: transparent;
  font-size: var(--text-xs);
  font-weight: 600;
  cursor: pointer;
}

.logout-button:hover {
  color: var(--on-dark-accent);
}

.workspace {
  display: flex;
  width: calc(100% - 256px);
  min-width: 0;
  height: 100vh;
  margin-left: 256px;
  flex-direction: column;
  overflow: hidden;
}

.workspace-scroll {
  flex: 1;
  min-height: 0;
  height: 100%;
}

.topbar {
  display: flex;
  min-height: 88px;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-5);
  padding: var(--space-4) var(--space-8);
  border-bottom: 1px solid var(--line);
  background: color-mix(in srgb, var(--surface) 88%, transparent);
  backdrop-filter: blur(8px);
}

.topbar-label {
  display: block;
  margin-bottom: var(--space-1);
  color: var(--ink-soft);
  font-size: var(--text-xs);
  letter-spacing: 0.08em;
}

.topbar h1 {
  margin: 0;
  font-family: var(--font-sans);
  font-size: var(--text-xl);
  font-weight: 700;
  letter-spacing: 0.01em;
  color: var(--ink);
}

.topbar-tools {
  display: flex;
  align-items: center;
  gap: var(--space-3);
}

.store-switch {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  color: var(--ink-soft);
  font-size: var(--text-sm);
  white-space: nowrap;
}

.store-select {
  width: 165px;
}

.role-pill {
  padding: var(--space-1) var(--space-3);
  border: 1px solid var(--line);
  border-radius: 999px;
  color: var(--brand-dark);
  background: var(--brand-soft);
  font-size: var(--text-xs);
  font-weight: 600;
  white-space: nowrap;
}

.main-content {
  width: 100%;
  max-width: 1430px;
  margin: 0 auto;
  padding: var(--space-7) var(--space-8) var(--space-9);
}

/* Enter-only fade: the old page disappears immediately (no blank interlude),
   the new page fades in over 140ms. Opacity-only avoids reflow and keeps
   Element Plus range editors / selects measuring layout correctly. */
.page-enter-active {
  transition: opacity var(--duration-fast) var(--ease-out);
}

.page-enter-from {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .page-enter-active {
    transition: none;
  }

  .page-enter-from {
    opacity: 1;
  }
}

@media (max-width: 920px) {
  .admin-shell {
    display: flex;
    flex-direction: column;
    height: 100vh;
  }

  .sidebar {
    position: static;
    width: 100%;
    height: auto;
    flex: 0 0 auto;
    padding: var(--space-4) var(--space-5);
  }

  .sidebar-scroll {
    max-height: none;
    margin-bottom: 0;
  }

  .brand {
    margin-bottom: var(--space-4);
  }

  .nav-caption,
  .nav-mark,
  .sidebar-user {
    display: none;
  }

  .nav {
    display: flex;
    flex-wrap: wrap;
  }

  .workspace {
    width: 100%;
    height: auto;
    min-height: 0;
    flex: 1;
    margin-left: 0;
  }

  .topbar {
    min-height: 76px;
    padding: var(--space-4) var(--space-5);
  }

  .main-content {
    padding: var(--space-6) var(--space-5) var(--space-8);
  }
}

@media (max-width: 620px) {
  .store-switch > span,
  .role-pill {
    display: none;
  }

  .store-select {
    width: 135px;
  }
}
</style>
