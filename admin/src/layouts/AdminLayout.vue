<script setup lang="ts">
import { useRoute } from 'vue-router'

const route = useRoute()

const plannedModules = [
  { label: '门店与桌台', mark: '门店' },
  { label: '菜品与规格', mark: '菜品' },
  { label: '订单与核销', mark: '订单' },
  { label: '经营数据', mark: '数据' },
]
</script>

<template>
  <div class="admin-shell">
    <aside class="sidebar">
      <RouterLink to="/dashboard" class="brand">
        <span class="brand-mark">S</span>
        <span>
          <strong>SavorTime</strong>
          <small>好食光 · 管理后台</small>
        </span>
      </RouterLink>

      <div class="nav-caption">工作台</div>
      <nav class="nav" aria-label="后台导航">
        <RouterLink
          to="/dashboard"
          class="nav-item"
          :class="{ active: route.path === '/dashboard' }"
        >
          <span class="nav-index">01</span>
          项目概览
        </RouterLink>
        <div
          v-for="(item, index) in plannedModules"
          :key="item.label"
          class="nav-item is-planned"
          aria-disabled="true"
        >
          <span class="nav-index">{{ String(index + 2).padStart(2, '0') }}</span>
          <span>{{ item.label }}</span>
          <span class="planned-tag">待开发</span>
        </div>
      </nav>

      <div class="sidebar-note">
        <span class="note-kicker">FOUNDATION</span>
        <strong>先把地基打稳</strong>
        <p>当前仅开放基础工程与健康检查，业务模块随核心闭环逐步接入。</p>
      </div>
    </aside>

    <div class="workspace">
      <header class="topbar">
        <div>
          <span class="topbar-label">SavorTime / Admin</span>
          <h1>{{ route.meta.title }}</h1>
        </div>
        <div class="topbar-meta">
          <span class="dot"></span>
          项目初始化阶段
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
  letter-spacing: 0.08em;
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

.nav-item.active {
  color: #fff7ed;
  background: rgba(238, 122, 69, 0.22);
  box-shadow: inset 2px 0 0 #f58b51;
}

.nav-item:not(.is-planned):hover {
  background: rgba(255, 255, 255, 0.06);
}

.nav-index {
  color: #8e7c6c;
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 10px;
}

.nav-item.active .nav-index {
  color: #f8a66d;
}

.is-planned {
  cursor: default;
}

.planned-tag {
  margin-left: auto;
  padding: 3px 5px;
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 4px;
  color: #917f71;
  font-size: 9px;
  white-space: nowrap;
}

.sidebar-note {
  margin-top: auto;
  padding: 16px;
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 13px;
  background: rgba(255, 255, 255, 0.035);
}

.note-kicker {
  display: block;
  margin-bottom: 7px;
  color: #e89b68;
  font-size: 9px;
  font-weight: 700;
  letter-spacing: 0.18em;
}

.sidebar-note strong {
  font-size: 13px;
}

.sidebar-note p {
  margin: 7px 0 0;
  color: #a59586;
  font-size: 11px;
  line-height: 1.75;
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
  min-height: 92px;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  padding: 20px 44px;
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

.topbar-meta {
  display: flex;
  align-items: center;
  gap: 8px;
  color: #74685f;
  font-size: 12px;
  white-space: nowrap;
}

.dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #5e8b6c;
  box-shadow: 0 0 0 4px rgba(94, 139, 108, 0.12);
}

.main-content {
  width: 100%;
  max-width: 1410px;
  margin: 0 auto;
  padding: 38px 44px 56px;
}

@media (max-width: 920px) {
  .sidebar {
    position: static;
    width: 100%;
    min-height: auto;
    padding: 18px 22px;
  }

  .admin-shell {
    display: block;
  }

  .brand {
    margin-bottom: 18px;
  }

  .nav-caption,
  .planned-tag,
  .sidebar-note {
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

@media (max-width: 560px) {
  .topbar-meta {
    display: none;
  }

  .is-planned {
    display: none;
  }
}
</style>
