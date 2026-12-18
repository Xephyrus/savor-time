<script setup lang="ts">
import { ref } from 'vue'
import { ElButton, ElInput, ElScrollbar } from 'element-plus'
import { useRoute, useRouter } from 'vue-router'
import { ApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const email = ref('')
const password = ref('')
const loading = ref(false)
const errorMessage = ref('')

async function submit() {
  if (loading.value) {
    return
  }

  errorMessage.value = ''

  if (!email.value.trim() || !password.value) {
    errorMessage.value = '请输入邮箱和密码'
    return
  }

  loading.value = true

  try {
    await auth.login(email.value.trim(), password.value)
    const redirect = typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/')
      ? route.query.redirect
      : auth.firstAllowedPath()
    await router.replace(redirect === '/login' ? auth.firstAllowedPath() : redirect)
  } catch (error) {
    errorMessage.value = error instanceof ApiError ? error.message : '登录失败，请稍后重试'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <el-scrollbar height="100vh" class="login-scroll">
  <div class="login-page">
    <section class="login-art">
      <div class="art-orbit orbit-one"></div>
      <div class="art-orbit orbit-two"></div>
      <div class="art-brand">
        <img class="brand-mark" src="/brand-mark-64.png" width="44" height="44" alt="" />
        <span>
          <strong>SavorTime</strong>
          <small>好食光 · 门店工作台</small>
        </span>
      </div>
      <div class="art-copy">
        <p class="art-kicker">Savor every bite. Clean every plate.</p>
        <h1>把每一桌<br />照顾好。</h1>
        <p class="art-desc">
          从接单、出餐到清台，在同一个工作台里掌握门店的节奏。
        </p>
      </div>
      <div class="art-stamp">
        <span>好食光</span>
        <small>STAFF<br />ACCESS</small>
      </div>
      <p class="art-foot">SavorTime / Admin · 2026</p>
    </section>

    <section class="login-panel">
      <div class="login-card">
        <p class="eyebrow">STAFF ACCESS</p>
        <h2>员工登录</h2>
        <p class="login-desc">使用已绑定门店角色的员工账号进入后台。</p>

        <form class="login-form" @submit.prevent="submit">
          <label class="field">
            <span>邮箱</span>
            <el-input
              v-model="email"
              type="email"
              size="large"
              autocomplete="username"
              placeholder="name@example.com"
            />
          </label>
          <label class="field">
            <span>密码</span>
            <el-input
              v-model="password"
              type="password"
              size="large"
              autocomplete="current-password"
              placeholder="请输入登录密码"
              show-password
              @keyup.enter="submit"
            />
          </label>
          <p v-if="errorMessage" class="login-error" role="alert">{{ errorMessage }}</p>
          <el-button
            type="primary"
            size="large"
            native-type="submit"
            class="submit-button"
            :loading="loading"
          >
            进入工作台
          </el-button>
        </form>

        <p class="login-hint">
          还没有账号？请由管理员在 API 目录执行
          <code>php artisan savor:staff</code> 创建。
        </p>
      </div>
    </section>
  </div>
  </el-scrollbar>
</template>

<style scoped>
.login-scroll {
  height: 100vh;
  background: var(--paper);
}

.login-page {
  display: grid;
  min-height: 100vh;
  grid-template-columns: minmax(0, 1.08fr) minmax(420px, 0.92fr);
  background: var(--paper);
}

.login-art {
  position: relative;
  display: flex;
  min-height: 100vh;
  flex-direction: column;
  justify-content: space-between;
  overflow: hidden;
  padding: var(--space-9) var(--space-9) var(--space-8);
  color: var(--on-dark);
  background:
  radial-gradient(circle at 82% 76%, rgba(180, 83, 9, 0.22), transparent 34%),
    linear-gradient(145deg, var(--sidebar) 0%, var(--brand-dark) 48%, var(--brand) 100%);
}

.art-orbit {
  position: absolute;
  border: 1px solid rgba(232, 241, 235, 0.14);
  border-radius: 50%;
  pointer-events: none;
}

.orbit-one {
  top: -180px;
  right: -120px;
  width: 520px;
  height: 520px;
}

.orbit-two {
  top: -60px;
  right: 0;
  width: 260px;
  height: 260px;
  background: rgba(90, 138, 109, 0.12);
}

.art-brand {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  gap: var(--space-3);
}

.brand-mark {
  display: block;
  width: 44px;
  height: 44px;
  flex: 0 0 auto;
  object-fit: contain;
}

.art-brand strong,
.art-brand small {
  display: block;
}

.art-brand strong {
  font-family: var(--font-sans);
  font-size: 22px;
}

.art-brand small {
  margin-top: 3px;
  color: var(--on-dark-muted);
  font-size: var(--text-xs);
  letter-spacing: 0.09em;
}

.art-copy {
  position: relative;
  z-index: 1;
  max-width: 590px;
  margin: var(--space-11) 0 auto;
}

.art-kicker {
  margin: 0 0 var(--space-6);
  color: var(--on-dark-accent);
  font-family: var(--font-sans);
  font-size: var(--text-xs);
  letter-spacing: 0.11em;
}

.art-copy h1 {
  margin: 0;
  font-family: var(--font-sans);
  font-size: clamp(48px, 6vw, 84px);
  font-weight: 700;
  line-height: 1.25;
  letter-spacing: -0.03em;
}

.art-desc {
  max-width: 390px;
  margin: var(--space-6) 0 0;
  color: var(--on-dark-muted);
  font-size: 15px;
  line-height: 1.9;
}

.art-stamp {
  position: absolute;
  right: 56px;
  bottom: 78px;
  display: grid;
  width: 132px;
  height: 132px;
  place-content: center;
  justify-items: center;
  border: 1px solid rgba(232, 241, 235, 0.35);
  border-radius: 50%;
  color: var(--brand-soft);
  transform: rotate(8deg);
}

.art-stamp::before {
  position: absolute;
  inset: 8px;
  border: 1px dashed rgba(232, 241, 235, 0.28);
  border-radius: 50%;
  content: '';
}

.art-stamp span {
  font-family: var(--font-sans);
  font-size: 24px;
  font-weight: 700;
  letter-spacing: 0.09em;
}

.art-stamp small {
  margin-top: var(--space-1);
  font-family: var(--font-sans);
  font-size: var(--text-xs);
  line-height: 1.2;
  letter-spacing: 0.18em;
  text-align: center;
}

.art-foot {
  position: relative;
  z-index: 1;
  margin: 0;
  color: color-mix(in srgb, var(--on-dark-muted) 55%, transparent);
  font-family: var(--font-mono);
  font-size: var(--text-xs);
  letter-spacing: 0.08em;
}

.login-panel {
  display: grid;
  min-height: 100vh;
  place-items: center;
  padding: var(--space-8);
}

.login-card {
  width: min(100%, 410px);
}

.login-card h2 {
  margin: 0;
  color: var(--ink);
  font-family: var(--font-sans);
  font-size: 36px;
  letter-spacing: -0.02em;
}

.login-desc {
  margin: var(--space-3) 0 var(--space-7);
  color: var(--ink-soft);
  font-size: var(--text-md);
}

.login-form {
  display: grid;
  gap: var(--space-5);
}

.field {
  display: grid;
  gap: var(--space-2);
  color: var(--ink-soft);
  font-size: var(--text-sm);
  font-weight: 600;
}

.field :deep(.el-input__wrapper) {
  padding: 2px var(--space-4);
  border-radius: var(--radius-md);
  background: var(--surface);
  box-shadow: 0 0 0 1px var(--line) inset;
}

.field :deep(.el-input__wrapper.is-focus) {
  box-shadow: 0 0 0 1px var(--brand) inset;
}

.login-error {
  margin: -4px 0 0;
  padding: var(--space-2) var(--space-3);
  border: 1px solid color-mix(in srgb, var(--danger) 28%, white);
  border-radius: var(--radius-sm);
  color: var(--danger);
  background: var(--danger-soft);
  font-size: var(--text-sm);
  line-height: 1.6;
}

.submit-button {
  width: 100%;
  margin-top: 2px;
  border-radius: var(--radius-md);
  font-weight: 600;
}

.login-hint {
  margin: var(--space-6) 0 0;
  color: var(--ink-muted);
  font-size: var(--text-xs);
  line-height: 1.8;
}

.login-hint code {
  padding: 2px var(--space-1);
  border-radius: 4px;
  color: var(--brand-dark);
  background: var(--brand-soft);
  font-family: var(--font-mono);
  font-size: var(--text-xs);
}

@media (max-width: 900px) {
  .login-page {
    grid-template-columns: 1fr;
  }

  .login-art {
    min-height: 270px;
    padding: var(--space-6) var(--space-6) var(--space-6);
  }

  .art-copy {
    margin: var(--space-7) 0 0;
  }

  .art-copy h1 {
    font-size: 40px;
  }

  .art-desc,
  .art-stamp,
  .art-foot {
    display: none;
  }

  .login-panel {
    min-height: auto;
    padding: var(--space-7) var(--space-6) var(--space-9);
  }
}
</style>
