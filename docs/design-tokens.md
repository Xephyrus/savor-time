# Design Tokens（好食光 / SavorTime）

双方共用的品牌色体系。**管理后台（`admin/`）已落地**；点餐端（`uniapp/`）仍使用旧焦橙米纸，后续迁移时对齐本文。

交互与可读性细则见 [UI 规范](ui-guidelines.md)。

## 品牌方向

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

## 字体与字号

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

## 状态色（订单 / 桌台 / 打印）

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

## 管理后台落地位置

- Token：[`admin/src/styles/tokens.css`](../admin/src/styles/tokens.css)
- Element Plus 映射与组件表面：[`admin/src/styles/element-theme.css`](../admin/src/styles/element-theme.css)
- 全局引入：[`admin/src/style.css`](../admin/src/style.css)（在 Element 默认 CSS 之后加载）
- UI 规范：[`docs/ui-guidelines.md`](ui-guidelines.md)

业务页应优先使用 `var(--brand)` 等变量，避免硬编码旧焦橙 / 米纸色，也避免 &lt; 12px 字号。

## 点餐端迁移（待办）

将 [`uniapp/src/uni.scss`](../uniapp/src/uni.scss) 中的 `$uni-color-primary` 等与页面硬编码色，逐步替换为与上表一致的主色 / 纸色 / 墨色；Wot Design Uni 主题变量同步主色即可。
