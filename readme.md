# SavorTime / 好食光

<p align="center"><img src="assets/brand-144x144.png" alt="SavorTime 好食光" width="120" height="120" /></p>

> **Savor every bite. Clean every plate.**  
> 品味每一口，吃光每一盘。

[![CI](https://github.com/Xephyrus/savor-time/actions/workflows/ci.yml/badge.svg?branch=master)](https://github.com/Xephyrus/savor-time/actions/workflows/ci.yml)
[![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com/)
[![UniApp Vue 3](https://img.shields.io/badge/UniApp-Vue%203-2B9939?style=flat-square)](https://uniapp.dcloud.net.cn/)
[![Vue 3](https://img.shields.io/badge/Vue-3-4FC08D?style=flat-square&logo=vuedotjs&logoColor=white)](https://vuejs.org/)
[![TypeScript 6.0](https://img.shields.io/badge/TypeScript-6.0-3178C6?style=flat-square&logo=typescript&logoColor=white)](https://www.typescriptlang.org/)
[![MySQL 9.7](https://img.shields.io/badge/MySQL-9.7-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Redis 8.8](https://img.shields.io/badge/Redis-8.8-DC382D?style=flat-square&logo=redis&logoColor=white)](https://redis.io/)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg?style=flat-square)](LICENSE)

SavorTime（好食光）是面向餐饮门店的点餐小程序项目。**Savor** 取“细细品味、享受美味”之意，**Time** 对应“食光／好时光”；它同时作为小程序、后端与管理后台的统一项目代号。

> **当前状态：顾客端小程序点餐（蜜雪式大红 UI + `SavorIcon`、底部 Tab：首页 / 点餐 / 订单 / 我的）、商家端运营、管理后台（Element Plus Icons、滑动筛选 Tab、品牌 favicon）、全额退款、支付/退款查单补单、打印重试、员工管理、历史经营报表、桌台开台/转台/并台、取餐码核销、KDS 看板、优惠券、会员积分、会员储值、多门店创建/资料设置、订单评价/商家回复、顾客退款申请 / 商家审核、门店图片上传 / Banner、员工交接班、上线前预检/部署清单、通用 HTTP 打印网关、独立微信授权登录页、本地模拟登录与局域网真机联调已打通；PHP 平台基线 8.5.14。部分退款、分账、具体厂商云打印协议、会员储值、平台级租户与更多营销能力尚未完成。**
>
> 已实现微信登录 / JWT、菜单、购物车、幂等下单、订单查询 / 取消、微信支付 v3 预下单与回调验签解密、支付后打印任务、待支付超时关单、员工门店角色、商家接单 / 出餐 / 完成 / 清台、桌台开台 / 转台 / 并台、菜单与库存管理、经营概览、管理后台、UniApp 顾客端扫码点餐全流程（含滑动订单 Tab、领券与积分展示），以及全额退款、退款回调 / 主动查单、待处理支付对账补单、打印任务重试、员工账号、历史经营报表、取餐码核销、KDS 看板、优惠券与会员积分；真实云打印机适配、分账、营销与部分运营能力仍在后续阶段，**当前版本不能直接用于真实收款或生产点餐**。

项目范围与约束以 [项目规划](docs/plan.md)、[数据库与状态机设计](docs/sql.md) 和 [PHP 代码约定](docs/php-conventions.md) 为准。本 README 记录初始化后的真实状态、启动方式和开发约定。

## 技术栈

| 模块 | 目录 | 已落地的选型 |
| --- | --- | --- |
| REST API | `api/` | PHP 8.5.14、Laravel 13、MySQL、Redis、Predis 3.9、PHPUnit 12、Laravel Pint、Laravel Boost |
| 顾客端 / 商家端小程序 | `uniapp/` | UniApp（Vue 3.4.38 + TypeScript 6.0 + Vite 6.4.6 + Pinia 2.2.4）、自研 `SavorIcon` |
| 平台管理后台 | `admin/` | Vue 3.5.48 + TypeScript 6 + Vite 8.4.6 + Pinia 4 + Vue Router 4 + Element Plus 2.14 + `@element-plus/icons-vue` + Axios |
| 前端工作区 | 根目录 | pnpm workspace（`admin` + `uniapp`），`packageManager` 锁定 **pnpm 12.30.1** |

版本选择说明：

- Laravel 13 是规划文档允许的选型之一，当前 PHP 8.5 环境可正常运行；`api/composer.json` 把 Composer 平台 PHP 固定为 `8.5.14`，避免本地解析出偏离生产基线的依赖。
- UniApp 使用官方 `vue3` tag 上当前的 `@dcloudio/* 3.0.0-5030920261208003`（2026-12-08 构建）；其内部编译器仍锁定 Vue 3.4.21、`@vue/*` 3.4.21 与 `vite` 5.2.8 peer 声明。项目已升级至 Vue 3.4.38（3.4 最新补丁）、TypeScript 6.0.3、`vue-tsc` 3.4.5、`@vue/tsconfig` 0.9.1、Pinia 2.2.4。
- `pnpm-workspace.yaml` 中的 scoped overrides：将 UniApp 的 Vite 固定到 6.4.6（含对应包的 `vite:peer`）、把 DCloud 锁定的 `@vue/*` 3.4.21 对齐到 3.4.38，并以 `sass-embedded:optional: '-'` 跳过可选依赖；同时覆盖 esbuild / express / postcss / ws / jimp / `@intlify/*` / `@vue/server-renderer` / `phin` 等传递依赖的安全补丁。已弃用的 `ignoredOptionalDependencies` / `peerDependencyRules` 已迁到上述 `:optional` / `:peer` 写法，避免 pnpm 12.30+ 告警并为 pnpm 13 做准备。DCloud 发布新版本后应重新评估并移除不必要的 override。
- 当前 `pnpm audit --registry=https://registry.npmjs.org` 与 `composer audit` 均无已知漏洞。不要直接把 UniApp 的 Vue 升到 3.5 或移除上述 override，否则可能与 DCloud 编译器不兼容。管理后台使用 Vite **8.4.6**，与 UniApp 的 Vite 6 并存于同一 workspace，勿全局覆盖 `vite:peer`。
- 规划文档建议 Predis 2.x；因安全公告改用 **Predis 3.9**（`composer.json` 约束 `^3.9`）。本地无需 `ext-redis`，生产也可改用 `phpredis >= 6.2`。`CACHE_STORE=redis` 时本机必须先启动 Redis，否则管理后台登录等依赖缓存 / 限流的接口会返回「服务暂时不可用」。
- 小程序 UI 选用自研 `SavorIcon`；管理后台选用 Element Plus + `@element-plus/icons-vue`（禁止用字符冒充图标）。
- 本地 / CI PHP 基线为 **8.5.14**（2026-12-17 官方紧急安全补丁）；生产同分支须 ≥ 8.5.14。

## 目录结构

```text
.
├── api/                         # Laravel REST API
│   ├── app/
│   │   ├── Enums/               # 统一错误码
│   │   ├── Exceptions/          # 业务异常、API 异常渲染
│   │   ├── Http/                # 控制器、traceId 中间件
│   │   └── Support/             # 统一响应 ApiResponse
│   ├── config/                  # 数据库、Redis、微信服务配置
│   ├── database/migrations/     # 业务表与框架表迁移
│   ├── routes/api.php
│   ├── tests/Feature/           # 健康检查、traceId、异常响应、表结构测试
│   └── .env.example
├── uniapp/                      # UniApp 顾客端 / 商家端共用工程
│   ├── src/api/                 # uni.request 统一请求层
│   ├── src/components/          # 共享 UI（如 SavorIcon）
│   ├── src/pages/index/         # 顾客首页（Hero / 会员卡 / 入口）
│   ├── src/pages/menu/          # 点餐
│   ├── src/pages/orders/        # 订单列表（滑动 Tab）
│   ├── src/pages/mine/          # 我的
│   ├── src/pages/login/         # 微信授权登录页（头像 / 昵称）
│   ├── src/static/tab/          # 底部 tabBar 图标
│   ├── src/stores/              # Pinia 状态
│   ├── src/types/               # 共享接口类型
│   ├── src/manifest.json        # 小程序 AppID 等配置
│   ├── src/pages.json           # 页面、tabBar 与 easycom 配置
│   └── scripts/patch-mp-vendor.mjs # 微信小程序构建产物兼容补丁
├── admin/                       # Vue 3 平台管理后台
│   ├── public/                  # favicon / apple-touch / brand-mark / webmanifest
│   ├── src/api/                 # Axios 请求层
│   ├── src/layouts/             # 后台骨架布局（品牌图 + 导航图标）
│   ├── src/router/              # 路由
│   ├── src/stores/              # Pinia 状态
│   └── src/views/               # 经营概览 / 订单 / 菜单 / 优惠券等业务页
├── docs/
│   ├── plan.md                  # 项目规划
│   ├── sql.md                   # 核心库表与状态机设计
│   ├── php-conventions.md       # PHP / Laravel 类型与语言服务约定
│   ├── design-tokens.md         # 品牌色与间距：后台靛蓝 + 杏橙 / 顾客端大红
│   ├── ui-guidelines.md         # Admin / 顾客端 UI 规范
│   └── deployment-checklist.md  # 上线前预检 / 部署 / 安全清单
├── assets/                      # 品牌源图（brand.png → 后台 favicon 等）
├── package.json                 # 根工作区脚本
├── pnpm-workspace.yaml
├── pnpm-lock.yaml
└── README.md
```

## 已完成内容

### 后端基础

- 初始化 Laravel 13 API 工程，配置根路由与 `/api` 路由。
- `GET /api/health` 健康检查；返回统一响应结构。
- 统一响应 `{ code, message, data, traceId }`，错误码集中在 `App\Enums\ErrorCode`。
- 全局 traceId：请求可携带合法的 `X-Trace-Id`，否则生成 UUID；响应头和 JSON 中的 `traceId` 保持一致，并写入 Laravel `Context` 供日志与队列关联。
- API 异常统一渲染为 JSON：绑定 `BizException`、参数校验、鉴权、404、405、限流和兜底 500；未知系统错误不向客户端暴露堆栈。
- 根据 [数据库设计](docs/sql.md) 生成 10 张核心业务表的迁移：`stores`、`tables`、`categories`、`dishes`、`dish_skus`、`orders`、`order_items`、`payment_transactions`、`print_jobs`、`idempotency_records`。
- 金额字段使用无符号整数“分”；核心业务表带 `store_id`；订单号、桌码、支付单号在 MySQL 使用二进制排序规则。
- 已按参考项目 `spring-breeze-mall` 的本机开发连接方式初始化 MySQL：共用本机 `127.0.0.1:3306` 实例与本地 `root` 账号，SavorTime 使用独立数据库 `savor_time`（`utf8mb4_0900_ai_ci`），没有改动参考项目的 `breeze` 库。29 个迁移已应用，当前共 28 张表（10 张核心业务表、`store_users`、`coupons`、`user_coupons`、`member_accounts`、`member_point_transactions`、`member_stored_value_transactions`、`order_reviews`、`order_refund_applications`、`store_shifts` 与 9 张 Laravel 框架表）。
- MySQL 会话时区固定为 `+08:00`，与参考项目 `serverTimezone=Asia/Shanghai` 及 Laravel 的 `APP_TIMEZONE=Asia/Shanghai` 保持一致。
- `.env.example` 提供 MySQL、Redis、Predis 以及微信小程序 / 微信支付 API v3 的配置占位；真实数据库密码只保存在被 Git 忽略的 `api/.env`，不含在版本库中。
- 顾客鉴权：`POST /api/auth/wechat` 通过微信 `jscode2session` 换取 openid，首次登录自动建用户；签发独立密钥的 HS256 访问令牌（JWT）与可轮换刷新令牌；退出登录会拉黑当前访问令牌并撤销刷新令牌；刷新令牌与黑名单存于缓存（生产为 Redis）。
- 菜单：`GET /api/menu` 返回启用中的分类、菜品、SKU 与可售状态，支持用 32 位桌码 token 识别桌台，菜单数据缓存（默认 300 秒）。
- 购物车：按「用户 + 门店 + 桌台」隔离，支持查看、设置 SKU 数量、移除单商品与清空；校验跨店 SKU、上下架、售罄、库存与数量，购物车存缓存并带 TTL（默认 120 分钟）。
- 订单：`POST /api/orders` 支持堂食 / 自提、直接传商品或从购物车下单、桌码或桌台 ID、备注、餐具与就餐人数；金额按整数分计算并保存菜品 / 规格 / 价格 / 属性快照。
- 幂等与并发：下单使用 `client_token` + 幂等记录，重复请求返回首次订单且不重复扣库存；事务内按 SKU 顺序加行锁并原子扣减有限库存，桌台行锁占用与状态校验，异常自动回滚；取消待支付订单时通过状态机转为 `CLOSED` 并释放库存和桌台。
- 订单状态机：`WAIT_PAY → PAID → PREPARING → READY → COMPLETED`、`WAIT_PAY → CLOSED`、已支付阶段进入 `REFUNDING → REFUNDED / 原已支付状态`；所有状态更新带期望旧状态与版本号条件，支付、退款、取消及商家接单 / 出餐 / 完成均已复用。
- 微信支付：`POST /api/orders/{orderNo}/pay` 创建 / 复用待处理流水并调用微信支付 API v3 JSAPI 预下单，返回 `appId` / `timeStamp` / `nonceStr` / `package` / `signType` / `paySign`；请求使用商户私钥 RSA-SHA256 签名，`out_trade_no` 使用订单号。
- 支付回调：`POST /api/pay/notify` 校验平台证书序列号、签名与时间窗，使用 APIv3 密钥解密 AES-256-GCM 资源，校验 `appid` / `mchid` / 金额后在同一事务内将订单 `WAIT_PAY → PAID`、写成功流水并创建厨房单与前台小票打印任务；重复回调按成功流水幂等返回。
- 退款：`POST /api/store/orders/{orderNo}/refund` 支持对 `PAID / PREPARING / READY` 订单发起**全额**退款，需要 `orders.refund` 权限；写入 `type=2` 的退款流水、将订单推进到 `REFUNDING`，并调用微信支付 API v3 退款接口（请求签名、`out_refund_no=RF+order_no`、原路退回）。`REFUND.SUCCESS` 回调将订单推进到 `REFUNDED`、记录 `refund_amount` 并释放桌台为待清台；`REFUND.CLOSED / ABNORMAL` 会回退到退款前状态并标记退款失败，可再次调用同一接口重试。重复回调与重复请求复用同一条退款流水，退款金额 / 订单号不匹配返回 `40030`。
- 打印与超时：支付成功只入队两条 `print_jobs`（后厨单 / 前台小票）；`print:process` 处理到期任务，失败按指数退避重试（默认最多 5 次）后标记失败，并可通过 `GET /api/store/print-jobs` 查看、`POST /api/store/print-jobs/{printJob}/retry` 重新排队；`orders:close-expired` 扫描超时未支付订单，有支付流水时先向微信查单（`SUCCESS` 补记已支付，`NOTPAY` 等未支付状态才关单释放库存与桌台，查询失败则保守跳过）。`orders:close-expired` 与 `print:process` 每分钟运行。`PRINT_DRIVER=log` 仅模拟打印成功；设置 `PRINT_DRIVER=http`、`PRINT_WEBHOOK_URL`、`PRINT_WEBHOOK_SECRET` 后，每笔任务会向打印服务发送 JSON 作业（`event=print.job`、门店 / 订单 / 类型 / 载荷），并带 `X-Savor-Signature` HMAC-SHA256 签名，支持超时与非 2xx 失败重试。通用 HTTP Webhook 需由厂商桥接服务或自建打印服务消费，具体厂商原始协议未内置。
- 对账补单：`payments:reconcile` 每 5 分钟查询待处理的支付流水与退款流水并向微信主动查单；支付 `SUCCESS` 走同一套幂等入账并生成打印任务，退款最终状态复用退款回调处理逻辑，查询失败只记录计数并在下个周期再试。命令已加入调度器。
- 商家权限与登录：新增 `store_users` 与 `StoreRole`（owner / manager / cashier / kitchen）权限矩阵；`POST /api/admin/auth/login` 使用邮箱 + 密码登录并返回 JWT、所属门店与权限集合；`GET /api/admin/auth/me` 查询当前员工身份；`php artisan savor:staff` 可创建 / 更新员工并绑定门店角色，密码交互输入且不回显。
- 本地管理后台种子用户：在 `api/.env` 配置 `ADMIN_SEED_EMAIL`、`ADMIN_SEED_PASSWORD`、`ADMIN_SEED_STORE_ID`（默认邮箱 `admin@example.com`、门店 ID `1`），然后在 `api` 目录执行 `php artisan db:seed --class=AdminUserSeeder`。Seeder 可重复执行；若配置的门店 ID 不存在，会创建本地示例门店并将账号绑定为所有者；只允许在非生产环境运行，密码不得提交到版本库。
- 商家订单：`GET /api/store/orders` 按可访问门店和状态分页查询；`POST /api/store/orders/{orderNo}/accept|ready|complete` 通过状态机推进 `PAID → PREPARING → READY → COMPLETED`，完成时记录 `completed_at` 并把桌台置为待清台；无权限返回 403，跨门店访问返回 404。
- 桌台：`GET /api/store/tables` 列出可访问门店桌台；`POST /api/store/tables/{table}/clean` 仅允许把待清台重置为空闲，占用中桌台拒绝清台。`POST /api/store/tables/{table}/open` 可将空闲桌台开台（不生成订单）；已开台且未下单的桌台仍允许顾客扫码下单。`POST /api/store/tables/{table}/transfer` 将进行中订单转到空闲目标桌台，`POST /api/store/tables/{table}/merge` 将订单并入已开台且尚未下单的目标桌台；原桌台进入待清台，目标桌台承接订单；占用目标、待清台目标、跨店目标与无订单源桌台都会被拒绝。
- 取餐码与核销：下单时生成全局唯一的 6 位取餐码（去除易混淆字符），顾客订单详情、商家订单工作台和 KDS 均可查看；`POST /api/store/orders/{orderNo}/verify` 需要 `orders.complete` 权限，只允许 `READY` 订单并校验取餐码，成功后订单完成、桌台待清台；原有员工确认 `complete` 仍保留。管理后台新增三列 KDS 看板（待接单 / 制作中 / 待取餐），每 15 秒自动刷新，可接单与出餐。
- 菜单与经营数据：`GET /api/store/menu` 返回门店全部（含停用）分类、菜品与规格；分类、菜品、规格支持新增 / 修改 / 删除，菜品创建时至少带一个规格，最后一条规格不可删除，分类下还有菜品不可删除；所有菜单变更都会刷新顾客菜单缓存。`GET /api/store/dashboard` 返回当日订单数、支付订单数、营业额、客单价、各状态订单数、桌台状态计数和热销菜品 Top 5（需要 `reports.view`）。
- 员工管理：`GET /api/store/staff?store_id=`、`POST /api/store/staff`、`PATCH /api/store/staff/{storeUser}`、`DELETE /api/store/staff/{storeUser}` 支持门店所有者创建员工账号、调整角色、启停与移除；需要 `staff.manage` 权限，其他角色或跨门店访问会被拒绝。系统禁止移除、停用或降级最后一名启用中的所有者（`40990`）。
- 历史报表：`GET /api/store/reports?store_id=&start_date=&end_date=` 返回区间订单数、已支付订单数、营业额、退款金额、净营业额、客单价、订单状态分布、每日明细与热销菜品 Top 10；不传日期默认最近 7 天，日期范围最长 366 天。管理后台提供日期范围选择与报表展示。
- 优惠券：`coupons`（门店优惠券，当前仅固定金额满减券）与 `user_coupons`（用户领取记录）及订单 `user_coupon_id`。员工可用 `GET/POST /api/store/coupons` 与 `PATCH/DELETE /api/store/coupons/{coupon}` 管理优惠券（需要 `marketing.manage`）；顾客可匿名浏览 `GET /api/coupons?store_id=`、登录后领取 `POST /api/coupons/{coupon}/claim` 与查看 `GET /api/coupons/my?store_id=&status=unused|used|all`；领取受有效期、发放总量与每人限领约束。下单可传 `user_coupon_id`，事务内校验归属 / 状态 / 门槛并计算 `discount_amount` 与 `pay_amount`（实付至少 ¥0.01）；待支付订单取消、超时关闭或全额退款成功都会返还优惠券，已领取过的优惠券只能停用不能删除。
- 会员积分：`member_accounts`（按门店 + 用户保存积分余额与累计积分）与 `member_point_transactions`（获得 / 抵扣 / 返还 / 退款冲销 / 人工调整流水），订单记录 `points_used`、`points_earned`。顾客可查询 `GET /api/member/points?store_id=`（余额、累计积分、最近 20 条流水）；下单可传 `points_to_use`，1 积分抵扣 ¥0.01，至少保留 ¥0.01 实付；支付成功按实付金额每满 ¥1 获得 `POINTS_EARN_PER_YUAN` 积分（默认 1 分）；取消 / 超时关闭返还已用积分，退款成功返还已用积分并冲销已获得积分。门店可用 `POST /api/store/members/points/adjust`（`{store_id,user_id,points_delta,remark?}`，需要 `marketing.manage`）人工调整积分，余额不足时返回 `42240`。
- 会员储值：`member_accounts` 保存 `stored_value_balance` / `lifetime_stored_value`（分为单位），`member_stored_value_transactions` 记录抵扣 / 返还 / 人工调整流水，订单记录 `stored_value_used`。顾客用 `GET /api/member/stored-value?store_id=` 查询余额与最近 20 条流水；下单可传 `stored_value_to_use`，在优惠券与积分之后继续抵扣（至少保留 ¥0.01 实付）。待支付订单取消 / 超时关闭或全额退款成功时自动返还储值。门店用 `GET /api/store/members?store_id=&keyword=&page=&per_page=` 查看会员账户，`POST /api/store/members/stored-value/adjust`（`{store_id,user_id,amount_delta,remark?}`，需要 `marketing.manage`）人工充值或扣减，余额不足 / 超过本单可用金额返回 `42250`。当前储值为门店人工充值基础能力，不包含微信在线充值、提现或跨门店通用。
- 管理后台：新增员工登录页、路由权限守卫、门店切换、经营概览、订单工作台（接单 / 出餐 / 完成取餐 / 核销取餐码 / 全额退款 / 重试退款）、KDS 出餐看板（自动刷新 / 三列视图）、桌台管理（清台 / 开台 / 转台 / 并台）、菜单管理（分类 / 菜品 / 规格 / 价格 / 库存 / 上下架 / 封面本地上传）、优惠券管理页（固定金额满减券的新增、编辑、启停、删除、库存与有效期）、评价管理页（评分筛选 / 平均分 / 商家回复）、退款申请页（待处理 / 已同意 / 已拒绝筛选，同意退款 / 拒绝原因）、交接班页（开始 / 结束交接班，当班订单 / 实收 / 退款 / 净额实时汇总与历史快照）、会员储值页（会员搜索 / 积分与储值余额 / 人工充值或扣减）、门店设置页（资料 / Banner 上传 / 营业时间 / 创建新门店）、经营报表页（日期范围、指标、每日明细、热销榜）、打印任务页（状态 / 类型筛选、重打 / 重新排队）和员工管理页（新增、改角色、启停、移除）。前端通过统一 API 客户端携带 JWT，401 会清理本地会话并回到登录页。
- 顾客端 UniApp：首页支持扫描桌码、读取小程序码 `scene`、手动粘贴桌码链接 / 32 位桌码；菜单页按分类浏览多规格菜品、展示库存 / 售罄并加入购物车；结算页确认堂食 / 自提、备注、餐具与就餐人数并幂等下单；订单页支持状态筛选与加载更多；订单详情展示出餐进度、菜品与金额，支持待支付订单继续微信支付、取消订单与下拉刷新。访问令牌自动附加，401 时尝试用刷新令牌轮换并重试原请求。
- `/api/menu` 现在支持只传 `table_token` 自动定位门店与桌台；同时传 `store_id` 与 `table_token` 时会校验二者属于同一门店，否则返回 `40420`。
- 167 个自动化测试（1565 个断言），覆盖退款申请（提交 / 查询 / 重复与状态限制 / 列表筛选 / 同意退款触发全额退款 / 拒绝原因 / 拒绝后重新申请 / 权限与跨店保护）、会员储值（人工充值 / 扣减 / 流水 / 会员搜索 / 下单抵扣 / 组合抵扣 / 取消与超时返还 / 退款返还 / 余额不足 / 超限 / 权限与跨店保护）、员工交接班（开始 / 结束 / 唯一当班 / 当班流水快照 / 权限 / 跨店保护）、门店图片上传与 Banner 配置（权限 / 图片类型 / 文件大小 / 存储 URL）、独立微信登录页与模拟登录（本地可用、生产强制禁用并由预检阻断）、安全响应头、再来一单（归属 / 购物车合并 / 规格不可售 / 库存不足 / 无部分写入）、订单评价（已完成订单 / 每单一次 / 越权 / 评分筛选 / 商家回复）、HTTP 打印 Webhook 签名 / 配置缺失 / 服务失败、上线前预检（环境 / 密钥 / 数据库 / 迁移 / 缓存 / 微信支付配置 / 存储权限）、员工登录 / 权限矩阵 / 命令建号、员工管理越权与最后所有者保护、多门店创建与门店资料编辑 / Owner 权限 / 跨店保护、营业时间展示、商家订单完整流转与越权拒绝、清台限制、桌台开台 / 转台 / 并台及目标冲突与跨店保护、已开台未下单桌台接受顾客订单、取餐码生成与核销 / 权限 / 状态 / 错误码校验、优惠券创建 / 领取 / 限领 / 库存 / 订单折扣 / 幂等 / 取消与超时返还 / 退款返还 / 越权保护、会员积分奖励 / 抵扣 / 余额不足 / 超限 / 取消与超时返还 / 退款返还与冲销 / 人工调整、菜单 CRUD 与缓存失效、经营数据聚合与历史区间报表、按桌码 token 定位门店、退款权限 / 状态 / 幂等 / 回调失败回退、支付与退款查单补单、打印任务列表与重试，以及此前的令牌、菜单、购物车、下单、支付回调加解密、打印、超时关单。

- 多门店与门店资料：`POST /api/stores`（仅当前已是某门店所有者的账号可调用）创建新门店并自动成为新门店 Owner；`GET /api/store/profile?store_id=` 与 `PATCH /api/store/profile` 维护当前门店名称、电话、地址、首页 Banner（`banner_url`）、营业起止时间；门店时间与 `banner_url` 在公开菜单载荷中返回。管理后台“门店设置”页可编辑当前门店资料、上传 Banner 与创建新门店，创建后顶栏门店切换器会刷新。
- 本地图片上传：`POST /api/store/uploads`（员工 JWT，需 `menu.manage` 或 `marketing.manage`）接收 `store_id`、`purpose`（`dish` / `banner` / `general`）与图片文件（jpg/png/webp，最大 2MB），写入 `public` disk 并返回绝对 URL；管理后台菜品封面与门店 Banner 共用上传组件，开发与部署需执行 `php artisan storage:link`。
- 员工交接班：`store_shifts` 记录每班的开班 / 结束员工、时间、备注与闭班快照；`GET /api/store/shifts/current?store_id=` 返回当班实时汇总，`GET /api/store/shifts?store_id=&page=&per_page=` 分页查看历史，`POST /api/store/shifts/open` 开始交接班（`{store_id, note?}`），`POST /api/store/shifts/{storeShift}/close` 结束交接班（`{note?}`）。同一门店同一时间只允许一个当班（事务锁门店 + 当班检查），所有接口需要 `orders.view` 且校验门店访问范围。当班汇总统计班次时间窗内支付的订单数、已完成数、实收、累计退款与净额，结束交接班时保存为不可变快照；管理后台新增“交接班”页展示与操作。

- 上线前预检：`php artisan savor:preflight` 检查 APP_KEY、独立 JWT_SECRET、运行环境与调试开关、数据库连接、未执行迁移、缓存读写、微信登录 / 支付配置与证书可读性、打印驱动和运行目录权限；`--strict` 会把所有告警视为阻断。应用响应增加 `X-Content-Type-Options`、`X-Frame-Options`、`Referrer-Policy` 与 `Permissions-Policy` 基础安全头。详细生产清单见 [上线前检查清单](docs/deployment-checklist.md)。

- 订单评价：`order_reviews` 保存已完成订单的星级（1–5）、文字、图片 URL（可选，最多 9 个）、商家回复与回复时间；每个订单只能评价一次，只有订单本人可提交 / 查看，未完成订单会被拒绝。顾客接口为 `GET/POST /api/orders/{orderNo}/review`；商家用 `GET /api/store/reviews?store_id=&rating=&page=&per_page=` 查看评价 / 平均分，`POST /api/store/reviews/{orderReview}/reply` 回复，需要 `orders.view` 权限。
- 再来一单：`POST /api/orders/{orderNo}/reorder`（可选 `{table_id}`）仅允许订单本人把历史订单菜品重新加入购物车；先合并已有购物车数量并校验全部 SKU 仍可售 / 归属门店 / 库存充足，校验失败时不会产生部分加购。顾客端订单详情在当前门店一致时显示“再来一单”按钮，成功后进入结算页。
- 退款申请与审核：`order_refund_applications` 记录顾客对 `PAID / PREPARING / READY` 订单的全额退款申请，状态为 `0 待处理 / 1 已同意退款 / 2 已拒绝`，附申请理由、审核备注、审核员工与时间。顾客用 `GET/POST /api/orders/{orderNo}/refund-application` 查询 / 提交；每个订单同时只能存在一个待处理或已同意申请，拒绝后可重新申请。员工用 `GET /api/store/refund-applications?store_id=&status=&page=&per_page=` 查看列表，`POST /api/store/refund-applications/{refundApplication}/approve` 同意（复用现有全额退款与微信幂等流程，订单进入 `REFUNDING`），`POST /api/store/refund-applications/{refundApplication}/reject`（JSON `{note}`）拒绝并保存原因；均需要 `orders.refund` 权限。管理后台新增退款申请页，顾客订单详情可提交 / 查看状态与门店回复。当前同意后仍由支付回调 / 主动查单完成最终退款，不支持部分金额退款。

### 顾客端 / 商家端（UniApp）

- 初始化可编译的 UniApp 工程，仅保留当前需要的 H5 与微信小程序平台包，避免引入无关端侧依赖。
- 接入 Pinia、自研 `SavorIcon`、统一 `uni.request` 封装与 API 错误类型。
- 完成顾客端页面：`pages/index/index`（首页 Hero；有门店 `banner_url` 时展示 Banner 图 / 会员卡 / 入口）、`pages/menu/menu`（分类菜单、多规格、购物车、领券入口）、`pages/coupons/coupons`（领券中心、我的优惠券、领取与去使用）、`pages/checkout/checkout`（确认订单、优惠券选择、积分抵扣、优惠与实付试算）、`pages/orders/orders`（我的订单）、`pages/order/detail`（订单详情、支付、取消与出餐进度、取餐码、积分抵扣 / 奖励、完成后评价与商家回复、再来一单）、`pages/mine/mine`（我的：资产、权益与服务入口）。
- **顾客端视觉（蜜雪式大红）**：主色 `#E60012`，浅灰底 `#F5F5F5`，白卡片；底部原生 `tabBar` 为「首页 / 点餐 / 订单 / 我的」；共享 `SavorIcon`（色块入口 + bare 箭头/加减/勾选/搜索/购物车等）与 `--savor-*` CSS 变量（见 `uniapp/src/App.vue`、`uni.scss`）；页面内禁止用 `›` / `+` / `−` / 空态单字等文本冒充图标。管理后台使用靛蓝 + 杏橙运营台主题，两套视觉并存。
- **订单列表交互**：`全部 / 进行中 / 已结束` 支持点击与左右滑动切换；按 Tab 缓存列表，静默刷新避免整页闪白；空态使用固定骨架 + 文案交叉淡入，避免尺寸跳动。
- 微信登录：独立 `/pages/login/login` 授权页（可选头像、昵称），`uni.login` 获取 code 后调用 `/api/auth/wechat`；访问令牌、刷新令牌与用户资料保存在本地存储，加入购物车、下单、领券与查看订单前由路由守卫跳转授权页并携带 `redirect`。跳转使用延迟 `reLaunch` 合并，避免微信 `routeDone webviewId` 报错；请求层兼容字符串 / 对象响应封装并区分超时与代理网络提示。
- 移动端适配：使用 `getWindowInfo` / `getDeviceInfo` 与 CSS `env()` / `constant()` 处理刘海与底部安全区，固定底栏使用 JS 兜底；页面导航统一走安全跳转工具（Tab 页用 `switchTab`）。微信小程序构建后自动运行 `scripts/patch-mp-vendor.mjs`，清理已知 `getSystemInfoSync` 回退引用以减少基础库弃用提示（只改构建产物，不改 `node_modules`）。
- 本地联调：支持在 `api/.env` 使用 `WECHAT_MINI_MOCK=true`（或 local 环境留空 AppSecret 自动模拟）跳过微信服务器换取 mock openid；生产环境强制禁用，`savor:preflight` 会阻断。`uniapp/.env.development` 默认指向局域网地址，`pnpm api:serve` 监听 `0.0.0.0:8000`。
- 已配置开发环境 API 地址、H5 端口 `5174`、小程序构建输出与 `.env` 示例；已通过 `vue-tsc --noEmit`、微信小程序构建、H5 构建与 GitHub Actions。

> 本地 H5 适合做页面预览：可带 `store_id` 或 `table_token` 查询参数直接进入菜单；H5 不支持真实微信登录与微信支付，完整流程需在微信小程序中运行，并由后端配置真实的微信登录与支付凭据。

### 管理后台

- 基于 Vue 3 + Vite + TypeScript、Element Plus、`@element-plus/icons-vue`、Pinia、Vue Router、Axios 搭建响应式管理后台。
- 完成员工登录、JWT 持久化、按门店角色权限显示导航与路由守卫；多门店账号可在顶栏切换当前门店。
- 完成经营概览、订单工作台（接单 / 出餐 / 完成取餐 / 全额退款 / 重试退款）、桌台管理（状态总览 / 清台）、菜单管理、经营报表（日期范围 / 指标 / 每日明细 / 热销榜）、打印任务（筛选 / 重打）和员工管理（新增 / 改角色 / 启停 / 移除）。
- 视觉主题为靛蓝 + 杏橙 + 冷灰蓝 token，Element Plus 已映射同一套 CSS 变量；侧栏深海军蓝高对比；间距统一采用 4px 基准的 `--space-*` 与页面 / 卡片 / 工具栏语义 token；跨页面公共布局 / 空态 / 表单 / 分页 / 指标卡样式集中到 `admin/src/styles/shared.css`，SFC 仅保留页面独有样式；页面切换采用 140ms 内容区仅淡入并在切换后回到内容顶部，KDS 等实时看板跳过页面淡入；Noto Sans SC、PC 字号 ≥ 12px。详见 [Design Tokens](docs/design-tokens.md) 与 [UI 规范](docs/ui-guidelines.md)。
- **图标与品牌**：侧栏导航、空态、箭头、星级、按钮加号使用 Element Plus Icons；登录页 / 侧栏使用 `admin/public/brand-mark*.png`；favicon / apple-touch / webmanifest 已放在 `admin/public/`（源图见 `assets/brand.png`）。
- **筛选 Tab**：订单 / 优惠券 / 打印任务 / 评价等列表页使用等宽分段控件 + 滑动指示条（`--tab-count` / `--tab-active`）；切换时清空列表、固定 `list-shell` 高度并交叉淡入，避免内容区抖动。
- Element Plus 组件按页面按需导入，路由页面独立分包；首屏使用静态加载遮罩，避免 JS 初始化期间页面闪现。构建检查使用 `pnpm build:admin`，不要通过提高 chunk 警告阈值掩盖全量导入。
- 刷新按钮统一保持文字居中，加载图标覆盖显示而不改变按钮内容布局；分类 / 菜品编辑弹窗禁止点击遮罩误关闭，弹窗遮罩带背景模糊。菜单页适配窄屏分类列表与空分类状态。
- 开发环境由 Vite 将 `/api` 代理到 `http://127.0.0.1:8000`；端口 `5173`。
- 已通过 `pnpm typecheck`、`pnpm build` 与 GitHub Actions 的前端构建。

### 明确尚未实现

以下内容尚未完成，**当前代码不能视为已实现**：

- 会员等级 / 积分商城、套餐、拼团；当前会员积分仅支持按实付获得与下单抵扣，会员储值仅支持门店人工充值与下单抵扣，不包含微信在线充值。下单需使用 `user_coupon_id` 选择已领取的优惠券，旧的 `coupon_id` 字段明确拒绝。
- 部分退款、分账、提现与微信账单下载的全量对账；当前支持顾客提交全额退款申请并由门店审核，退款仍仅支持全额，`payments:reconcile` 仅主动查询待处理支付 / 退款流水，不下载微信日账单。
- 具体云打印机厂商的原始协议适配（当前提供通用 HTTP Webhook 作业接口，需要厂商桥接服务或自建打印服务消费）；`PRINT_DRIVER=log` 只是本地模拟驱动，不会向物理打印机出单，打印失败告警也只写应用日志。
- 评价图片上传与内容审核：当前 API 仅接受图片 URL 字符串，顾客端评价界面只支持文字评分，管理后台可按 URL 展示与查看。
- 平台级租户管理 / 计费、微信账单下载全量对账。
- UniApp 商家端（接单 / 核销分包）尚未实现，商家运营目前使用 Web 管理后台；顾客端 H5 只做页面预览，微信登录与支付需使用微信小程序。
- 真实微信登录 / 支付需在 `api/.env` 配置 `WECHAT_MINI_APP_ID` / `WECHAT_MINI_APP_SECRET`、`WECHAT_PAY_*` 私钥 / 证书路径、商户号、证书序列号、APIv3 密钥和公网 HTTPS `WECHAT_PAY_NOTIFY_URL`；未配置且未启用本地模拟登录时登录返回 `50320`、支付返回 `50330`。`WECHAT_MINI_MOCK` 只适用于本地 / 测试，生产环境即使误配也会被忽略并被 `savor:preflight` 阻断。自动化测试使用模拟网关和临时生成的测试证书，不连接真实微信。

## 本地启动

### 1. 环境要求

- PHP **8.5.14**（与 `composer.json` 平台基线一致；2026-12-17 官方紧急安全补丁），启用 `mbstring`、`fileinfo`、`intl`、`sodium`、`openssl`、`curl`、`zip`、`pdo_mysql`、`mysqlnd` 等扩展。
- Composer 2.x。
- MySQL 8.0+（本地验证使用 9.7.4；生产建议按规划选择 8.4 LTS 或受支持的 9.x）；Redis 7.4+（本地验证使用 8.8.1）。
- Node.js ≥ 22（本地验证使用 24.22.1，CI 使用 Node 24）、pnpm **12.30.1**（已写入 `packageManager`）。
- 预览微信小程序需安装微信开发者工具。

检查 PHP 扩展：

```bash
php -v
php -m
```

如果 `php -m` 中没有 `mbstring` 等扩展，请在对应 `php.ini` 中启用后重新打开终端。当前这台开发机已启用上述扩展。

### 2. 启动 API

在项目根目录执行：

```bash
cd api
composer install
```

当前工作区的 `api/.env` 已配置数据库连接并生成应用密钥，无需重复复制。全新环境才需要从 `.env.example` 创建环境文件（PowerShell 使用 `Copy-Item`，macOS / Linux 使用 `cp`），再生成密钥并填写自己的数据库密码：

```powershell
Copy-Item .env.example .env
php artisan key:generate
```

同时在 `.env` 中填写至少 32 字节的随机 `JWT_SECRET`（不要复用 `APP_KEY`；可用密码管理器生成）。PowerShell 7 可这样生成并追加：

```powershell
$jwt = [Convert]::ToHexString([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32)).ToLower()
Add-Content .env "JWT_SECRET=$jwt"
```

在 MySQL 中创建 SavorTime 的独立数据库：

```sql
CREATE DATABASE IF NOT EXISTS `savor_time`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
```

本机开发复用参考项目 `spring-breeze-mall` 所用的本机 MySQL 连接：`127.0.0.1:3306`、`root`，只把数据库名换成独立的 `savor_time`。把该本地密码写入 `api/.env` 的 `DB_PASSWORD`；不要写进 `.env.example` 或任何入库文件。`.env.example` 使用 `root` + `change-me` 占位，其他环境可以改用最小权限专用账号；生产环境不要使用 root。

`.env.example` 默认还指向本机 Redis `127.0.0.1:6379`、使用 `REDIS_CLIENT=predis`，与本机参考项目一致无需 Redis 密码。**联调前请先启动本机 Redis**（例如 Windows 上的 `redis-server`），再启动 API：购物车、JWT 刷新令牌、登录限流与队列均依赖 Redis；未启动时健康检查仍可能成功，但管理后台登录会 500。

当前本机数据库已经完成建库和迁移；只有全新环境才需要继续执行下一条迁移命令：

```bash
php artisan migrate
php artisan storage:link
php artisan serve --host=0.0.0.0 --port=8000
```

`storage:link` 把 `public/storage` 链到 `storage/app/public`，供门店本地图片上传（菜品封面、首页 Banner）通过 `/storage/...` 访问。上传接口为 `POST /api/store/uploads`，返回带 `APP_URL` 的绝对地址；生产可后续迁到 OSS/COS，当前默认使用 Laravel `public` disk。

也可以回到项目根目录执行 `pnpm api:serve`（监听 `0.0.0.0:8000`，供局域网真机访问），或在 `api/` 下执行 `composer run serve`。本机验证服务：

```bash
curl http://127.0.0.1:8000/api/health
# 局域网真机 / 开发者工具可访问（替换为电脑实际 IP）
curl http://192.168.1.5:8000/api/health
```

实际返回示例（`timestamp`、`traceId` 会随请求变化）：

```json
{
  "code": 0,
  "message": "服务运行正常",
  "data": {
    "status": "ok",
    "service": "savor-time-api",
    "version": "0.1.0",
    "timestamp": "2026-12-16T00:28:10+08:00"
  },
  "traceId": "manual-smoke-12345"
}
```

> 当前健康检查只表示 API 进程可达，不检查 MySQL / Redis 是否已初始化或可用。启动前请先完成数据库迁移，并确认 `127.0.0.1:6379` 可连；Redis 不可用时，登录限流、刷新令牌、购物车与队列等功能会失败（常见表现：管理后台登录提示「服务暂时不可用」）。

### 3. 启动前端

在项目根目录执行一次依赖安装：

```bash
pnpm install
```

管理后台：

```bash
pnpm dev:admin
# http://127.0.0.1:5173
```

UniApp H5 预览：

```bash
pnpm dev:uniapp:h5
# http://127.0.0.1:5174
```

微信小程序：

```bash
pnpm dev:uniapp
```

然后把 `uniapp/dist/dev/mp-weixin` 导入微信开发者工具。确认 `uniapp/src/manifest.json` 的 `mp-weixin.appid` 与后端 `WECHAT_MINI_APP_ID` 一致（可按自己的小程序替换）。`urlCheck` 在开发配置中关闭，便于访问本地 HTTP API；局域网真机调试把 `uniapp/.env.development` 的 `VITE_API_BASE_URL` 改为电脑的局域网地址（如 `http://192.168.1.5:8000/api`），并让后端监听 `0.0.0.0:8000`。开发阶段可关闭 `urlCheck` 做局域网 HTTP 联调；发布前替换 `uniapp/.env.production` 中的示例域名 `https://api.example.com/api`，并使用已配置的 HTTPS 合法域名与 request 合法域名。

> **微信开发者工具代理设置（授权失败排查）**：在微信开发者工具的代理设置中勾选“**不使用任何代理**”。如果开发者工具开启了系统代理，即使局域网后端可达，也可能无法完成微信授权登录：后端日志会出现 `wechat.auth.jscode2session_failed`（`errcode=40029 invalid code`）。真机不受电脑系统代理影响，因此会出现“真机可以、开发者工具授权不了”的情况。修改后重启或重新编译开发者工具再试。

> **本地模拟微信登录（仅联调）**：在 `api/.env` 设置 `WECHAT_MINI_MOCK=true` 后重启 API，后端会为任意 code 生成确定的 mock openid，不再请求微信；`APP_ENV=local` 且未填 `WECHAT_MINI_APP_SECRET` 时也会自动使用模拟登录。登录页仍会先调用 `uni.login`，适合开发者工具无法取得真实 openid 时做完整点餐联调。该模式不支持真实微信身份、手机号或支付；**生产环境强制禁用，`savor:preflight` 会阻断开启的模拟登录**。不要将真实 AppSecret 写入仓库或日志。

管理后台生产环境默认请求同源 `/api`，由 Nginx 等网关把 `/api` 转发到 Laravel；如前后端分域名，请修改 `admin/.env.production` 的 `VITE_API_BASE_URL` 并配置 HTTPS / CORS。

### 4. 生产构建

```bash
pnpm build:admin       # 输出 admin/dist
pnpm build:uniapp      # 输出 uniapp/dist/build/mp-weixin
pnpm build:uniapp:h5   # H5 构建，输出位置以 CLI 为准
```

根命令 `pnpm build` 会递归执行两个前端工作区的 `build`（管理后台 + 微信小程序）。UniApp 微信小程序生产构建（`build` / `build:mp-weixin`）会自动运行 `uniapp/scripts/patch-mp-vendor.mjs`，清理 `common/vendor.js` 中已知的 `getSystemInfoSync` 回退引用，以减少开发者工具的基础库弃用提示；该步骤只处理构建产物，不会修改 `node_modules`。UniApp 仍依赖 DCloud 编译链的 Sass legacy API，`vite.config.ts` 已设置 `SASS_SILENCE_DEPRECATIONS` 与 `scss.preprocessorOptions` 兼容选项；升级依赖后 H5 构建仍可能出现 `legacy-js-api` 提示，需关注上游迁移。

## 常用命令

| 位置 | 命令 | 说明 |
| --- | --- | --- |
| 根目录 | `pnpm typecheck` | 检查管理后台与 UniApp 的 TypeScript / Vue 类型 |
| 根目录 | `pnpm build` | 构建管理后台与微信小程序 |
| 根目录 | `pnpm dev:admin` | 启动管理后台开发服务（默认 `http://127.0.0.1:5173`） |
| 根目录 | `pnpm api:serve` | 启动 Laravel 开发服务 `0.0.0.0:8000`（可被局域网真机访问） |
| 根目录 | `pnpm api:test` | 运行后端测试 |
| `api/` | `php artisan test --compact` | 运行后端测试 |
| `api/` | `php artisan route:list --except-vendor` | 查看业务路由 |
| `api/` | `php artisan orders:close-expired` | 关闭超时未支付订单（有待处理支付流水时先查微信） |
| `api/` | `php artisan print:process` | 处理到期的打印任务并重试失败任务 |
| `api/` | `php artisan payments:reconcile` | 查询待处理支付 / 退款流水并向微信主动查单补单（默认 limit 50） |
| `api/` | `php artisan schedule:list` / `php artisan schedule:work` | 查看计划任务 / 本地持续运行调度器 |
| `api/` | `php artisan savor:preflight` / `php artisan savor:preflight --strict` | 上线前配置、迁移、缓存、存储与微信支付预检；strict 将告警视为失败 |
| `api/` | `php artisan savor:staff <email> --store=1 --role=manager` | 创建 / 更新员工并绑定门店角色；省略 `--password` 时交互输入密码 |
| `api/` | `./vendor/bin/pint --dirty --format agent` | 格式化已修改的 PHP（Windows 可用 `vendor\bin\pint`） |
| `api/` | `composer validate --strict` | 校验 Composer 配置 |
| `api/` | `composer check-platform-reqs` | 检查当前 PHP / 扩展是否满足依赖 |

`api/phpunit.xml` 为测试单独配置了内存 SQLite，因此无需先准备 MySQL 测试库。当前 29 个迁移已在本机 **MySQL 9.7.4** 上应用，基础 13 个迁移还曾做过 `migrate:rollback` 验证。为保证 SQLite 测试可运行，少数 MySQL 下允许跨表同名的索引使用了带表名的唯一索引名，业务语义不变。

创建后台员工账号示例（在 `api/` 目录执行；`--role` 可选 `owner`、`manager`、`cashier`、`kitchen`）：

```bash
php artisan savor:staff owner@example.com --name=店主 --store=1 --role=owner
```

命令会安全提示输入不少于 8 位的密码，不要用 `--password=...` 明文传参，以免进入终端历史记录。把示例邮箱替换成自己的登录邮箱。

## API 约定

除根路由与健康检查外，当前可用接口如下。带「登录」的接口需要请求头 `Authorization: Bearer <access_token>`。

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| `GET` | `/` | 返回项目名、版本与健康检查地址 |
| `GET` | `/api/health` | API 存活检查 |
| `GET` | `/api/menu?store_id=&table_token=` | 菜单：传 `store_id` 或 `table_token` 定位门店与桌台，返回分类、菜品、SKU 与可售状态 |
| `GET` | `/api/coupons?store_id=` | 公开：当前门店可领取的启用中优惠券与剩余数量 |
| `POST` | `/api/auth/wechat` | 微信登录：`code`，可选 `nickname` / `avatar_url`，返回令牌对 |
| `GET` | `/api/coupons/my?store_id=&status=unused\|used\|all` | 登录：当前用户在该门店的优惠券列表（默认未使用） |
| `POST` | `/api/coupons/{coupon}/claim` | 登录：领取优惠券（受总量、每人限领与有效期约束） |
| `GET` | `/api/member/points?store_id=` | 登录：当前用户在本门店的积分余额、累计积分与最近积分流水 |
| `GET` | `/api/member/stored-value?store_id=` | 登录：当前用户在本门店的储值余额、累计充入与最近储值流水 |
| `POST` | `/api/auth/refresh` | 用 `refresh_token` 轮换令牌；旧刷新令牌立即失效 |
| `GET` | `/api/auth/me` | 登录：当前顾客信息 |
| `POST` | `/api/auth/logout` | 登录：撤销访问令牌，可附带 `refresh_token` 撤销刷新令牌 |
| `GET` | `/api/stores/{store}/cart?table_id=` | 登录：当前用户购物车汇总 |
| `PUT` | `/api/stores/{store}/cart/items/{sku}` | 登录：设置数量，JSON `{table_id?, quantity}` |
| `DELETE` | `/api/stores/{store}/cart/items/{sku}?table_id=` | 登录：移除购物车商品 |
| `DELETE` | `/api/stores/{store}/cart?table_id=` | 登录：清空购物车 |
| `GET` | `/api/orders?scope=all\|active\|history&per_page=&page=` | 登录：当前用户订单列表 |
| `POST` | `/api/orders` | 登录：创建订单，成功返回 201 与统一 envelope |
| `GET` | `/api/orders/{orderNo}` | 登录：仅可查看自己的订单详情 |
| `POST` | `/api/orders/{orderNo}/pay` | 登录：为本人待支付订单创建微信 JSAPI 支付参数 |
| `POST` | `/api/orders/{orderNo}/cancel` | 登录：取消自己的待支付订单 |
| `GET` | `/api/orders/{orderNo}/review` | 登录：查看自己对该订单的评价，未评价时 `data` 为 null |
| `POST` | `/api/orders/{orderNo}/review` | 登录：对已完成订单提交评价（星级 1–5、内容、图片 URL），每单一次 |
| `POST` | `/api/orders/{orderNo}/reorder` | 登录：把自己历史订单菜品重新加入当前门店 / 桌台购物车，可选 `{table_id}` |
| `GET` | `/api/orders/{orderNo}/refund-application` | 登录：查看自己订单最新退款申请，未申请时 `data` 为 null |
| `POST` | `/api/orders/{orderNo}/refund-application` | 登录：对已支付未完成订单提交全额退款申请（`{reason}`），同订单仅允许一个处理中申请 |
| `POST` | `/api/pay/notify` | 微信支付回调：不要求 Bearer，由微信签名校验；成功返回 `{"code":"SUCCESS","message":"成功"}` |
| `POST` | `/api/admin/auth/login` | 员工后台登录：JSON `{email, password}`，返回 JWT 与门店权限 |
| `GET` | `/api/admin/auth/me` | 员工登录：当前员工与所属门店角色 / 权限 |
| `POST` | `/api/stores` | 员工登录：门店所有者创建新门店并自动成为该门店 Owner |
| `GET` | `/api/store/profile?store_id=` | 员工登录：门店资料（含 `banner_url`）与营业时间，需要 `staff.manage` |
| `PATCH` | `/api/store/profile` | 员工登录：修改门店名称、电话、地址、Banner 与营业时间，需要 `staff.manage` |
| `POST` | `/api/store/uploads` | 员工登录：本地图片上传（multipart：`store_id`、`purpose`=`dish\|banner\|general`、`file`），需要 `menu.manage` 或 `marketing.manage` |
| `GET` | `/api/store/shifts/current?store_id=` | 员工登录：当前进行中的交接班与实时当班汇总，需要 `orders.view` |
| `GET` | `/api/store/shifts?store_id=&page=&per_page=` | 员工登录：交接班历史与闭班流水快照，需要 `orders.view` |
| `POST` | `/api/store/shifts/open` | 员工登录：开始交接班（`{store_id, note?}`）；同门店同时间只允许一个当班 |
| `POST` | `/api/store/shifts/{storeShift}/close` | 员工登录：结束交接班并保存当班汇总快照（`{note?}`） |
| `GET` | `/api/store/orders?status=&store_id=&page=&per_page=` | 员工登录：可访问门店的订单分页查询 |
| `GET` | `/api/store/orders/{orderNo}` | 员工登录：订单详情（仅可访问所属门店） |
| `POST` | `/api/store/orders/{orderNo}/accept` | 员工登录：接单 `PAID → PREPARING`，需要 `orders.accept` |
| `POST` | `/api/store/orders/{orderNo}/ready` | 员工登录：出餐 `PREPARING → READY`，需要 `orders.ready` |
| `POST` | `/api/store/orders/{orderNo}/complete` | 员工登录：完成 `READY → COMPLETED`，需要 `orders.complete`，桌台转待清台 |
| `POST` | `/api/store/orders/{orderNo}/verify` | 员工登录：JSON `{pickup_code}` 核销 `READY` 订单，需要 `orders.complete`；成功后完成订单并转待清台 |
| `POST` | `/api/store/orders/{orderNo}/refund` | 员工登录：发起全额退款，需要 `orders.refund`，可选 JSON `{reason}`；订单进入 `REFUNDING` |
| `GET` | `/api/store/refund-applications?store_id=&status=&page=&per_page=` | 员工登录：退款申请列表与状态筛选，需要 `orders.refund` |
| `POST` | `/api/store/refund-applications/{refundApplication}/approve` | 员工登录：同意退款申请并复用全额退款流程，需要 `orders.refund` |
| `POST` | `/api/store/refund-applications/{refundApplication}/reject` | 员工登录：拒绝退款申请（`{note}` 必填），需要 `orders.refund` |
| `GET` | `/api/store/reviews?store_id=&rating=&page=&per_page=` | 员工登录：门店评价列表、评分筛选与平均分，需要 `orders.view` |
| `POST` | `/api/store/reviews/{orderReview}/reply` | 员工登录：回复 / 修改评价回复（`{reply}`），需要 `orders.view` |
| `GET` | `/api/store/print-jobs?store_id=&status=&job_type=&page=&per_page=` | 员工登录：查看门店打印任务列表，需要 `orders.view` |
| `POST` | `/api/store/print-jobs/{printJob}/retry` | 员工登录：将打印任务重置为待打印并重新排队，需要 `orders.view` |
| `GET` | `/api/store/reports?store_id=&start_date=&end_date=` | 员工登录：区间经营报表，需要 `reports.view`；默认最近 7 天，最长 366 天 |
| `GET` | `/api/store/staff?store_id=` | 员工登录：门店员工列表，需要 `staff.manage` |
| `POST` | `/api/store/staff` | 员工登录：新建员工账号并绑定角色，JSON `{store_id,name,email,password,role}` |
| `PATCH` | `/api/store/staff/{storeUser}` | 员工登录：修改员工角色 / 启停状态；最后一名启用中的所有者不可停用、降级或移除 |
| `DELETE` | `/api/store/staff/{storeUser}` | 员工登录：从当前门店移除员工账号 |
| `GET` | `/api/store/coupons?store_id=&status=` | 员工登录：优惠券列表，需要 `marketing.manage` |
| `POST` | `/api/store/coupons` | 员工登录：新增固定金额满减券 |
| `PATCH` | `/api/store/coupons/{coupon}` | 员工登录：修改优惠券名称、金额、门槛、库存、有效期或状态 |
| `DELETE` | `/api/store/coupons/{coupon}` | 员工登录：删除尚无领取记录的优惠券；有领取记录返回 `40991` |
| `GET` | `/api/store/members?store_id=&keyword=&page=&per_page=` | 员工登录：会员账户列表（昵称 / 姓名 / 手机号搜索、积分与储值余额），需要 `marketing.manage` |
| `POST` | `/api/store/members/points/adjust` | 员工登录：人工调整会员积分，JSON `{store_id,user_id,points_delta,remark?}`，需要 `marketing.manage` |
| `POST` | `/api/store/members/stored-value/adjust` | 员工登录：人工充值 / 扣减会员储值，JSON `{store_id,user_id,amount_delta,remark?}`（分为单位），需要 `marketing.manage` |
| `GET` | `/api/store/tables?store_id=` | 员工登录：可访问门店桌台列表，需要 `tables.manage` |
| `POST` | `/api/store/tables/{table}/clean` | 员工登录：待清台转为空闲，需要 `tables.clean` |
| `POST` | `/api/store/tables/{table}/open` | 员工登录：空闲桌台开台，需要 `tables.manage` |
| `POST` | `/api/store/tables/{table}/transfer` | 员工登录：转台到空闲桌台，JSON `{target_table_id}`，需要 `tables.manage` |
| `POST` | `/api/store/tables/{table}/merge` | 员工登录：并台到已开台且未下单桌台，JSON `{target_table_id}`，需要 `tables.manage` |
| `GET` | `/api/store/dashboard?store_id=` | 员工登录：今日经营数据聚合，需要 `reports.view` |
| `GET` | `/api/store/menu?store_id=` | 员工登录：门店完整菜单（含停用），需要 `menu.manage` |
| `POST` | `/api/store/categories` | 员工登录：新增分类，JSON `{store_id, name, sort?, status?}` |
| `PATCH` | `/api/store/categories/{category}` | 员工登录：修改分类名称 / 排序 / 状态 |
| `DELETE` | `/api/store/categories/{category}` | 员工登录：删除空分类；分类下有菜品返回 `40970` |
| `POST` | `/api/store/dishes` | 员工登录：新增菜品并至少提交一个规格，`skus` 数组必需 |
| `PATCH` | `/api/store/dishes/{dish}` | 员工登录：修改菜品分类、名称、价格、推荐 / 在售状态等 |
| `DELETE` | `/api/store/dishes/{dish}` | 员工登录：删除菜品及其规格，历史订单快照不受影响 |
| `POST` | `/api/store/dishes/{dish}/skus` | 员工登录：为菜品添加规格，JSON `{spec_name, price, stock?, sold_out?, status?}` |
| `PATCH` | `/api/store/skus/{sku}` | 员工登录：修改规格名称、价格、库存、沽清 / 启用状态 |
| `DELETE` | `/api/store/skus/{sku}` | 员工登录：删除规格；最后一条规格返回 `40971` |

规划中的部分退款 / 分账、会员等级 / 积分商城、套餐 / 拼团与微信账单下载接口尚未实现；KDS、取餐码核销、桌台开台 / 转台 / 并台与会员储值基础抵扣已实现。项目按规划文档使用未加版本号的 `/api` 前缀。

`/api/menu` 的 `store_id` 与 `table_token` 至少传一个；只传 `table_token` 会自动解析门店，两者同时传入时必须属于同一门店，否则返回 `40420`。

下单请求示例（堂食；`table_id` 也可换成 `table_token`；省略 `items` 时使用服务端购物车）：

```json
{
  "store_id": 1,
  "order_type": 1,
  "table_id": 1,
  "client_token": "a8f6f0d2-70c4-4b80-9ece-3d8b5fa0c6f1",
  "items": [
    { "sku_id": 1, "quantity": 2, "attrs": ["少辣"] }
  ],
  "remark": "不要香菜",
  "tableware_count": 2,
  "dining_count": 2
}
```

- `client_token` 长度 8–64，同一顾客 + 同一桌台 + 同一 token 的重试返回首次订单，不重复扣库存或创建订单。
- 购物车按用户、门店、桌台隔离；`order_type=2` 自提时忽略桌台且不占用桌台。
- `POST /api/orders` 在事务内完成幂等占位、SKU 行锁、库存扣减、订单/明细落库与桌台占用；任何业务校验失败都会整体回滚。
- 发起支付仅允许订单本人且状态为 `WAIT_PAY`、未超过 `expire_at`；同一订单的未完成支付流水会被复用。`POST /api/pay/notify` 不返回业务 envelope，便于微信按协议重试；验签或解密失败返回 `40030`。

成功响应的 HTTP 状态为 2xx，业务码固定为 `0`：

```json
{
  "code": 0,
  "message": "请求成功",
  "data": {},
  "traceId": "8f4d4d56-3a60-4e6d-8e0a-9df6e1d43a9f"
}
```

错误仍使用同一 envelope（`data` 可为 `null` 或校验错误详情）。错误码集中定义在 `api/app/Enums/ErrorCode.php`：

| 业务码 | HTTP 状态 | 含义 |
| --- | --- | --- |
| `0` | 200 | 成功 |
| `40000` | 400 | 请求参数有误 / 其他 4xx |
| `40100` | 401 | 未登录或凭证无效 |
| `40300` | 403 | 无权访问 |
| `40400` | 404 | 资源或路由不存在 |
| `40500` | 405 | 请求方法不支持 |
| `42200` | 422 | 参数校验失败（`data.errors` 为字段错误） |
| `42900` | 429 | 请求过于频繁 |
| `50000` | 500 | 服务内部错误（不返回堆栈） |
| `40120` / `40130` | 401 | 微信登录失败 / 刷新令牌无效或已轮换 |
| `40410` / `40420` | 404 | 门店停业或不存在 / 桌台或桌码无效 |
| `40910` | 409 | 相同幂等键的请求正在处理中 |
| `40920` / `40921` | 409 | 桌台被占用 / 暂不可用（待清台） |
| `40930` | 409 | 商品库存不足 |
| `40940` / `40950` | 409 | 订单当前不可取消 / 状态已变化 |
| `40110` | 401 | 后台员工登录邮箱或密码错误 |
| `40922` | 409 | 占用中的桌台不能直接清台 |
| `40430` | 404 | 菜品分类不存在或不属于当前门店 |
| `40970` | 409 | 分类下还有菜品，无法删除 |
| `40971` | 409 | 菜品至少需要保留一个规格 |
| `40980` | 409 | 当前订单状态不可退款 |
| `40981` | 409 | 该订单已有退款申请，请勿重复提交 |
| `40990` | 409 | 门店至少需要保留一名启用中的所有者 |
| `40923` | 409 | 桌台当前没有可操作的订单 |
| `40924` | 409 | 并台目标需要是已开台且尚未下单的桌台 |
| `40952` | 409 | 订单尚未出餐，暂不可核销取餐码 |
| `40953` | 409 | 取餐码不正确 |
| `40991` | 409 | 优惠券已有领取记录，请改为停用 |
| `42230` | 422 | 优惠券不可用、已使用或已过期 |
| `42231` | 422 | 订单金额未达到优惠券使用门槛 |
| `42232` | 422 | 优惠券已领完 |
| `42233` | 422 | 已达到该优惠券的领取上限 |
| `42240` | 422 | 积分不足、余额不足或超过本单可用积分 |
| `42250` | 422 | 储值余额不足或超过本单可用余额 |
| `42210` / `42220` | 422 | 商品已下架或售罄 / 购物车为空 |
| `40030` | 400 | 支付通知验签 / 解密 / 金额或商户信息校验失败 |
| `40960` / `40961` | 409 | 当前订单不可支付 / 已超过支付时限 |
| `50210` | 502 | 微信支付接口调用失败 |
| `50330` | 503 | 微信支付尚未配置（含非 HTTPS 回调地址） |
| `50320` | 503 | 微信登录尚未配置 |

追踪规则：

- 客户端可发送 `X-Trace-Id`，合法格式为 `[A-Za-z0-9][A-Za-z0-9._-]{7,63}`；不合法时由服务端生成 UUID。
- 响应头 `X-Trace-Id` 与响应 JSON 的 `traceId` 保持一致，并写入 `Context('traceId')`，供日志与后续队列任务串联。
- 反例：`short` 会被替换为新的 UUID；正例：`manual-smoke-12345` 会原样透传。

业务代码约定沿用规划文档：Controller 只处理 HTTP 输入输出，业务放 Service，数据访问收敛到 Repository / Model；状态变更必须走枚举与状态机服务并携带期望旧状态，禁止裸改 `status`；金额只以整数分运算，禁止浮点。

## 环境变量与密钥

| 文件 | 用途 | 是否入库 |
| --- | --- | --- |
| `api/.env.example` | 后端变量模板（数据库、Redis、JWT、业务参数、微信占位） | 是 |
| `api/.env` | 本地后端真实配置：数据库密码、`APP_KEY`、`JWT_SECRET`、微信凭据 | 否 |
| `admin/.env.development` / `.env.production` | 前端公开的 API 基址与开发代理目标 | 是（无密钥） |
| `uniapp/.env.development` / `.env.production` | 小程序 API 基址 | 是（仅示例域名，无密钥） |
| `.env.*.local`、真实证书 / 私钥、支付密钥 | 个人或生产敏感配置 | 否 |

`APP_KEY` 与 `JWT_SECRET` 必须使用不同的随机密钥；微信支付私钥、平台证书、APIv3 密钥、AppSecret 等只放本地 `.env` 或生产密钥管理，不入库、不进日志。`WECHAT_PAY_PRIVATE_KEY_PATH`、`WECHAT_PAY_PLATFORM_CERT_PATH` 填 PEM 文件路径（不存在于仓库）；`WECHAT_PAY_NOTIFY_URL` 必须是微信可访问的公网 HTTPS 地址。真实凭据未配置时支付接口返回 `50330`，本地测试使用模拟网关与临时自签证书，不验证真实商户号。

## 后续开发顺序

1. **先定合规与支付主体**：单店直连还是多门店服务商分账，确认小程序备案、餐饮类目、食品经营许可证、隐私协议与收集清单。
2. **补齐商家端与后台运营**：微信账单下载全量对账、UniApp 商家端分包。
3. **完善前端与多端体验**：补充 H5 调试入口、真实微信支付联调、错误与弱网体验、空状态与可访问性检查。
4. **补齐资金与设备能力**：部分退款 / 分账 / 提现、微信账单下载全量对账、真实云打印机适配、告警通知与队列 Worker。
5. **再扩展经营能力**：会员等级 / 积分商城、套餐 / 拼团、多门店分账与营销活动、审计与上线前合规 / 压测 / 对账演练。

每次进入新阶段时同步更新本 README 的“当前状态 / 已完成 / 尚未实现”和迁移说明；不要在 README 中把“已建表”写成“功能已完成”。

## 协作约定

- Git 分支：`master`（生产）/ `develop` / `feature/*` / `hotfix/*`；提交使用 Conventional Commits（`feat` / `fix` / `chore` 等）。
- CI：GitHub Actions 在 `master` / `develop` 的 push 与 Pull Request 上运行后端测试、Pint 检查、前端类型检查，以及管理后台、UniApp H5 和微信小程序构建，配置见 [.github/workflows/ci.yml](.github/workflows/ci.yml)。
- PHP 业务代码与测试使用 `declare(strict_types=1)`；新增 Laravel 文件优先通过 `php artisan make:*` 生成；修改 PHP 后运行 Pint。
- 写入 Eloquent datetime 属性用 `Illuminate\Support\Carbon`（如 `new Carbon`），查询/比较可用 `now()`；Eloquent `Collection::map` 用 `mixed` + `App\Support\Type::as()`，详见 [PHP 代码约定](docs/php-conventions.md)。
- 核心状态机、金额计算、幂等与支付回调必须补测试；合并前运行相关测试与前端类型检查。
- 真实密钥、支付证书、个人 `.env` 永远不要提交。

## 相关文档

- [项目规划：技术路线、规范、功能与落地清单](docs/plan.md)
- [核心数据库、状态机与关键实现设计](docs/sql.md)
- [上线前检查清单：预检、部署、安全与已知未自动化项](docs/deployment-checklist.md)
- [PHP / Laravel 代码约定（datetime 与 Collection 类型）](docs/php-conventions.md)
- [Design Tokens：后台靛蓝 + 杏橙与顾客端大红](docs/design-tokens.md)
- [UI 规范：管理后台 + 顾客端小程序](docs/ui-guidelines.md)

## 许可证

本项目基于 [MIT License](LICENSE) 开源，Copyright © 2026 Xephyrus。
