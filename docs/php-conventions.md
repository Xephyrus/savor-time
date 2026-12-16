# PHP / Laravel 代码约定

本文件补充 [项目规划](plan.md) 中的后端规范，聚焦 PHP 语言服务与 Laravel 类型兼容问题。后端实现以 `api/` 为准。

## 1. 日期时间：`now()` 与 `Illuminate\Support\Carbon`

Laravel 的 `now()` 返回类型是 `Carbon\CarbonInterface`。Eloquent 把 `datetime` / `immutable_datetime` 属性推断为 `Illuminate\Support\Carbon|null`。直接赋值会触发语言服务警告（如 PHP0410）。

### 规则

- **写入模型 datetime 属性**（属性赋值，或即将作为该属性值持久化的本地变量）：使用 `Illuminate\Support\Carbon`，例如 `new Carbon`。
- **查询条件、比较、缓存 TTL、JWT 时间戳、Query Builder 的 `update`/`where` 绑定**：继续使用 `now()`。
- 业务代码统一 `use Illuminate\Support\Carbon`，不要用 `Carbon\Carbon` 处理与 Eloquent 模型相关的时间。

### 示例

```php
use Illuminate\Support\Carbon;

// ✅ 模型属性赋值
$user->last_login_at = new Carbon;

// ✅ 将写入 datetime 列的本地“当前时间”
$now = new Carbon;
$order = Order::query()->create([
    'expire_at' => $now->copy()->addMinutes(15),
    // ...
]);

// ✅ 查询 / 比较仍可用 now()
Order::query()->where('expire_at', '<=', now())->get();
$coupon->starts_at?->lte(now());
```

```php
// ❌ 不要这样写模型属性
$user->last_login_at = now();
```

## 2. Eloquent Collection::map 回调类型

部分 PHP 语言服务会把 Eloquent `Collection` 元素当成 `\stdClass`。回调参数写成具体模型类型（如 `StoreUser $membership`）会触发 PHP0447（callable 参数不兼容）。

### 规则

- `map` / 同类回调的参数使用 `mixed`。
- 进入回调后立刻用 `App\Support\Type::as($value, Model::class)` 收窄类型，再调用业务方法。
- 不要为了消警告而删掉运行时类型保护。

### 示例

```php
use App\Support\Type;

$items = $memberships
    ->map(fn (mixed $membership): array => $this->present(
        Type::as($membership, StoreUser::class),
        $user,
    ))
    ->values()
    ->all();
```

```php
// ❌ 语言服务会报警
$memberships->map(fn (StoreUser $membership): array => $this->present($membership, $user));
```

## 3. 过大函数与 PHP6613

PHP 语言服务（DEVSENSE）在单个函数里推断的类型过多时会报 **PHP6613**（`TooManyTypesForTypeInferring`）。这不是运行时错误，但补全和推断会不完整。

### 规则

- 避免在一个方法里堆叠大量本地变量、复杂数组 shape 与 Eloquent 操作。
- 把事务回调、下单流程等拆成命名私有方法（幂等占位、锁桌、扣库存、落单、占桌等）。
- `DB::transaction` 回调保持薄封装，只转发到私有方法。

### 示例

```php
$result = DB::transaction(
    fn (): array => $this->createWithinTransaction(...),
);
```

参考：`api/app/Services/Orders/OrderService.php`。

## 4. 相关文件

| 约定 | 参考实现 |
| --- | --- |
| datetime 属性赋值 | `api/app/Services/Auth/WechatAuthService.php` |
| 持久化用的 `$now` | `api/app/Services/Orders/OrderService.php`、`PaymentService.php` |
| Collection map 收窄 | `api/app/Support/Type.php` 及各 Service 的 `map` 用法 |
| 拆分过大事务方法 | `api/app/Services/Orders/OrderService.php` |
