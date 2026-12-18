# Design Tokens（好食光 / SavorTime）

项目存在**两套视觉**：管理后台（运营台）与顾客端小程序（点餐）。颜色体系分开维护，不要互相覆盖。

交互与可读性细则见 [UI 规范](ui-guidelines.md)。

## 1. 管理后台：焙茶绿运营台

炭墨运营台 + **焙茶绿**主色 + **琥珀**点缀。避开 Element Plus 默认蓝，也不再沿用旧焦橙 `#e86834`。

| Token | 色值 | 用途 |
| --- | --- | --- |
| `--brand` | `#2f6a4e` | 主色：按钮、链接、选中态、主指标卡 |
| `--brand-dark` | `#1f4d38` | 主色加深（按下 / 深底） |
| `--brand-light` | `#4a8a68` | 主色提亮（悬停） |
| `--brand-soft` | `#e6f2eb` | 主色浅底 |
| `--accent` | `#b7791f` | 强调：占用态、少量徽章（勿做大面积主色） |
| `--accent-dark` | `#8f5f18` | 强调加深 |
| `--accent-soft` | `#f5efdf` | 强调浅底 |
| `--ink` | `#1a1f1c` | 正文 |
| `--ink-soft` | `#3f4742` | 次级文字（保证浅底对比） |
| `--ink-muted` | `#5c6560` | 弱提示（仍须 ≥ AA） |
| `--paper` | `#f2f4f2` | 页面底（冷灰绿，避免米奶油感） |
| `--surface` | `#fbfcfb` | 卡片 / 面板 |
| `--line` | `#d9e0db` | 描边 |
| `--sidebar` | `#101412` | 侧栏深炭绿 |
| `--sidebar-text` | `#ffffff` | 侧栏主文案（近白，高对比） |
| `--sidebar-muted` | `#d5ddd7` | 侧栏次级文案 |
| `--danger` | `#b42318` | 危险 / 退款 |
| `--warning` | `#c9782c` | 警告（与 accent 同族） |
| `--success` | `#3f6b54` | 成功（与 brand 同族） |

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

### 状态色（订单 / 桌台 / 打印）

| Token | 场景 |
| --- | --- |
| `--tone-waiting` | 待支付等中性等待 |
| `--tone-paid` | 已支付 / 待接单（琥珀） |
| `--tone-cooking` | 制作中（焙茶绿） |
| `--tone-ready` | 待取餐 |
| `--tone-done` | 已完成 |
| `--tone-closed` | 已关闭 |
| `--tone-refund` | 退款中 / 已退款 |

对应软底色为同名 `--*-soft`。

### 管理后台落地位置

- Token：[`admin/src/styles/tokens.css`](../admin/src/styles/tokens.css)
- Element Plus 映射与组件表面：[`admin/src/styles/element-theme.css`](../admin/src/styles/element-theme.css)
- 全局引入：[`admin/src/style.css`](../admin/src/style.css)（在 Element 默认 CSS 之后加载）
- 图标：`@element-plus/icons-vue`（侧栏 / 空态 / 箭头 / 星级；禁止用字符冒充图标）
- 品牌图：源文件 `assets/brand.png`；后台 favicon / apple-touch / 侧栏标运行 `pnpm brand:admin` 写入 `admin/public/`
- UI 规范：[`docs/ui-guidelines.md`](ui-guidelines.md)

业务页应优先使用 `var(--brand)` 等变量，避免硬编码旧焦橙 / 米纸色，也避免 &lt; 12px 字号。

## 2. 顾客端小程序：蜜雪式大红

顾客端（`uniapp/`）面向点餐场景，采用大红主色 + 浅灰底 + 白卡片，与管理后台焙茶绿刻意区分。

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
