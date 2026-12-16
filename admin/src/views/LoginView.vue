<script setup lang="ts">
import { ref } from 'vue'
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
  <div class="login-page">
    <section class="login-art">
      <div class="art-orbit orbit-one"></div>
      <div class="art-orbit orbit-two"></div>
      <div class="art-brand">
        <span class="brand-mark">S</span>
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
</template>

<style scoped>
.login-page {
  display: grid;
  min-height: 100vh;
  grid-template-columns: minmax(0, 1.08fr) minmax(420px, 0.92fr);
  background: #f7f2ea;
}

.login-art {
  position: relative;
  display: flex;
  min-height: 100vh;
  flex-direction: column;
  justify-content: space-between;
  overflow: hidden;
  padding: 46px 56px 40px;
  color: #fff7ee;
  background:
    radial-gradient(circle at 80% 78%, rgba(255, 169, 95, 0.46), transparent 32%),
    linear-gradient(145deg, #251913 0%, #4f2c1d 52%, #a64b27 100%);
}

.art-orbit {
  position: absolute;
  border: 1px solid rgba(255, 219, 187, 0.15);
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
  background: rgba(255, 190, 126, 0.07);
}

.art-brand {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  gap: 13px;
}

.brand-mark {
  display: grid;
  width: 44px;
  height: 44px;
  place-items: center;
  border-radius: 14px 14px 14px 4px;
  color: #391f12;
  background: linear-gradient(140deg, #ffcb91, #f17d43);
  font-family: Georgia, serif;
  font-size: 27px;
  font-weight: 700;
}

.art-brand strong,
.art-brand small {
  display: block;
}

.art-brand strong {
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 22px;
}

.art-brand small {
  margin-top: 3px;
  color: #d9bca7;
  font-size: 11px;
  letter-spacing: 0.09em;
}

.art-copy {
  position: relative;
  z-index: 1;
  max-width: 590px;
  margin: 80px 0 auto;
}

.art-kicker {
  margin: 0 0 24px;
  color: #ffc591;
  font-family: Georgia, serif;
  font-size: 12px;
  letter-spacing: 0.11em;
}

.art-copy h1 {
  margin: 0;
  font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;
  font-size: clamp(48px, 6vw, 84px);
  font-weight: 700;
  line-height: 1.25;
  letter-spacing: -0.03em;
}

.art-desc {
  max-width: 390px;
  margin: 28px 0 0;
  color: #e5cbb8;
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
  border: 1px solid rgba(255, 214, 178, 0.42);
  border-radius: 50%;
  color: #ffd5b0;
  transform: rotate(8deg);
}

.art-stamp::before {
  position: absolute;
  inset: 8px;
  border: 1px dashed rgba(255, 214, 178, 0.3);
  border-radius: 50%;
  content: '';
}

.art-stamp span {
  font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;
  font-size: 24px;
  font-weight: 700;
  letter-spacing: 0.09em;
}

.art-stamp small {
  margin-top: 5px;
  font-family: Georgia, serif;
  font-size: 9px;
  line-height: 1.2;
  letter-spacing: 0.18em;
  text-align: center;
}

.art-foot {
  position: relative;
  z-index: 1;
  margin: 0;
  color: rgba(255, 229, 209, 0.5);
  font-family: ui-monospace, Consolas, monospace;
  font-size: 10px;
  letter-spacing: 0.08em;
}

.login-panel {
  display: grid;
  min-height: 100vh;
  place-items: center;
  padding: 40px;
}

.login-card {
  width: min(100%, 410px);
}

.login-card h2 {
  margin: 0;
  color: #2f2118;
  font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;
  font-size: 36px;
  letter-spacing: -0.02em;
}

.login-desc {
  margin: 12px 0 32px;
  color: #7b6b5e;
  font-size: 14px;
}

.login-form {
  display: grid;
  gap: 20px;
}

.field {
  display: grid;
  gap: 8px;
  color: #514035;
  font-size: 13px;
  font-weight: 600;
}

.field :deep(.el-input__wrapper) {
  padding: 2px 15px;
  border-radius: 10px;
  background: #fffdf9;
  box-shadow: 0 0 0 1px #e6dacd inset;
}

.field :deep(.el-input__wrapper.is-focus) {
  box-shadow: 0 0 0 1px #dd7747 inset;
}

.login-error {
  margin: -4px 0 0;
  padding: 10px 12px;
  border: 1px solid #f2cfbf;
  border-radius: 8px;
  color: #ab4828;
  background: #fff3eb;
  font-size: 13px;
  line-height: 1.6;
}

.submit-button {
  width: 100%;
  margin-top: 2px;
  border-radius: 10px;
  font-weight: 600;
}

.login-hint {
  margin: 24px 0 0;
  color: #948377;
  font-size: 12px;
  line-height: 1.8;
}

.login-hint code {
  padding: 2px 5px;
  border-radius: 4px;
  color: #875739;
  background: #f1e6db;
  font-family: ui-monospace, Consolas, monospace;
  font-size: 11px;
}

@media (max-width: 900px) {
  .login-page {
    grid-template-columns: 1fr;
  }

  .login-art {
    min-height: 270px;
    padding: 28px 28px 26px;
  }

  .art-copy {
    margin: 36px 0 0;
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
    padding: 36px 26px 48px;
  }
}
</style>
