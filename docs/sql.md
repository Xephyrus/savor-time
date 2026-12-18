# 点餐小程序核心数据库、状态机与关键实现设计

> 适用技术栈：PHP 8.5.14 + Laravel 13 + MySQL 8.0+ + Redis + UniApp(Vue3/TS)（实现以 `api/` 为准）
> 金额统一以 **分（INT UNSIGNED）** 存储；核心业务表均带 `store_id` 做门店隔离。

---

## 一、核心数据库设计（MySQL 8.0 / InnoDB / utf8mb4）

### 1. 门店表 `stores`

```sql
CREATE TABLE `stores` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '租户/品牌ID',
  `name` VARCHAR(100) NOT NULL COMMENT '门店名称',
  `contact_phone` VARCHAR(20) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `business_hours` JSON DEFAULT NULL COMMENT '营业时间配置',
  `status` TINYINT NOT NULL DEFAULT 1 COMMENT '1营业 0停业',
  `pay_mode` TINYINT NOT NULL DEFAULT 1 COMMENT '1直连商户 2服务商分账',
  `wx_mch_id` VARCHAR(64) DEFAULT NULL COMMENT '微信商户号',
  `wx_sub_mch_id` VARCHAR(64) DEFAULT NULL COMMENT '子商户号(分账模式)',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='门店';
```

### 2. 桌台表 `tables`

```sql
CREATE TABLE `tables` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `store_id` BIGINT UNSIGNED NOT NULL,
  `area_name` VARCHAR(50) DEFAULT NULL COMMENT '区域/楼层',
  `table_no` VARCHAR(20) NOT NULL COMMENT '桌号',
  `qr_token` CHAR(32) NOT NULL COMMENT '桌码唯一token',
  `capacity` TINYINT UNSIGNED DEFAULT 4 COMMENT '容纳人数',
  `status` TINYINT NOT NULL DEFAULT 0 COMMENT '0空闲 1占用 2待清台',
  `current_order_id` BIGINT UNSIGNED DEFAULT NULL,
  `version` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '乐观锁',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_store_table` (`store_id`,`table_no`),
  UNIQUE KEY `uk_qr_token` (`qr_token`),
  KEY `idx_store_status` (`store_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='桌台';
```

### 3. 菜品分类 `categories`

```sql
CREATE TABLE `categories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `store_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(50) NOT NULL,
  `sort` INT NOT NULL DEFAULT 0,
  `status` TINYINT NOT NULL DEFAULT 1 COMMENT '1启用 0停用',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_store_sort` (`store_id`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='菜品分类';
```

### 4. 菜品表 `dishes`（SPU）

```sql
CREATE TABLE `dishes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `store_id` BIGINT UNSIGNED NOT NULL,
  `category_id` BIGINT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(500) DEFAULT NULL,
  `cover_url` VARCHAR(500) DEFAULT NULL,
  `price` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '基础价(分)',
  `is_recommend` TINYINT NOT NULL DEFAULT 0,
  `status` TINYINT NOT NULL DEFAULT 1 COMMENT '1上架 0下架',
  `sort` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_store_cat_status` (`store_id`,`category_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='菜品';
```

### 5. 菜品规格/SKU `dish_skus`

```sql
CREATE TABLE `dish_skus` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `store_id` BIGINT UNSIGNED NOT NULL,
  `dish_id` BIGINT UNSIGNED NOT NULL,
  `spec_name` VARCHAR(100) NOT NULL DEFAULT '默认' COMMENT '如 大份/加辣',
  `price` INT UNSIGNED NOT NULL COMMENT '该规格实际售价(分)',
  `stock` INT NOT NULL DEFAULT -1 COMMENT '-1不限量，>=0为剩余可售',
  `sold_out` TINYINT NOT NULL DEFAULT 0 COMMENT '沽清开关',
  `status` TINYINT NOT NULL DEFAULT 1,
  `version` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '乐观锁扣库存',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dish` (`dish_id`),
  KEY `idx_store_status` (`store_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='菜品规格SKU';
```

### 6. 订单主表 `orders`

```sql
CREATE TABLE `orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_no` VARCHAR(32) NOT NULL COMMENT '业务订单号(唯一，幂等核心)',
  `store_id` BIGINT UNSIGNED NOT NULL,
  `table_id` BIGINT UNSIGNED DEFAULT NULL,
  `table_no` VARCHAR(20) DEFAULT NULL COMMENT '下单时快照',
  `user_id` BIGINT UNSIGNED NOT NULL,
  `order_type` TINYINT NOT NULL DEFAULT 1 COMMENT '1堂食 2自提',
  `status` VARCHAR(20) NOT NULL DEFAULT 'WAIT_PAY'
    COMMENT 'WAIT_PAY/PAID/PREPARING/READY/COMPLETED/CLOSED/REFUNDING/REFUNDED',
  `total_amount` INT UNSIGNED NOT NULL COMMENT '商品总额(分)',
  `discount_amount` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '优惠(分)',
  `pay_amount` INT UNSIGNED NOT NULL COMMENT '应付(分)',
  `paid_amount` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '实付(分)',
  `refund_amount` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '已退(分)',
  `coupon_id` BIGINT UNSIGNED DEFAULT NULL,
  `remark` VARCHAR(255) DEFAULT NULL,
  `tableware_count` TINYINT UNSIGNED DEFAULT 0,
  `dining_count` TINYINT UNSIGNED DEFAULT 1,
  `pay_trade_no` VARCHAR(64) DEFAULT NULL COMMENT '微信支付单号',
  `paid_at` DATETIME DEFAULT NULL,
  `expire_at` DATETIME DEFAULT NULL COMMENT '待支付超时时间',
  `completed_at` DATETIME DEFAULT NULL,
  `version` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '乐观锁',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_no` (`order_no`),
  KEY `idx_store_status_created` (`store_id`,`status`,`created_at`),
  KEY `idx_user_created` (`user_id`,`created_at`),
  KEY `idx_table_status` (`table_id`,`status`),
  KEY `idx_expire` (`status`,`expire_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='订单主表';
```

### 7. 订单明细 `order_items`（存快照，不关联实时菜价）

```sql
CREATE TABLE `order_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `store_id` BIGINT UNSIGNED NOT NULL,
  `dish_id` BIGINT UNSIGNED NOT NULL,
  `sku_id` BIGINT UNSIGNED NOT NULL,
  `dish_name` VARCHAR(100) NOT NULL COMMENT '下单快照',
  `spec_name` VARCHAR(100) NOT NULL DEFAULT '默认',
  `unit_price` INT UNSIGNED NOT NULL COMMENT '成交单价(分)',
  `quantity` INT UNSIGNED NOT NULL,
  `amount` INT UNSIGNED NOT NULL COMMENT '小计(分)',
  `attrs` JSON DEFAULT NULL COMMENT '加料/忌口快照',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='订单明细';
```

### 8. 支付流水 `payment_transactions`

```sql
CREATE TABLE `payment_transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `store_id` BIGINT UNSIGNED NOT NULL,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `order_no` VARCHAR(32) NOT NULL,
  `out_trade_no` VARCHAR(64) NOT NULL COMMENT '商户支付单号(唯一)',
  `transaction_id` VARCHAR(64) DEFAULT NULL COMMENT '微信支付单号',
  `channel` VARCHAR(20) NOT NULL DEFAULT 'wechat',
  `type` TINYINT NOT NULL DEFAULT 1 COMMENT '1支付 2退款',
  `amount` INT UNSIGNED NOT NULL,
  `status` TINYINT NOT NULL DEFAULT 0 COMMENT '0待处理 1成功 2失败',
  `raw_notify` JSON DEFAULT NULL COMMENT '回调原文脱敏保存',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_out_trade_no` (`out_trade_no`),
  KEY `idx_order_no` (`order_no`),
  KEY `idx_transaction_id` (`transaction_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='支付/退款流水';
```

### 9. 打印任务 `print_jobs`

```sql
CREATE TABLE `print_jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `store_id` BIGINT UNSIGNED NOT NULL,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `printer_id` VARCHAR(64) DEFAULT NULL COMMENT '云打印机SN',
  `job_type` TINYINT NOT NULL DEFAULT 1 COMMENT '1后厨单 2前台小票',
  `payload` JSON NOT NULL COMMENT '打印内容快照',
  `status` TINYINT NOT NULL DEFAULT 0 COMMENT '0待打印 1成功 2失败',
  `retry_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `next_retry_at` DATETIME DEFAULT NULL,
  `last_error` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_store_status_retry` (`store_id`,`status`,`next_retry_at`),
  KEY `idx_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='打印任务';
```

### 10. 幂等记录表 `idempotency_records`

```sql
CREATE TABLE `idempotency_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope` VARCHAR(32) NOT NULL COMMENT 'order_create/pay_notify/refund',
  `idem_key` VARCHAR(128) NOT NULL COMMENT '幂等键',
  `result` JSON DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_scope_key` (`scope`,`idem_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='幂等记录';
```

---

## 二、订单状态机流转图

```mermaid
stateDiagram-v2
    [*] --> WAIT_PAY: 创建订单(幂等)
    WAIT_PAY --> PAID: 支付成功回调(验签+幂等)
    WAIT_PAY --> CLOSED: 超时未支付/用户取消
    PAID --> PREPARING: 商家接单/自动接单
    PAID --> REFUNDING: 商家拒单/用户申请退款
    PREPARING --> READY: 出餐完成
    READY --> COMPLETED: 取餐/核销完成
    REFUNDING --> REFUNDED: 退款成功
    REFUNDING --> PAID: 退款驳回(可选)
    PAID --> REFUNDING: 异常取消
    PREPARING --> REFUNDING: 异常取消
    COMPLETED --> [*]
    CLOSED --> [*]
    REFUNDED --> [*]
```

### 状态流转规则表

| 当前状态        | 允许动作  | 目标状态        | 关键校验                             |
|:----------- |:----- |:----------- |:-------------------------------- |
| `WAIT_PAY`  | 支付成功  | `PAID`      | 验签、金额匹配、流水唯一、幂等                  |
| `WAIT_PAY`  | 超时/取消 | `CLOSED`    | 条件更新 `status='WAIT_PAY'`，释放桌台/库存 |
| `PAID`      | 接单    | `PREPARING` | 仅本门店员工，条件更新                      |
| `PAID`      | 拒单/退款 | `REFUNDING` | 生成退款流水，幂等                        |
| `PREPARING` | 出餐    | `READY`     | 打印任务成功或手动确认                      |
| `READY`     | 核销/取餐 | `COMPLETED` | 取餐码/员工确认                         |
| `REFUNDING` | 退款成功  | `REFUNDED`  | 微信退款回调验签                         |
| 任意已支付态      | 异常取消  | `REFUNDING` | 必须走退款，禁止直接改 `CLOSED`             |

**核心原则**：所有状态更新都必须带**期望旧状态条件**，绝不能裸写 `UPDATE orders SET status = ?`。

```sql
UPDATE orders
SET status = 'PAID', paid_amount = ?, paid_at = NOW(), version = version + 1
WHERE order_no = ? AND status = 'WAIT_PAY' AND pay_amount = ?;
-- 影响行数=0 说明已被处理或金额不符，直接返回幂等成功/异常
```

---

## 三、关键实现落地要点

### 1. 下单幂等（防重复点击/重试）

- 前端生成 `client_token`（页面加载或购物车变更时生成 UUID），下单请求携带。
- 后端在 `idempotency_records` 以 `(scope='order_create', idem_key=userId+tableId+client_token)` 做唯一约束。
- 同一 token 重复请求直接返回首次订单结果，不再插新单。

### 2. 微信支付回调处理顺序

1. 验签、解密回调。
2. 以 `out_trade_no` 查 `payment_transactions`；若已 `status=1`，直接返回成功（幂等）。
3. 事务内：
   - 插/更新流水为成功；
   - 条件更新订单 `WAIT_PAY -> PAID`；
   - 写 `print_jobs`（后厨+前台）；
   - 若分账模式，写分账待结算记录。
4. 返回微信成功应答。任何异常不要吞掉，靠微信重试 + 定时对账补单兜底。

### 3. 超时关单

- 创建订单时写 `expire_at = NOW() + 15min`。
- 用 Redis ZSET 延迟队列或每分钟扫 `status='WAIT_PAY' AND expire_at <= NOW()`。
- 关闭前先调微信查单，确认未支付再条件更新为 `CLOSED`；若已支付则走补单逻辑转为 `PAID`。

### 4. 桌台并发

- 开台：`UPDATE tables SET status=1, current_order_id=?, version=version+1 WHERE id=? AND status=0 AND version=?`
- 转台/并台用事务 + 行锁（`SELECT ... FOR UPDATE`）或 Redis 分布式锁（锁 key：`lock:table:{storeId}:{tableId}`）。

### 5. 沽清与库存

- 有限库存 SKU：`UPDATE dish_skus SET stock=stock-? WHERE id=? AND (stock=-1 OR stock>=?) AND sold_out=0`
- 影响行数 0 即库存不足，回滚下单。
- 沽清开关优先于库存，前端展示置灰。

### 6. 打印重试与漏单告警

- 消费 `print_jobs`：调云打印机 API；失败则 `retry_count+1`，`next_retry_at = NOW() + 指数退避`。
- 超过最大重试（如 5 次）标记失败并触发告警（企微/钉钉/短信），同时商家端提供“重打”按钮。
- 按菜品分类路由到不同打印机（凉菜/热菜/酒水），在 `payload` 里记录目标 `printer_id`。

### 7. 分账/二清合规落地

- 单店直连：直接用自己的商户号收款，无分账问题。
- 多门店平台：必须走**微信支付服务商模式**，收款进入子商户或平台商户后通过**分账 API**按比例分给各参与方，资金流与订单绑定，禁止平台先收全款再线下转账。
- 分账记录单独建表（`profit_sharing_records`），与 `payment_transactions` 关联，定时对账。

### 8. 对账补单

- 每日定时拉取微信支付账单，与 `payment_transactions` 比对：
  - 微信成功、本地未成功 → 补单并推进订单；
  - 本地成功、微信无记录 → 告警人工核查。
- 退款同样做对账，防止“退了但没记账”。

---

## 四、最小闭环接口与表对应

1. `GET /api/menu?store_id=&table_token=` → `categories` + `dishes` + `dish_skus`（Redis 缓存）
2. `POST /api/orders`（带 client_token）→ 写 `orders` + `order_items`，扣库存/占桌台，返回支付参数
3. `POST /api/pay/notify`（微信回调）→ 更新 `payment_transactions` + 推进 `orders` + 写 `print_jobs`
4. `GET /api/orders/{order_no}` → 查订单状态与明细
5. 商家端 `POST /api/store/orders/{order_no}/accept|ready|complete|refund`
6. 定时任务：超时关单、打印重试、支付对账
