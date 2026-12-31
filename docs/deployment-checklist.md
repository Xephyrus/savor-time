# SavorTime 上线前检查清单

本清单面向首次生产部署与每次重大发布。`master` 通过 CI 仅代表代码与自动化测试通过，不代表已完成真实商户、设备与合规验收。

## 1. 自动预检

在 API 目录执行：

```bash
php artisan savor:preflight
php artisan savor:preflight --strict
```

- 预检覆盖：`APP_KEY`、独立 `JWT_SECRET`、运行环境与调试开关、数据库连接、未执行迁移、缓存读写、微信登录（含本地模拟登录开关）、微信支付商户配置/证书/通知地址、打印驱动和运行目录可写性。
- 普通模式只在阻断级错误返回非 0；`--strict` 会把告警（例如本地环境、SQLite、缺少微信配置、日志模拟打印）也视为失败。
- 预检不会打印任何密钥、证书或密码内容。

## 2. 环境与密钥

- 设置 `APP_ENV=production`、`APP_DEBUG=false`，`APP_URL` 使用正式 HTTPS 域名。
- `APP_KEY` 与 `JWT_SECRET` 必须是两个不同的随机值；仅放在服务器 `.env` 或密钥管理系统，不入库、不回显、不发到群聊。
- 数据库账号使用最小权限账号，不使用本机开发 root；`api/.env` 不在 Web 根目录下，并确认服务器不会暴露 `.env`、`storage/logs`、私钥或证书。
- 检查 `LOG_CHANNEL` / `LOG_LEVEL`，生产建议结构化日志与集中采集，禁止输出敏感请求体、令牌与支付密钥。

## 3. 数据与缓存

- 使用受支持的 MySQL（生产建议 8.4 LTS 或当前受支持版本）与 Redis，执行 `php artisan migrate --force`。
- 上线前备份，确认可恢复；配置每日备份与 binlog / 时间点恢复策略。
- `CACHE_STORE=redis`，且 Redis 进程必须可达；清空或切换 Redis 会导致购物车、刷新令牌、限流计数等丢失，发布前先通知并评估影响。本地联调若 Redis 未启动，管理后台登录会返回 500「服务暂时不可用」。
- 确认数据库时区与 `APP_TIMEZONE=Asia/Shanghai` 一致，服务器时钟已启用 NTP。
- 发布后校验关键表、索引与迁移记录，避免在业务高峰执行未评估的 DDL。

## 4. Web 服务与调度

- Web 根目录应指向 `api/public`，PHP 版本与 `composer.json` 平台基线一致（当前 **8.5.14**），启用所需扩展。
- **PHP 安全补丁（2026-12-17）**：官方发布紧急安全版修复多枚高危漏洞（含 shell/mysqlnd 转义与 mod_php 相关问题）。本仓库基线为 **8.5.14**；生产/CI 主机若仍为 8.5.13 及更早须立即升级同分支补丁（8.5.x → ≥8.5.14；其他分支见官方公告）。升级后重启 PHP-FPM / `artisan serve`，并核验 `php -v` 与所需扩展仍加载。
- 配置 HTTPS 终止、HSTS、访问日志与请求体大小限制；应用已发送基础安全响应头（`X-Content-Type-Options`、`X-Frame-Options`、`Referrer-Policy`、`Permissions-Policy`），并移除 `X-Powered-By`。在 PHP 运行时 `php.ini` / PHP-FPM 配置中设置 `expose_php=Off` 并重启 PHP-FPM；若反向代理会追加该头，也需在代理层移除。HSTS/CSP 可在反向代理层按实际情况补充。
- 本地图片上传使用 `public` disk（`storage/app/public`）。部署后执行 `php artisan storage:link`，确认 `public/storage` 指向该目录且 Web 可访问 `/storage/...`；`APP_URL` 须为对外可达的 HTTPS 域名，上传返回的绝对 URL 依赖它。当前未接 OSS/COS，生产流量大或需 CDN 时再迁对象存储。
- 配置 Laravel 调度器每分钟运行：`* * * * * cd /path/to/api && php artisan schedule:run >> /dev/null 2>&1`。
- 确认三条计划任务运行：`orders:close-expired`、`print:process`、`payments:reconcile`。
- 不要依赖开发命令 `schedule:work` 作为长期生产调度器。
- 当前打印由定时命令通过 `PrinterGateway` 同步执行；若后续启用真实队列任务，再配置队列 Worker 与失败任务表监控。

## 5. 微信登录与支付

- 配置真实的 `WECHAT_MINI_APP_ID` / `WECHAT_MINI_APP_SECRET`，确认小程序 appid 与后端一致。
- 生产环境必须设置 `WECHAT_MINI_MOCK=false`。后端在 production 环境会强制忽略该开关，`savor:preflight` 也会在检测到模拟登录开启时阻断；不要依赖误配被忽略。本地 / 测试联调时若配置 `WECHAT_MINI_MOCK=true`，不得用于真实账号与支付验收。
- 配置 `WECHAT_PAY_MCH_ID`、`WECHAT_PAY_SERIAL_NO`、`WECHAT_PAY_PRIVATE_KEY_PATH`、`WECHAT_PAY_API_V3_KEY`、`WECHAT_PAY_PLATFORM_CERT_PATH`、`WECHAT_PAY_NOTIFY_URL`。
- `WECHAT_PAY_NOTIFY_URL` 必须是微信可访问的公网 HTTPS 地址，指向 `/api/pay/notify`；该接口同时处理支付与退款通知。
- 商户私钥与平台证书放在 Web 根目录之外、仅 PHP 进程可读；APIv3 密钥长度为 32 位。私钥、密钥、AppSecret 不得进入仓库或日志。
- 用真实商户完成小额端到端验收：登录 → 下单 → 支付 → 回调入账 → 打印任务 → 接单 / 出餐 → 核销；另验证取消、超时关单、全额退款与退款回调。
- 当前仅支持全额退款；顾客可在订单详情提交全额退款申请，门店需由拥有 `orders.refund` 权限的员工在“退款申请”页审核：同意会复用现有全额退款与微信幂等流程，拒绝必须填写原因。当前对账只主动查询待处理支付 / 退款流水，不下载微信日账单，也未实现分账 / 提现。上线前按实际业务决定是否接受这些限制。

## 6. 打印与门店营业

- `PRINT_DRIVER=log` 只模拟成功，不会出物理小票。生产可设置 `PRINT_DRIVER=http` 并配置 `PRINT_WEBHOOK_URL`、`PRINT_WEBHOOK_SECRET`（建议使用 HTTPS），由厂商桥接服务消费带 `X-Savor-Signature` HMAC-SHA256 签名的打印作业；上线前必须在真实网络与打印机上验证签名、超时、重复任务与重打。
- 预检会检查 HTTP 打印地址是否有效、签名密钥是否存在；缺少签名密钥按告警处理，`--strict` 会阻断。
- 上线前确认真实打印机可用、网络与打印纸充足，并明确失败告警处理人；当前系统只记录失败日志与后台重打，不发送外部告警。
- 至少准备一个正式门店、桌台、分类、菜品、规格、员工与打印测试单；核对桌码、取餐码、营业时间与门店资料。
- 员工账号使用强初始密码，按最小权限分配 owner / manager / cashier / kitchen；不要多人共用 owner 账号。
- 营业前由当班员工在管理后台“交接班”页开始当班，下班或换班时结束交接班并查看当班流水快照（支付订单数、实收、退款、净额）；快照仅用于门店当班核对，不作为财务结算或发票凭证。当前没有平台级租户计费与独立审计日志表，相关需求需人工流程或后续开发补齐。
- 会员储值当前仅支持门店人工充值 / 扣减（`POST /api/store/members/stored-value/adjust`，`marketing.manage`）与下单抵扣；不是微信在线充值产品。人工充值须有线下收款凭证并保留备注，调减不得使余额为负；储值按门店隔离，取消 / 超时 / 全额退款会返还余额，但当前无提现、转赠、跨门店通用与实体卡能力。

## 7. 发布与回滚

- 发布步骤：备份数据库 → 拉取目标版本 → 安装锁定依赖 → 执行迁移 → 清理/预热必要缓存 → 重启 PHP-FPM → 执行预检与健康检查。
- 发布后检查 `GET /api/health`、管理后台登录、顾客端菜单与下单、支付回调、管理后台订单 / KDS / 打印 / 报表。
- 保留上一版本代码包与数据库备份；涉及破坏性迁移时先验证回滚脚本，避免直接回滚已写业务数据。
- 发布窗口内观察错误日志、支付失败与退款异常、打印失败、队列 / 调度日志和订单状态异常。

## 8. 自动化门禁与已知未自动化项

- 合并前必须通过：后端 PHPUnit、Pint 检查、管理后台与 UniApp 类型检查、管理后台/UniApp H5/小程序构建、GitHub Actions。
- 已覆盖自动化：核心下单幂等、库存 / 桌台并发条件、支付回调签名与解密、退款、查单补单、打印重试、权限与越权、优惠券、积分、多门店设置等。
- 尚未自动化：真实微信沙箱/生产商户联调、打印厂商桥接服务与物理打印机联调、浏览器端 UI E2E、长时间压测、故障演练、第三方支付对账、备案与隐私合规审查；需要在生产发布前安排专项验收并留存记录。
- 仍需产品 / 合规确认：小程序备案、餐饮类目与食品经营资质、隐私协议与个人信息收集清单、支付主体与分账合规、数据保留与删除策略。
