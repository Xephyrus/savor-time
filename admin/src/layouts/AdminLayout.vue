<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const allModules = [
  { path: '/dashboard', label: '经营概览', mark: '概览', permission: 'reports.view', index: '01' },
  { path: '/orders', label: '订单工作台', mark: '订单', permission: 'orders.view', index: '02' },
  { path: '/kds', label: 'KDS 看板', mark: '后厨', permission: 'orders.view', index: '03' },
  { path: '/tables', label: '桌台管理', mark: '桌台', permission: 'tables.manage', index: '04' },
  { path: '/menu', label: '菜单管理', mark: '菜单', permission: 'menu.manage', index: '05' },
  { path: '/coupons', label: '优惠券管理', mark: '券', permission: 'marketing.manage', index: '06' },
  { path: '/reports', label: '经营报表', mark: '报表', permission: 'reports.view', index: '07' },
  { path: '/print-jobs', label: '打印任务', mark: '打印', permission: 'orders.view', index: '08' },
  { path: '/staff', label: '员工管理', mark: '员工', permission: 'staff.manage', index: '09' },
  { path: '/store-settings', label: '门店设置', mark: '门店', permission: 'staff.manage', index: '10' },
  { path: '/reviews', label: '评价管理', mark: '评价', permission: 'orders.view', index: '11' },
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
        <span class="brand-mark">S</span>
        <span>
          <strong>SavorTime</strong>
          <small>好食光 · 门店工作台</small>
        </span>
      </RouterLink>

      <div class="nav-caption">门店运营</div>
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
          <span class="nav-mark">{{ item.mark }}</span>
        </RouterLink>
      </nav>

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

      <main class="main-content">
        <RouterView />
      </main>
    </div>
  </div>
</template>

<style scoped>
.admin-shell {
  display: flex;
  min-height: 100vh;
}

.sidebar {
  position: fixed;
  inset: 0 auto 0 0;
  z-index: 2;
  display: flex;
  width: 244px;
  flex-direction: column;
  padding: 30px 22px 24px;
  color: #f9f0e4;
  background:
    linear-gradient(165deg, rgba(255, 255, 255, 0.05), transparent 38%),
    #251c17;
}

.brand {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 46px;
}

.brand-mark {
  display: grid;
  width: 42px;
  height: 42px;
  place-items: center;
  border-radius: 13px 13px 13px 4px;
  color: #2b1a12;
  background: linear-gradient(140deg, #ffb068, #ee6a35);
  font-family: Georgia, serif;
  font-size: 26px;
  font-weight: 700;
}

.brand strong,
.brand small {
  display: block;
}

.brand strong {
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 20px;
  letter-spacing: 0.01em;
}

.brand small {
  margin-top: 3px;
  color: #b9aa9c;
  font-size: 11px;
  letter-spacing: 0.05em;
}

.nav-caption {
  margin-bottom: 12px;
  padding-left: 11px;
  color: #8c7d70;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.2em;
  text-transform: uppercase;
}

.nav {
  display: grid;
  gap: 5px;
}

.nav-item {
  display: flex;
  min-height: 44px;
  align-items: center;
  gap: 11px;
  padding: 0 11px;
  border-radius: 9px;
  color: #cfc1b4;
  font-size: 13px;
  transition:
    color 0.2s,
    background 0.2s;
}

.nav-item:hover {
  background: rgba(255, 255, 255, 0.06);
}

.nav-item.active {
  color: #fff7ed;
  background: rgba(238, 122, 69, 0.22);
  box-shadow: inset 2px 0 0 #f58b51;
}

.nav-index {
  color: #8e7c6c;
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 10px;
}

.nav-item.active .nav-index {
  color: #f8a66d;
}

.nav-mark {
  margin-left: auto;
  color: #8d7b6c;
  font-size: 10px;
}

.sidebar-user {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-top: auto;
  padding: 13px 12px;
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 13px;
  background: rgba(255, 255, 255, 0.035);
}

.user-avatar {
  display: grid;
  width: 32px;
  height: 32px;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 50%;
  color: #492816;
  background: #f2b27f;
  font-family: Georgia, serif;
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
  color: #f9ede1;
  font-size: 12px;
}

.user-copy small {
  margin-top: 2px;
  color: #aa9888;
  font-size: 10px;
}

.logout-button {
  flex: 0 0 auto;
  padding: 4px 6px;
  border: 0;
  color: #c3ae9d;
  background: transparent;
  font-size: 11px;
  cursor: pointer;
}

.logout-button:hover {
  color: #ffc493;
}

.workspace {
  display: flex;
  width: calc(100% - 244px);
  min-width: 0;
  min-height: 100vh;
  margin-left: 244px;
  flex-direction: column;
}

.topbar {
  display: flex;
  min-height: 88px;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  padding: 18px 44px;
  border-bottom: 1px solid rgba(225, 213, 199, 0.72);
}

.topbar-label {
  display: block;
  margin-bottom: 3px;
  color: #8c7b6d;
  font-size: 10px;
  letter-spacing: 0.09em;
}

.topbar h1 {
  margin: 0;
  font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;
  font-size: 21px;
  letter-spacing: 0.01em;
}

.topbar-tools {
  display: flex;
  align-items: center;
  gap: 12px;
}

.store-switch {
  display: flex;
  align-items: center;
  gap: 8px;
  color: #8c7a6b;
  font-size: 11px;
  white-space: nowrap;
}

.store-select {
  width: 165px;
}

.role-pill {
  padding: 5px 10px;
  border: 1px solid #e5d5c4;
  border-radius: 999px;
  color: #8a5b3d;
  background: #fff7ee;
  font-size: 11px;
  white-space: nowrap;
}

.main-content {
  width: 100%;
  max-width: 1430px;
  margin: 0 auto;
  padding: 34px 44px 56px;
}

@media (max-width: 920px) {
  .admin-shell {
    display: block;
  }

  .sidebar {
    position: static;
    width: 100%;
    min-height: auto;
    padding: 18px 22px;
  }

  .brand {
    margin-bottom: 16px;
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
    min-height: auto;
    margin-left: 0;
  }

  .topbar {
    min-height: 76px;
    padding: 16px 22px;
  }

  .main-content {
    padding: 26px 22px 40px;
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
