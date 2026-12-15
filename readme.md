# SavorTime / 好食光

> **Savor every bite. Clean every plate.**  
> 品味每一口，吃光每一盘。

[![CI](https://github.com/Xephyrus/savor-time/actions/workflows/ci.yml/badge.svg?branch=master)](https://github.com/Xephyrus/savor-time/actions/workflows/ci.yml)
[![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com/)
[![UniApp Vue 3](https://img.shields.io/badge/UniApp-Vue%203-2B9939?style=flat-square)](https://uniapp.dcloud.net.cn/)
[![Vue 3](https://img.shields.io/badge/Vue-3-4FC08D?style=flat-square&logo=vuedotjs&logoColor=white)](https://vuejs.org/)
[![TypeScript 4.9 / 6.0](https://img.shields.io/badge/TypeScript-4.9%20%7C%206.0-3178C6?style=flat-square&logo=typescript&logoColor=white)](https://www.typescriptlang.org/)
[![MySQL 9.7](https://img.shields.io/badge/MySQL-9.7-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Redis 8.8](https://img.shields.io/badge/Redis-8.8-DC382D?style=flat-square&logo=redis&logoColor=white)](https://redis.io/)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg?style=flat-square)](LICENSE)

SavorTime（好食光）是面向餐饮门店的点餐小程序项目。**Savor** 取“细细品味、享受美味”之意，**Time** 对应“食光／好时光”；它同时作为小程序、后端与管理后台的统一项目代号。

> **当前状态：工程与本地数据库初始化完成，业务尚未实现。**
>
> 现在可以运行三端工程、连接 MySQL、检查 API 连通性、执行数据库迁移与基础测试；菜单、购物车、下单、支付、打印、订单状态机等点餐能力仍是后续开发内容，**当前版本不能用于真实点餐或收款**。

项目范围与约束以 [项目规划](docs/plan.md) 和 [数据库与状态机设计](docs/sql.md) 为准。本 README 记录初始化后的真实状态、启动方式和开发约定。

## 技术栈

| 模块 | 目录 | 已落地的选型 |
| --- | --- | --- |
| REST API | `api/` | PHP 8.5.13、Laravel 13、MySQL、Redis、Predis 3.8、PHPUnit 12、Laravel Pint、Laravel Boost |
| 顾客端 / 商家端小程序 | `uniapp/` | UniApp（Vue 3.4 + TypeScript 4.9 + Vite 5.2 + Pinia 2.1）、Wot Design Uni |
| 平台管理后台 | `admin/` | Vue 3.5 + TypeScript 6 + Vite 8.4 + Pinia 4 + Vue Router 4 + Element Plus 2.14 + Axios |
| 前端工作区 | 根目录 | pnpm workspace |

版本选择说明：

- Laravel 13 是规划文档允许的选型之一，当前 PHP 8.5 环境可正常运行；`api/composer.json` 把 Composer 平台 PHP 固定为 `8.5.13`，避免本地解析出偏离生产基线的依赖。
- UniApp 使用官方 `vite-ts` 模板对应的 `@dcloudio/* 3.0.0-5030920261208003`，保留其要求的 Vite 5.2.8、Vue 3.4.21、TypeScript 4.9 与 `vue-tsc` 版本，不强行升级到与 `vite-plugin-uni` 不兼容的新主版本。
- 规划文档建议 Predis 2.x；初始化时 2.x 被 Composer 报告安全公告并阻止安装，因此改用安全版本 **Predis 3.8**。本地无需 `ext-redis`，生产也可改用 `phpredis >= 6.2`。
- 小程序 UI 选用 Wot Design Uni，管理后台选用 Element Plus。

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
│   ├── database/migrations/     # 框架表 + 10 张核心业务表
│   ├── routes/api.php
│   ├── tests/Feature/           # 健康检查、traceId、异常响应、表结构测试
│   └── .env.example
├── uniapp/                      # UniApp 顾客端 / 商家端共用工程
│   ├── src/api/                 # uni.request 统一请求层
│   ├── src/pages/index/         # 初始化欢迎页与 API 检查
│   ├── src/stores/              # Pinia 状态
│   ├── src/types/               # 共享接口类型
│   ├── src/manifest.json        # 小程序 AppID 等配置
│   └── src/pages.json           # 页面与 easycom 配置
├── admin/                       # Vue 3 平台管理后台
│   ├── src/api/                 # Axios 请求层
│   ├── src/layouts/             # 后台骨架布局
│   ├── src/router/              # 路由
│   ├── src/stores/              # Pinia 状态
│   └── src/views/               # 项目概览页
├── docs/
│   ├── plan.md                  # 项目规划
│   └── sql.md                   # 核心库表与状态机设计
├── package.json                 # 根工作区脚本
├── pnpm-workspace.yaml
├── pnpm-lock.yaml
└── readme.md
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
- 已按参考项目 `spring-breeze-mall` 的本机开发连接方式初始化 MySQL：共用本机 `127.0.0.1:3306` 实例与本地 `root` 账号，SavorTime 使用独立数据库 `savor_time`（`utf8mb4_0900_ai_ci`），没有改动参考项目的 `breeze` 库。13 个迁移已应用，当前共 19 张表（10 张核心业务表 + 9 张 Laravel 框架表）。
- MySQL 会话时区固定为 `+08:00`，与参考项目 `serverTimezone=Asia/Shanghai` 及 Laravel 的 `APP_TIMEZONE=Asia/Shanghai` 保持一致。
- `.env.example` 提供 MySQL、Redis、Predis 以及微信小程序 / 微信支付 API v3 的配置占位；真实数据库密码只保存在被 Git 忽略的 `api/.env`，不含在版本库中。
- 18 个自动化测试（57 个断言），覆盖健康检查、traceId、JSON 异常响应、核心表创建与关键唯一约束。

### 顾客端 / 商家端（UniApp）

- 初始化可编译的 UniApp 工程，仅保留当前需要的 H5 与微信小程序平台包，避免引入无关端侧依赖。
- 接入 Pinia、Wot Design Uni（easycom）、统一 `uni.request` 封装与 API 错误类型。
- 提供「好食光」初始化首页，可点击“检查后端连接”调用 `GET /api/health`，显示在线 / 离线状态。
- 已配置开发环境 API 地址、H5 端口 `5174`、小程序构建输出与 `.env` 示例。
- 已通过 `vue-tsc --noEmit`、微信小程序构建和 H5 构建。

### 管理后台

- 初始化 Vue 3 + Vite + TypeScript 工程，接入 Element Plus、Pinia、Vue Router、Axios。
- 完成响应式后台基础布局、概览页、404 页和请求层；概览页可检查 API 状态。
- 开发环境由 Vite 将 `/api` 代理到 `http://127.0.0.1:8000`；端口 `5173`。
- 已通过 `vue-tsc -b` 与 Vite 生产构建。

### 明确尚未实现

以下内容只有规划或表结构，**没有可用的业务代码**：

- 登录、JWT / 刷新 Token、角色与门店权限、防越权。
- 门店 / 桌台、菜单、SKU、库存、购物车、优惠试算、订单创建与查询等业务接口。
- 微信支付下单、回调验签、退款、分账、对账；微信配置目前只是占位。
- 订单状态机服务、幂等落库、Redis 分布式锁、超时关单、打印队列与重试。
- 接单 / 核销 / KDS、经营报表、员工交接班、平台多租户与营销功能。
- 数据库模型（Eloquent Models）与业务 Service / Repository 尚未开始搭建。

## 本地启动

### 1. 环境要求

- PHP **8.5.13**（与 `composer.json` 平台基线一致），启用 `mbstring`、`fileinfo`、`intl`、`sodium`、`openssl`、`curl`、`zip`、`pdo_mysql`、`mysqlnd` 等扩展。
- Composer 2.x。
- MySQL 8.0+（本地验证使用 9.7.4；生产建议按规划选择 8.4 LTS 或受支持的 9.x）；Redis 7.4+（本地验证使用 8.8.1）。
- Node.js ≥ 20.19（本地验证使用 24.22.1）、pnpm **12.23.0**（已写入 `packageManager`）。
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

在 MySQL 中创建 SavorTime 的独立数据库：

```sql
CREATE DATABASE IF NOT EXISTS `savor_time`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
```

本机开发复用参考项目 `spring-breeze-mall` 所用的本机 MySQL 连接：`127.0.0.1:3306`、`root`，只把数据库名换成独立的 `savor_time`。把该本地密码写入 `api/.env` 的 `DB_PASSWORD`；不要写进 `.env.example` 或任何入库文件。`.env.example` 使用 `root` + `change-me` 占位，其他环境可以改用最小权限专用账号；生产环境不要使用 root。

`.env.example` 默认还指向本机 Redis `127.0.0.1:6379`、使用 `REDIS_CLIENT=predis`，与本机参考项目一致无需 Redis 密码。当前本机数据库已经完成建库和迁移；只有全新环境才需要继续执行下一条迁移命令：

```bash
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
```

也可以回到项目根目录执行 `pnpm api:serve`。验证服务：

```bash
curl http://127.0.0.1:8000/api/health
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

> 当前健康检查只表示 API 进程可达，不检查 MySQL / Redis 是否已初始化或可用。启动前请先完成数据库迁移；Redis 不可用时，依赖缓存 / 队列的功能会失败。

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

然后把 `uniapp/dist/dev/mp-weixin` 导入微信开发者工具。请先在 `uniapp/src/manifest.json` 的 `mp-weixin.appid` 中填入自己的小程序 AppID；初始化值留空。`urlCheck` 在开发配置中关闭，便于访问本地 HTTP API；真机调试必须把 `uniapp/.env.development` 的 `VITE_API_BASE_URL` 改为手机可访问的局域网 HTTPS 地址（或已配置的 HTTPS 合法域名），并在微信公众平台配置 request 合法域名。发布前替换 `uniapp/.env.production` 中的示例域名 `https://api.example.com/api`。

管理后台生产环境默认请求同源 `/api`，由 Nginx 等网关把 `/api` 转发到 Laravel；如前后端分域名，请修改 `admin/.env.production` 的 `VITE_API_BASE_URL` 并配置 HTTPS / CORS。

### 4. 生产构建

```bash
pnpm build:admin       # 输出 admin/dist
pnpm build:uniapp      # 输出 uniapp/dist/build/mp-weixin
pnpm build:uniapp:h5   # H5 构建，输出位置以 CLI 为准
```

根命令 `pnpm build` 会递归执行两个前端工作区的 `build`（管理后台 + 微信小程序）。

## 常用命令

| 位置 | 命令 | 说明 |
| --- | --- | --- |
| 根目录 | `pnpm typecheck` | 检查管理后台与 UniApp 的 TypeScript / Vue 类型 |
| 根目录 | `pnpm build` | 构建管理后台与微信小程序 |
| 根目录 | `pnpm api:serve` | 启动 Laravel 开发服务 `127.0.0.1:8000` |
| 根目录 | `pnpm api:test` | 运行后端测试 |
| `api/` | `php artisan test --compact` | 运行后端测试 |
| `api/` | `php artisan route:list --except-vendor` | 查看业务路由 |
| `api/` | `./vendor/bin/pint --dirty --format agent` | 格式化已修改的 PHP（Windows 可用 `vendor\bin\pint`） |
| `api/` | `composer validate --strict` | 校验 Composer 配置 |
| `api/` | `composer check-platform-reqs` | 检查当前 PHP / 扩展是否满足依赖 |

`api/phpunit.xml` 为测试单独配置了内存 SQLite，因此无需先准备 MySQL 测试库。核心迁移同时已在本机临时启动的 **MySQL 9.7.4** 上验证：13 个迁移（框架表 + 10 张核心业务表）全部成功，随后 `migrate:rollback` 能完整撤销。为保证 SQLite 测试可运行，少数 MySQL 下允许跨表同名的索引使用了带表名的唯一索引名，业务语义不变。

## API 约定

当前只有以下路由：

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| `GET` | `/` | 返回项目名、版本与健康检查地址 |
| `GET` | `/api/health` | API 存活检查 |

规划中的 `/api/menu`、`/api/orders`、`/api/pay/notify`、`/api/store/orders/...` 尚未实现。项目按规划文档使用未加版本号的 `/api` 前缀。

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

追踪规则：

- 客户端可发送 `X-Trace-Id`，合法格式为 `[A-Za-z0-9][A-Za-z0-9._-]{7,63}`；不合法时由服务端生成 UUID。
- 响应头 `X-Trace-Id` 与响应 JSON 的 `traceId` 保持一致，并写入 `Context('traceId')`，供日志与后续队列任务串联。
- 反例：`short` 会被替换为新的 UUID；正例：`manual-smoke-12345` 会原样透传。

业务代码约定沿用规划文档：Controller 只处理 HTTP 输入输出，业务放 Service，数据访问收敛到 Repository / Model；状态变更必须走枚举与状态机服务并携带期望旧状态，禁止裸改 `status`；金额只以整数分运算，禁止浮点。

## 环境变量与密钥

| 文件 | 用途 | 是否入库 |
| --- | --- | --- |
| `api/.env.example` | 后端变量模板（数据库、Redis、微信占位） | 是 |
| `api/.env` | 本地后端真实配置与 `APP_KEY` | 否 |
| `admin/.env.development` / `.env.production` | 前端公开的 API 基址与开发代理目标 | 是（无密钥） |
| `uniapp/.env.development` / `.env.production` | 小程序 API 基址 | 是（仅示例域名，无密钥） |
| `.env.*.local`、真实证书 / 私钥、支付密钥 | 个人或生产敏感配置 | 否 |

微信支付私钥、APIv3 密钥、AppSecret 等只放本地 `.env` 或生产密钥管理，不入库、不进日志。`api/config/services.php` 中已预留 `wechat` 配置读取，真实支付 SDK 与回调逻辑尚未接入。

## 后续开发顺序

1. **先定合规与支付主体**：单店直连还是多门店服务商分账，确认小程序备案、餐饮类目、食品经营许可证、隐私协议与收集清单。
2. **补齐核心闭环**：门店 / 桌台 → 菜单 / SKU → 购物车 → 幂等下单 → 微信支付回调 → 打印任务 → 出餐状态 → 订单查询。
3. **补齐一致性**：订单 / 退款 / 桌台状态机、支付回调幂等、Redis 锁、有限库存扣减、超时关单、打印重试、对账补单。
4. **再扩展经营能力**：商家接单 / KDS、优惠券与会员、多门店与权限、财务分账、报表与审计。

每次进入新阶段时同步更新本 README 的“当前状态 / 已完成 / 尚未实现”和迁移说明；不要在 README 中把“已建表”写成“功能已完成”。

## 协作约定

- Git 分支：`master`（生产）/ `develop` / `feature/*` / `hotfix/*`；提交使用 Conventional Commits（`feat` / `fix` / `chore` 等）。
- CI：GitHub Actions 在 `master` / `develop` 的 push 与 Pull Request 上运行后端测试、Pint 检查、前端类型检查，以及管理后台、UniApp H5 和微信小程序构建，配置见 [.github/workflows/ci.yml](.github/workflows/ci.yml)。
- PHP 业务代码与测试使用 `declare(strict_types=1)`；新增 Laravel 文件优先通过 `php artisan make:*` 生成；修改 PHP 后运行 Pint。
- 核心状态机、金额计算、幂等与支付回调必须补测试；合并前运行相关测试与前端类型检查。
- 真实密钥、支付证书、个人 `.env` 永远不要提交。

## 相关文档

- [项目规划：技术路线、规范、功能与落地清单](docs/plan.md)
- [核心数据库、状态机与关键实现设计](docs/sql.md)

## 许可证

本项目基于 [MIT License](LICENSE) 开源，Copyright © 2026 Xephyrus。
