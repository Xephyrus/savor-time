# UI 规范（SavorTime）

本文分两部分：**管理后台**（`admin/` PC 运营台）与 **顾客端小程序**（`uniapp/`）。颜色 token 见 [design-tokens.md](design-tokens.md)。两端主色不同（后台靛蓝 / 顾客端大红），但**对比度与可读性同样强制**。

---

## 1. 可读性底线（强制）

| 规则 | 要求 |
| --- | --- |
| 最小字号 | **PC 端可读文字不得小于 12px**（含辅助标签、表格、状态 pill、角标、侧栏序号） |
| 正文默认 | 14px（`--text-md`） |
| 次级说明 | 12–13px（`--text-xs` / `--text-sm`） |
| 对比度 | 正文相对背景 ≥ **4.5:1**（WCAG AA）；大号标题 / 图标可 ≥ 3:1 |
| 侧栏导航 | 未选中主文案必须接近**纯白**（`--sidebar-text: #ffffff`），**禁止中灰压在深海军蓝上** |

禁止为了「精致感」把运营台文案压到 10–11px。装饰性字母间距可以收紧，但字号不能破底线。

实现约定：

- 字号一律使用 `--text-*` token，不要写死 `10px` / `11px`。
- `--text-xs` 已等于 12px，是允许的最小值。

---

## 2. 字体

| 用途 | 字体 |
| --- | --- |
| 全站 UI（标题、正文、数字、表格、侧栏） | **Noto Sans SC** → PingFang SC → Microsoft YaHei → system-ui |
| 等宽（序号、单号片段） | IBM Plex Mono / 系统等宽 |

**管理后台不使用衬线体（Songti / Georgia / Times）做业务标题或金额。** 运营场景优先清晰、稳定，避免粗细对比强烈的衬线干扰扫读。

落地：`admin/index.html` 引入 Noto Sans SC；`tokens.css` 中 `--font-sans` / `--font-display`（display 与 sans 同栈）。

---

## 3. 色与对比

### 3.1 侧栏（高对比专项）

| Token | 当前值 | 用途 | 对比要求 |
| --- | --- | --- | --- |
| `--sidebar` | `#111a2e` | 侧栏深海军蓝底 | — |
| `--sidebar-text` | `#ffffff` | 导航主文案、用户名 | 与底 ≥ **7:1** |
| `--sidebar-muted` | `#d2dbef` | 序号 / 短标签 / 角色说明 | 仍须一眼可辨，不得发灰糊掉 |
| `--sidebar-active` | 靛蓝半透明 `rgba(63, 95, 211, 0.55)` | 选中底 | 配合左侧亮边 `--sidebar-active-border: #8fa8fb` |

选中项：主文案用 `--on-dark-strong`（白），左侧描边用浅绿，避免「绿底 + 灰字」。

### 3.2 主内容区

| Token | 用途 |
| --- | --- |
| `--ink` | 正文 |
| `--ink-soft` | 次级文字（浅底上仍须 ≥ AA） |
| `--ink-muted` | 弱提示（不得再浅于当前值） |
| `--paper` / `--surface` | 页面底 / 卡片 |
| `--brand` / `--accent` | 主色靛蓝 `#3452b8` / 强调杏橙 `#b45309` |

状态色统一用 `--tone-*`，禁止各页私自一套灰橙。

---

## 4. 字号阶梯

| Token | 尺寸 | 场景 |
| --- | --- | --- |
| `--text-xs` | **12px** | 辅助标签、状态 pill、侧栏次级（**PC 底线**） |
| `--text-sm` | 13px | 说明句、次要表头 |
| `--text-md` | 14px | 正文、导航、表格、表单 |
| `--text-lg` | 16px | 区块小标题、对话框标题 |
| `--text-xl` | 20px | 顶栏页面名、卡片标题 |
| `--text-2xl` | 28px | 页面主标题 |

金额、大数字可用更大字号，字体仍为无衬线加粗。

### 4.1 间距规范（强制）

后台间距采用 **4px 基准**。`gap` / `padding` / `margin` 必须使用 `admin/src/styles/tokens.css` 的间距 token 或语义 token，禁止新增任意像素值。

| Token | 值 | 典型场景 |
| --- | --- | --- |
| `--space-1` | 4px | 图标与文字、标签内部微调 |
| `--space-2` | 8px | 紧凑元素、标签行、图标组 |
| `--space-3` | 12px | 工具栏 / 筛选条、按钮组、紧凑卡片内边距 |
| `--space-4` | 16px | 表单字段、紧凑卡片内边距、常规内容块 |
| `--space-5` | 20px | 页面区块、弹窗内边距 |
| `--space-6` | 24px | 常规卡片 / 面板内边距 |
| `--space-7` | 32px | 大区块分隔、登录卡片留白 |
| `--space-8` | 40px | 空状态 / 大容器留白 |
| `--space-9` | 48px | 大块间距 |
| `--space-10` | 64px | 大留白 |
| `--space-11` | 80px | 页面级大留白 |

语义 token 与固定用法：

| Token | 值 | 用途 |
| --- | --- | --- |
| `--page-gap` | `var(--space-5)`（20px） | 页面根容器区块间距 |
| `--section-gap` | `var(--space-5)`（20px） | 章节 / 卡片列表间距 |
| `--card-padding` | `var(--space-6)`（24px） | 常规卡片内边距 |
| `--card-padding-compact` | `var(--space-4)`（16px） | 紧凑卡片 / 弹窗表单内边距 |
| `--toolbar-gap` | `var(--space-3)`（12px） | 筛选 / 工具栏元素间距 |
| `--field-gap` | `var(--space-4)`（16px） | 表单字段间距 |
| `--inline-gap` | `var(--space-2)`（8px） | 图标与文字、行内元素 |
| `--dialog-padding` | `var(--space-5)`（20px） | 弹窗内容留白 |

实现约定：

- 页面根容器用 `display: grid; gap: var(--page-gap);`；区块 / 卡片列表用 `gap: var(--section-gap);`。
- 常规面板用 `padding: var(--card-padding);`；紧凑卡片用 `var(--card-padding-compact)`；弹窗内容可用 `var(--dialog-padding)`。
- 工具栏 / 按钮组 / 筛选条用 `gap: var(--toolbar-gap);`；表单字段纵向间距用 `var(--field-gap);`；图标与文字用 `var(--inline-gap);`。
- 优先用 `gap` 控制相邻元素间距，不要交替写 `margin-top` / `margin-bottom` 制造隐式间距。
- 4px 以下的 `1–3px` 只允许用于细线、轮廓内微调或图标光学对齐，不得用于卡片、表单或区块布局。
- 现有后台页面的 500+ 处间距已统一为这套 token（取最近 4px 阶梯）；新增 / 修改页面不要回退为字面像素值。Element Plus 组件自身的内部尺寸不受此限，但页面级覆盖应使用 token。

---

## 5. Element Plus

- 主题色与组件表面统一走 CSS 变量（`admin/src/styles/element-theme.css`）。
- 表格默认字号 ≥ **14px**。
- 按钮、表单标签字重偏 600，避免细字在浅色上发虚。
- 业务页禁止覆盖回 Element 默认蓝，禁止局部写死 &lt; 12px。

### 5.1 按需引入（强制）

- 管理后台组件必须在实际使用它们的页面中，从 `element-plus` 显式导入所需的 `ElXxx` 组件；Vue SFC 的 `<script setup>` 会将其自动提供给模板。
- **禁止全局引入和注册整个 Element Plus**，包括 `import ElementPlus from 'element-plus'` 与 `app.use(ElementPlus)`。全量注册会把未使用的组件带入入口包，破坏路由级代码分割。
- 例：`import { ElButton, ElDialog } from 'element-plus'`，只在当前页面使用这些组件。
- `v-loading` 指令可在应用入口单独通过 `ElLoading` 注册；这不代表可以全量注册 Element Plus。
- 管理后台构建使用 `pnpm --filter @savor-time/admin build` 验证；不要通过提高 chunk 警告阈值来掩盖全量导入。

### 5.2 弹窗与遮罩

- 含表单或可编辑内容的 `el-dialog` 必须设置 `:close-on-click-modal="false"`；`ElMessageBox.prompt` 必须设置 `closeOnClickModal: false`，避免误点遮罩丢失输入。
- 遮罩应使用全局 `admin/src/styles/element-theme.css` 中的 8px 背景模糊；不要在 scoped 样式中定义 Teleport 到页面根节点的遮罩样式。
- 纯展示弹窗可按交互需要允许点击遮罩关闭。
- **垂直居中**：业务 `el-dialog` 必须加 `align-center`；全局 `.el-overlay-dialog` 使用 flex 居中，弹窗外壳 `max-height: min(80vh, 900px)`，header / footer 固定。
- **主体滚动**：表单或可编辑内容放在 `<el-scrollbar class="dialog-body-scroll" max-height="60vh">` 内；超过限定高度后仅主体滚动，footer 操作区始终可见。禁止在弹窗 body 上使用原生 `overflow-y: auto`。
- 参考：EasyPost Admin `dialog.scss` / `dialog-body-scroll`；落地页：`MenuManageView`、`CouponsView`、`StaffView`、`StoreSettingsView`、`TablesView`、`ReviewsView`。

---

## 6. 布局与触达

- 侧栏导航项最小高度约 **44–46px**，便于点击。
- 顶栏与主内容区留白充足；筛选条、工具条使用 `gap: var(--toolbar-gap)`（12px）。
- 焦点态（输入框、选择器）使用主色描边，保证键盘可见。

## 6.1 筛选 Tab（分段控件）

适用于订单工作台、优惠券、打印任务、评价管理等带状态/星级筛选的列表页。全局样式在 `admin/src/style.css`（`.status-tabs` / `.status-tab`）。

- **等宽**：`inline-grid` + `grid-auto-columns: minmax(0, 1fr)`；文案 `nowrap`、居中。
- **滑动指示**：选中态用 `::after` 滑块，通过 `--tab-count` / `--tab-active` 驱动 `translate`（只取左右滑动动效，不搬黑底 / `mix-blend-mode` 等外观）。选中态只改文字色，**不要**再给 Tab 叠一层背景。
- **字重恒定**：始终 `font-weight: 600`，禁止仅在 `.active` 加粗造成宽度跳动。
- **内容区稳高**：列表外包 `.list-shell`（`min-height ≈ 280px`）；加载 / 空态 / 列表用 `Transition`（`mode="out-in"`）；`.state-panel` 同样设 `min-height`。
- **切 Tab 清列表**：切换时先清空再请求，显示固定高度加载态，勿短暂展示上一 Tab 旧数据。
- 参考落地：`OrdersView`、`CouponsView`、`PrintJobsView`、`ReviewsView`。

## 6.2 滚动条

- **禁止依赖原生滚动条**作为运营台主滚动体验。
- 壳层（侧栏导航、主工作区）与面板内超长列表使用 **`el-scrollbar`**。
- `body` / `#app` 保持 `overflow: hidden`；登录页、Admin 壳层各自用 `el-scrollbar`（`height="100vh"` / `height="100%"`）。
- 横向超宽表格、分类横滑同样包在 `el-scrollbar` 中，不要写 `overflow-x: auto` 唤起原生条。
- 弹窗主体超高时用 `.dialog-body-scroll`（`max-height: 60vh`）的 `el-scrollbar`，见 §5.2。
- 参考落地：`AdminLayout`、`LoginView`、`ReportsView` 每日明细、`MenuManageView` 分类/菜品/弹窗、`KdsView` 列列表。

## 6.3 公共样式与 SFC 约束

- **公共样式放全局**：[`admin/src/styles/shared.css`](../admin/src/styles/shared.css) 由 `admin/src/style.css` 统一引入，承载跨页面复用的页面标题、筛选行、错误 / 空态、分页、面板标题、表单行、提示文案、指标卡和对应响应式规则。
- **SFC 只留页面独有样式**：业务页面 `<style scoped>` 只写该页独有的布局、图表、卡片或动画；不得再复制 `shared.css` 已提供的 `.page-heading`、`.heading-desc`、`.error-box`、`.state-panel`、`.form-row`、`.form-hint`、`.pagination-row`、`.panel-heading` 等公共类。
- **需要变体时**：在全局 shared 中增加明确的修饰类（例如 `.form-row.two` / `.three`），或在页面用独有类名覆盖单个属性，不要整段复制公共规则。响应式断点也统一维护在 `shared.css`。
- **公共类清单**：页面样式评审时优先检查是否复用了 `page-heading` / `heading-desc` / `heading-tools` / `filter-row` / `total-note` / `error-box` / `state-panel` / `state-mark` / `list-shell` / `pagination-row` / `pagination-bar` / `panel-heading` / `form-row` / `form-hint` / `dialog-hint` / `metric-card` / `metric-label`。
- 2026-12 重构后 SFC 内样式约 3491 行（占 SFC 总行数约 43%），较提取前 4607 行减少约 24%；新增公共样式优先进入 shared，避免回退到页面内重复。

## 6.4 页面过渡与动效

- **只让内容区入场**：侧栏、顶栏、滚动容器保持静止；路由切换只对 `<RouterView>` 的页面内容做 `opacity` 淡入，时长使用 `--duration-fast`（140ms）+ `--ease-out`。
- **不用 `out-in` 全页淡出**：旧页面在导航确认后立即让位，新页面直接淡入，避免先空白一帧再出现内容造成的闪烁 / 迟滞感。
- **不要给页面根节点加 `transform`**：页面级位移会让 Element Plus 的日期范围选择器 / 下拉在进入时测量到错误位置；页面过渡仅允许透明度变化，内部卡片可按需使用小幅 `translateY`。
- **页面切换回到顶部**：内容区滚动位置随路由切换重置，新页面从标题开始呈现，不继承上一页的滚动深度。
- **高频看板直接呈现**：KDS 看板等每 15 秒轮询、卡片实时增删的页面设置 `meta.pageTransition: false`，首屏用稳定占位等待真实数据；列表内部状态切换统一使用 shared 的 `.list-state-*`（140ms，轻位移仅用于内容内部）。
- **减少动效**：`@media (prefers-reduced-motion: reduce)` 下页面与列表状态过渡必须禁用；不使用持续闪烁、循环呼吸或阻塞操作的动画。

---

## 7. 组件文案约定

| 组件 | 要求 |
| --- | --- |
| 状态 pill / tag | ≥ 12px，字重 600，软底 + 深字 |
| 空状态 / 错误提示 | ≥ 14px，颜色用 `--ink-soft` 或 `--danger` |
| 侧栏 brand 副文案 | ≥ 12px，用 `--sidebar-muted`（浅米灰，非中灰） |
| 图标 | 侧栏导航、空态圆标、箭头、星级、按钮加号一律用 `@element-plus/icons-vue` + `el-icon`；禁止 `→` / `★` / `↗` / `＋` 以及空态单字（券、菜、桌等）冒充图标。品牌标用 `admin/public/brand-mark*.png`；头像首字可保留 |

---

## 8. 发版检查清单

1. 侧栏**未选中**项在深色底上是否一眼能读清（接近白，而非发灰）
2. 任意标签 / 表格 / pill / 角标是否出现 &lt; 12px
3. 页面标题与金额是否误用衬线
4. 主按钮是否为靛蓝 `var(--brand)`，而非 Element 默认蓝或旧版绿色
5. 筛选 Tab 切换时宽度是否跳动、列表区是否上下抖动（见 6.1）
6. 页面根间距、卡片内边距、工具栏 / 表单间距是否使用 `--space-*` 或语义 token（见 4.1）
7. `pnpm --filter @savor-time/admin typecheck` / `build` 通过
8. 是否复用了 `shared.css` 公共类；没有把公共样式重新复制进 SFC
9. 页面切换是否只有内容区短淡入（无全页空白帧）；KDS 等高频看板是否跳过入场动画

---

## 9. 相关文件（Admin）

| 文件 | 说明 |
| --- | --- |
| `admin/src/styles/tokens.css` | 色板、字号、字体 token |
| `admin/src/styles/element-theme.css` | Element Plus 映射 |
| `admin/src/style.css` | 引入 tokens / Element 主题 / shared.css，全局页面类 + PC 字号底线 |
| `admin/src/styles/shared.css` | 跨页面公共布局、错误 / 空态、分页、面板头、表单行、提示与指标卡样式 |
| `admin/src/layouts/AdminLayout.vue` | 侧栏 / 顶栏壳层（导航图标 + 品牌图） |
| `admin/public/` | favicon / apple-touch / brand-mark（由 `assets/brand.png` 生成） |
| `OrdersView` / `CouponsView` / `PrintJobsView` / `ReviewsView` | 筛选 Tab 等宽 + 列表稳高（见 6.1） |
| `@element-plus/icons-vue` | 后台统一图标源 |
| `docs/design-tokens.md` | 后台 / 顾客端色板说明 |

---

## 10. 顾客端小程序（UniApp）

适用于 `uniapp/` 微信小程序与 H5 预览。视觉为**蜜雪式大红**（`#E60012`），与管理后台靛蓝分离。

### 10.1 结构与导航

- 底部原生 `tabBar`：首页 / 点餐 / 订单 / 我的；Tab 页跳转必须用 `switchTab`（见 `uniapp/src/utils/navigate.ts`）。
- 首页：红色 Hero + 上浮会员卡（需保证 `z-index`，避免 Hero 遮挡）；入口区使用 `SavorIcon`，避免散落单字占位。
- 图标：`›` / `+` / `−` / `✓` / `→` 以及空态单字（食、券、单等）一律用 `SavorIcon`（`tile` 色块入口 / `bare` 无底箭头加减）；菜品首字缩略、`+N 积分`、文案中的 `·` 可保留文字。
- 订单列表：`swiper` + 分 Tab 缓存；内容区高度固定，空态骨架尺寸稳定；加载文案与「还没有订单」交叉淡入，按钮延后淡入。

### 10.2 可读性

| 规则 | 要求 |
| --- | --- |
| 红底文案 | Hero / 红渐变上必须用近白字，可加轻微 `text-shadow`；**禁止**浅灰 `#8c8c8c` 压在大红上 |
| 价格 | 主色红加粗，与正文层级清晰 |
| 顶栏 / 分类 | 点餐顶栏与侧栏字号勿过小；保持行距疏朗 |
| 卡片 | 统一 `.savor-card` / `--savor-shadow`，避免每页自写一套过淡阴影 |

### 10.3 相关文件（UniApp）

| 文件 | 说明 |
| --- | --- |
| `uniapp/src/App.vue` | `--savor-*` 变量、`.savor-card` |
| `uniapp/src/uni.scss` | SCSS token |
| `uniapp/src/components/SavorIcon.vue` | 统一图标（入口色块 + bare 箭头/加减/勾选） |
| `uniapp/src/pages.json` | 页面与 tabBar |
| `uniapp/src/pages/orders/orders.vue` | 滑动 Tab / 空态过渡 |
