<script setup lang="ts">
import { onMounted } from 'vue'
import { storeToRefs } from 'pinia'
import { useAppStore } from '@/stores/app'

const appStore = useAppStore()
const { apiStatus, apiMessage, traceId } = storeToRefs(appStore)

const foundations = [
  ['后端骨架', 'Laravel 13 · REST API · 统一响应与 traceId'],
  ['数据地基', 'MySQL 迁移 · 10 张核心表 · 金额按分存储'],
  ['顾客端', 'UniApp · Vue 3 · TypeScript · Pinia'],
  ['管理后台', 'Vue 3 · TypeScript · Vite · Element Plus'],
]

const roadmap = [
  ['01', '确认主体与支付模式', '单店直连，还是多门店服务商分账'],
  ['02', '打通点餐核心闭环', '门店桌台 → 菜单 → 购物车 → 下单 → 支付'],
  ['03', '补齐一致性能力', '订单状态机、幂等、超时关单与打印重试'],
  ['04', '上线前专项验收', '资质备案、越权、并发压测与支付对账演练'],
]

onMounted(() => {
  if (apiStatus.value === 'idle') {
    void appStore.checkApi()
  }
})
</script>

<template>
  <div class="dashboard">
    <section class="hero">
      <div class="hero-copy">
        <p class="eyebrow">Savor every bite · Clean every plate</p>
        <h2>把好味道，留在好时光里。</h2>
        <p class="hero-desc">
          好食光的工程地基已经就绪。当前是<strong>可运行的项目骨架</strong>，
          不包含点餐业务实现，后续按核心闭环逐步生长。
        </p>
        <div class="hero-actions">
          <el-button
            type="primary"
            size="large"
            :loading="apiStatus === 'checking'"
            @click="appStore.checkApi()"
          >
            检查 API 状态
          </el-button>
          <span class="api-state" :class="`is-${apiStatus}`">
            <i></i>{{ apiMessage }}
          </span>
        </div>
        <p v-if="traceId" class="trace">TRACE ID · {{ traceId }}</p>
      </div>
      <div class="hero-stamp" aria-hidden="true">
        <span>好食光</span>
        <small>SAVOR<br />TIME</small>
      </div>
    </section>

    <section class="section-block">
      <div class="section-heading">
        <div>
          <p class="eyebrow">Three ends, one foundation</p>
          <h3>三端分工</h3>
        </div>
        <span class="section-note">Monorepo · api / uniapp / admin</span>
      </div>

      <div class="architecture-grid">
        <article class="arch-card">
          <div class="arch-number">API</div>
          <h4>业务与数据中枢</h4>
          <p class="arch-stack">Laravel 13 · PHP 8.5 · MySQL · Redis</p>
          <p class="arch-desc">
            REST API，分层为 Controller → Service → Repository；统一响应结构与链路追踪。
          </p>
          <div class="tags">
            <el-tag effect="plain" type="warning">/api/health</el-tag>
            <el-tag effect="plain">traceId</el-tag>
          </div>
        </article>

        <article class="arch-card featured">
          <div class="arch-number">MINI</div>
          <h4>顾客端 · 商家端</h4>
          <p class="arch-stack">UniApp · Vue 3 · TypeScript · Pinia</p>
          <p class="arch-desc">
            同一工程承载顾客点餐与商家接单，主包保持精简，业务按域分包扩展。
          </p>
          <div class="tags">
            <el-tag effect="plain" type="warning">微信小程序</el-tag>
            <el-tag effect="plain">H5 预览</el-tag>
          </div>
        </article>

        <article class="arch-card">
          <div class="arch-number">ADMIN</div>
          <h4>平台 / 总部后台</h4>
          <p class="arch-stack">Vue 3 · TypeScript · Vite · Element Plus</p>
          <p class="arch-desc">
            面向多门店运营、财务对账与系统配置的 PC 管理端，当前已具备布局与路由基础。
          </p>
          <div class="tags">
            <el-tag effect="plain" type="warning">Router</el-tag>
            <el-tag effect="plain">Pinia</el-tag>
          </div>
        </article>
      </div>
    </section>

    <div class="two-columns">
      <section class="panel">
        <div class="panel-heading">
          <div>
            <p class="eyebrow">Already in place</p>
            <h3>本轮已就绪</h3>
          </div>
          <span class="count">04</span>
        </div>
        <ul class="foundation-list">
          <li v-for="([title, desc], index) in foundations" :key="title">
            <span class="check">✓</span>
            <span class="list-copy">
              <strong>{{ title }}</strong>
              <small>{{ desc }}</small>
            </span>
            <span class="list-index">{{ String(index + 1).padStart(2, '0') }}</span>
          </li>
        </ul>
      </section>

      <section class="panel panel-roadmap">
        <div class="panel-heading">
          <div>
            <p class="eyebrow">What comes next</p>
            <h3>接下来的核心闭环</h3>
          </div>
          <span class="count">→</span>
        </div>
        <ol class="roadmap">
          <li v-for="([step, title, desc]) in roadmap" :key="step">
            <span class="step">{{ step }}</span>
            <span class="list-copy">
              <strong>{{ title }}</strong>
              <small>{{ desc }}</small>
            </span>
          </li>
        </ol>
        <p class="panel-foot">
          范围、状态机、幂等与上线门槛以
          <code>docs/plan.md</code> 和 <code>docs/sql.md</code> 为准。
        </p>
      </section>
    </div>
  </div>
</template>

<style scoped>
.dashboard {
  display: grid;
  gap: 36px;
}

.hero {
  position: relative;
  display: flex;
  min-height: 252px;
  align-items: center;
  justify-content: space-between;
  gap: 24px;
  overflow: hidden;
  padding: 38px 44px;
  border: 1px solid #f3d5c0;
  border-radius: 22px;
  background:
    radial-gradient(circle at 84% 18%, rgba(255, 196, 134, 0.52), transparent 28%),
    linear-gradient(122deg, #fff8ef 0%, #ffe8d8 100%);
  box-shadow: 0 18px 45px -32px rgba(154, 78, 38, 0.35);
}

.hero::after {
  position: absolute;
  right: 18%;
  bottom: -89px;
  width: 218px;
  height: 218px;
  border: 1px solid rgba(225, 121, 62, 0.15);
  border-radius: 50%;
  content: '';
}

.hero-copy {
  position: relative;
  z-index: 1;
  max-width: 720px;
}

.hero h2 {
  margin: 0 0 13px;
  color: #352219;
  font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;
  font-size: clamp(27px, 3.15vw, 43px);
  line-height: 1.3;
  letter-spacing: -0.025em;
}

.hero-desc {
  max-width: 615px;
  margin: 0;
  color: #705d50;
  font-size: 14px;
  line-height: 1.9;
}

.hero-desc strong {
  color: #8d3e1c;
  font-weight: 600;
}

.hero-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 16px;
  margin-top: 22px;
}

.hero-actions :deep(.el-button--primary) {
  --el-button-bg-color: #d85a27;
  --el-button-border-color: #d85a27;
  --el-button-hover-bg-color: #bd4c1f;
  --el-button-hover-border-color: #bd4c1f;
  --el-button-active-bg-color: #a9431b;
  --el-button-active-border-color: #a9431b;
  border-radius: 9px;
  font-weight: 600;
  letter-spacing: 0.02em;
}

.api-state {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  color: #725e50;
  font-size: 12px;
}

.api-state i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #b6a597;
}

.api-state.is-checking i {
  background: #d79935;
  animation: pulse 1.2s ease-in-out infinite;
}

.api-state.is-online {
  color: #3f6d52;
}

.api-state.is-online i {
  background: #4f8c69;
  box-shadow: 0 0 0 4px rgba(79, 140, 105, 0.12);
}

.api-state.is-offline {
  color: #a44a30;
}

.api-state.is-offline i {
  background: #c15336;
}

.trace {
  margin: 10px 0 0;
  color: #9d7560;
  font-family: ui-monospace, Consolas, monospace;
  font-size: 10px;
  letter-spacing: 0.05em;
  word-break: break-all;
}

.hero-stamp {
  position: relative;
  z-index: 1;
  display: grid;
  flex: 0 0 auto;
  width: 146px;
  height: 146px;
  place-content: center;
  justify-items: center;
  border: 1px solid rgba(166, 83, 41, 0.38);
  border-radius: 50%;
  color: #a44d28;
  transform: rotate(7deg);
}

.hero-stamp::before {
  position: absolute;
  inset: 8px;
  border: 1px dashed rgba(166, 83, 41, 0.3);
  border-radius: 50%;
  content: '';
}

.hero-stamp span {
  font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;
  font-size: 27px;
  font-weight: 700;
  letter-spacing: 0.08em;
}

.hero-stamp small {
  margin-top: 7px;
  font-family: Georgia, serif;
  font-size: 10px;
  line-height: 1.15;
  letter-spacing: 0.19em;
  text-align: center;
}

.section-heading,
.panel-heading {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 20px;
  margin-bottom: 16px;
}

.section-heading h3,
.panel-heading h3 {
  margin: 0;
  color: #33261e;
  font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;
  font-size: 23px;
  letter-spacing: -0.01em;
}

.section-heading .eyebrow,
.panel-heading .eyebrow {
  margin-bottom: 5px;
  color: #a88572;
  font-size: 9px;
}

.section-note,
.count {
  color: #99897e;
  font-family: ui-monospace, Consolas, monospace;
  font-size: 10px;
  letter-spacing: 0.03em;
}

.architecture-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 15px;
}

.arch-card {
  position: relative;
  min-height: 208px;
  padding: 23px 22px 20px;
  border: 1px solid var(--line);
  border-radius: 15px;
  background: rgba(255, 253, 249, 0.88);
  transition:
    transform 0.25s,
    box-shadow 0.25s;
}

.arch-card:hover {
  transform: translateY(-3px);
  box-shadow: 0 15px 32px -25px rgba(63, 38, 23, 0.38);
}

.arch-card.featured {
  border-color: #e7b99c;
  background: linear-gradient(145deg, #fffdf9, #fff3e9);
}

.arch-number {
  margin-bottom: 23px;
  color: #b7663e;
  font-family: ui-monospace, Consolas, monospace;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.17em;
}

.arch-card h4 {
  margin: 0 0 7px;
  color: #33261e;
  font-size: 16px;
  font-weight: 650;
}

.arch-stack {
  margin: 0 0 13px;
  color: #af6746;
  font-family: ui-monospace, Consolas, monospace;
  font-size: 10px;
  line-height: 1.6;
}

.arch-desc {
  margin: 0;
  color: #7c6c5f;
  font-size: 12px;
  line-height: 1.8;
}

.tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 15px;
}

.tags :deep(.el-tag) {
  height: 22px;
  padding: 0 7px;
  border-color: #e8dacc;
  border-radius: 4px;
  color: #8c7260;
  background: transparent;
  font-size: 10px;
}

.tags :deep(.el-tag--warning) {
  border-color: #e9c9b6;
  color: #a95734;
}

.two-columns {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 15px;
}

.panel {
  padding: 25px 26px 21px;
  border: 1px solid var(--line);
  border-radius: 15px;
  background: rgba(255, 253, 249, 0.9);
}

.panel-roadmap {
  background: #f1f4ee;
  border-color: #dce4d9;
}

.panel-heading {
  align-items: flex-start;
  margin-bottom: 13px;
}

.foundation-list,
.roadmap {
  display: grid;
  gap: 0;
  margin: 0;
  padding: 0;
  list-style: none;
}

.foundation-list li,
.roadmap li {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 55px;
  border-bottom: 1px solid rgba(226, 214, 200, 0.67);
}

.foundation-list li:last-child,
.roadmap li:last-child {
  border-bottom: 0;
}

.check {
  display: grid;
  flex: 0 0 auto;
  width: 21px;
  height: 21px;
  place-items: center;
  border: 1px solid #d7baa5;
  border-radius: 50%;
  color: #b35e35;
  font-size: 11px;
}

.list-copy {
  display: grid;
  min-width: 0;
  gap: 3px;
}

.list-copy strong {
  color: #4a382c;
  font-size: 13px;
  font-weight: 600;
}

.list-copy small {
  color: #918074;
  font-size: 11px;
  line-height: 1.5;
}

.list-index {
  margin-left: auto;
  color: #c1ad9e;
  font-family: ui-monospace, Consolas, monospace;
  font-size: 10px;
}

.step {
  flex: 0 0 auto;
  color: #709074;
  font-family: Georgia, serif;
  font-size: 15px;
  font-style: italic;
}

.roadmap .list-copy strong {
  color: #37503f;
}

.roadmap .list-copy small {
  color: #819083;
}

.panel-foot {
  margin: 15px 0 0;
  padding-top: 13px;
  border-top: 1px dashed #d3ded1;
  color: #839184;
  font-size: 11px;
  line-height: 1.75;
}

code {
  padding: 2px 5px;
  border-radius: 3px;
  color: #56705a;
  background: rgba(116, 145, 117, 0.12);
  font-family: ui-monospace, Consolas, monospace;
  font-size: 10px;
}

@keyframes pulse {
  0%,
  100% {
    opacity: 0.45;
  }

  50% {
    opacity: 1;
  }
}

@media (max-width: 1180px) {
  .architecture-grid {
    grid-template-columns: 1fr;
  }

  .arch-card {
    min-height: auto;
  }
}

@media (max-width: 760px) {
  .hero {
    align-items: flex-start;
    padding: 28px 25px;
  }

  .hero-stamp {
    display: none;
  }

  .two-columns {
    grid-template-columns: 1fr;
  }

  .section-note {
    display: none;
  }
}
</style>
