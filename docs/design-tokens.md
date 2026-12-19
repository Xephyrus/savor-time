# Design Tokens（好食光 / SavorTime）

项目存在**两套视觉**：管理后台（运营台）与顾客端小程序（点餐）。颜色体系分开维护，不要互相覆盖。

交互、间距与可读性细则见 [UI 规范](ui-guidelines.md)。

## 1. 管理后台：靛蓝 + 杏橙运营台

冷灰蓝运营台 + **靛蓝**主色 + **杏橙**点缀。避开 Element Plus 默认蓝，也不沿用旧焦橙 `#e86834` 或旧版焙茶绿。

| Token | 色值 | 用途 |
| --- | --- | --- |
| `--brand` | `#3452b8` | 主色：按钮、链接、选中态、主指标卡 |
| `--brand-dark` | `#243b88` | 主色加深（按下 / 深底） |
| `--brand-light` | `#5574d1` | 主色提亮（悬停） |
| `--brand-soft` | `#e7ecfb` | 主色浅底 |
| `--accent` | `#b45309` | 强调：占用态、少量徽章（勿做大面积主色） |
| `--accent-dark` | `#8a3d05` | 强调加深 |
| `--accent-soft` | `#fdf0df` | 强调浅底 |
| `--ink` | `#172137` | 正文 |
| `--ink-soft` | `#3f4a60` | 次级文字（保证浅底对比） |
| `--ink-muted` | `#5e6a80` | 弱提示（仍须 ≥ AA） |
| `--paper` | `#f2f5fb` | 页面底（冷灰蓝） |
| `--surface` | `#fbfcff` | 卡片 / 面板 |
| `--surface-raised` | `#ffffff` | 弹窗 / 浮层 |
| `--line` | `#d9e0ee` | 描边 |
| `--line-strong` | `#c2cce1` | 强描边 / 分割 |
| `--sidebar` | `#111a2e` | 侧栏深海军蓝 |
| `--sidebar-text` | `#ffffff` | 侧栏主文案（近白，高对比） |
| `--sidebar-muted` | `#d2dbef` | 侧栏次级文案 |
| `--sidebar-active` | `rgba(63, 95, 211, 0.55)` | 侧栏选中底 |
| `--sidebar-active-border` | `#8fa8fb` | 侧栏选中亮边 |
| `--danger` | `#b42318` | 危险 / 退款 |
| `--warning` | `#b45309` | 警告（与 accent 同族） |
| `--success` | `#1c7a54` | 成功（独立绿色，避免与主色混淆） |
| `--info` | `#3f4a60` | 中性信息 |
| `--brand-rgb` / `--accent-rgb` | `52, 82, 184` / `180, 83, 9` | 用于半透明光晕与渐变 |

### 字体与字号（Admin）

| Token | 值 |
| --- | --- |
| `--font-sans` | Noto Sans SC 优先的无衬线栈 |
| `--font-display` | 与 `--font-sans` 相同（后台不用衬线） |
| `--text-xs` | **12px（PC 底线）** |
| `--text-sm` | 13px |
| `--text-md` | 14px（正文默认） |
| `--text-lg` | 16px |
| `--text-xl` | 20px |
| `--text-2xl` | 28px |

### 间距（Admin）

后台间距以 **4px** 为基准，页面布局、卡片、工具栏和表单统一使用 token，不直接写任意像素值。

| Token | 值 | 典型场景 |
| --- | --- | --- |
| `--space-1` | 4px | 图标与文字、标签内部微间距 |
| `--space-2` | 8px | 紧凑元素间距、标签行 |
| `--space-3` | 12px | 工具栏 / 筛选条、按钮组、小卡片内边距 |
| `--space-4` | 16px | 表单字段、紧凑卡片内边距、常规内容块间距 |
| `--space-5` | 20px | 页面区块间距、弹窗内边距 |
| `--space-6` | 24px | 常规卡片 / 面板内边距、页面内容块间距 |
| `--space-7` | 32px | 大区块分隔、登录卡片留白 |
| `--space-8` | 40px | 空状态 / 大容器留白 |
| `--space-9` | 48px | 大块间距 |
| `--space-10` | 64px | 大留白 |
| `--space-11` | 80px | 页面级大留白 |

语义 token：

| Token | 值 | 用途 |
| --- | --- | --- |
| `--page-gap` | `--space-5`（20px） | 页面根容器区块间距 |
| `--section-gap` | `--space-5`（20px） | 章节 / 卡片列表间距 |
| `--card-padding` | `--space-6`（24px） | 常规卡片内边距 |
| `--card-padding-compact` | `--space-4`（16px） | 紧凑卡片内边距 |
| `--toolbar-gap` | `--space-3`（12px） | 筛选 / 工具栏元素间距 |
| `--field-gap` | `--space-4`（16px） | 表单字段间距 |
| `--inline-gap` | `--space-2`（8px） | 图标与文字、行内元素 |
| `--dialog-padding` | `--space-5`（20px） | 弹窗内容留白 |

间距规则见 [UI 规范 §4.1](ui-guidelines.md#41-间距规范强制)。

### 动效（Admin）

| Token | 值 | 用途 |
| --- | --- | --- |
| `--duration-fast` | `140ms` | 页面入场、列表状态切换、轻量过渡 |
| `--duration-base` | `180ms` | 常规控件动效 |
| `--ease-out` | `cubic-bezier(0.22, 1, 0.36, 1)` | 减速曲线，进入时快速出现后平稳收尾 |

后台页面切换只对内容区做**透明度入场**，不使用页面位移动画，也不做 `out-in` 全页淡出；KDS 等高频看板通过路由 `meta.pageTransition: false` 跳过入场动画。动效规则见 [UI 规范 §6.4](ui-guidelines.md#64-页面过渡与动效)。

### 状态色（订单 / 桌台 / 打印）

| Token | 场景 |
| --- | --- |
| `--tone-waiting` | 待支付等中性等待（灰蓝） |
| `--tone-paid` | 已支付 / 待接单（杏橙） |
| `--tone-cooking` | 制作中（靛蓝） |
| `--tone-ready` | 待取餐（青蓝） |
| `--tone-done` | 已完成（绿色） |
| `--tone-closed` | 已关闭（灰蓝） |
| `--tone-refund` | 退款中 / 已退款（红色） |

对应软底色为同名 `--*-soft`。状态色只通过 `--tone-*` 使用，禁止各页自建色板。

### 管理后台落地位置

- Token：[`admin/src/styles/tokens.css`](../admin/src/styles/tokens.css)
- Element Plus 映射与组件表面：[`admin/src/styles/element-theme.css`](../admin/src/styles/element-theme.css)
- 跨页面公共样式（页面标题 / 空态 / 表单 / 分页 / 指标卡等）：[`admin/src/styles/shared.css`](../admin/src/styles/shared.css)
- 全局引入：[`admin/src/style.css`](../admin/src/style.css)（在 Element 默认 CSS 之后加载）
- 图标：`@element-plus/icons-vue`（侧栏 / 空态 / 箭头 / 星级；禁止用字符冒充图标）
- 品牌图：源文件 `assets/brand.png`；后台 favicon / apple-touch / 侧栏标已提交于 `admin/public/`
- 元主题色：`admin/index.html` 与 `admin/public/site.webmanifest` 使用 `#3452b8`
- UI 规范：[`docs/ui-guidelines.md`](ui-guidelines.md)

业务页应优先使用 `var(--brand)` / `var(--space-*)` 等变量，避免硬编码旧绿色 / 焦橙 / 米纸色或任意像素间距，也避免 &lt; 12px 字号。

## 2. 顾客端小程序：蜜雪式大红

顾客端（`uniapp/`）面向点餐场景，采用大红主色 + 浅灰底 + 白卡片，与管理后台靛蓝刻意区分。

| Token / 变量 | 色值 | 用途 |
| --- | --- | --- |
| `--savor-brand` / `$savor-brand` | `#e60012` | 主色：按钮、价格、选中态、tabBar selected |
| `--savor-brand-dark` | `#c40010` | 主色加深 / Hero 渐变起点 |
| `--savor-ink` / `$savor-ink` | `#1a1a1a` | 正文 |
| `--savor-muted` | `#8c8c8c` | 次级说明 |
| `--savor-muted-strong` / `$savor-muted-strong` | `#595959` | 次级强调（红底上勿用浅灰字） |
| `--savor-cream` / `$savor-cream` | `#f5f5f5` | 页面底 |
| `--savor-paper` | `#ffffff` | 卡片 |
| `--savor-radius` / `$savor-radius` | `24rpx` | 卡片圆角 |
| `--savor-shadow` / `$savor-shadow` | `0 8rpx 24rpx rgba(0,0,0,0.06)` | 卡片阴影 |
| `--savor-shadow-strong` | `0 12rpx 32rpx rgba(0,0,0,0.1)` | 底栏 / 强层级 |

辅助色：绿色 `#2f9b5a`（到店 / 成功倾向）、藏青 `#1d3557`（会员徽章）、暖橙 `#d97706`（次要入口）。

### 顾客端落地位置

- 全局 CSS 变量与 `.savor-card`：[`uniapp/src/App.vue`](../uniapp/src/App.vue)
- SCSS 变量：[`uniapp/src/uni.scss`](../uniapp/src/uni.scss)
- 共享图标：[`uniapp/src/components/SavorIcon.vue`](../uniapp/src/components/SavorIcon.vue)
- tabBar：[`uniapp/src/pages.json`](../uniapp/src/pages.json) + [`uniapp/src/static/tab/`](../uniapp/src/static/tab/)

红底上的正文 / 副文案必须用近白（`#ffffff`）并保证对比度；禁止在大红 Hero 上使用 `#8c8c8c` 一类浅灰字。
