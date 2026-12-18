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

## 4. 分页：`getCollection()` 与 LengthAwarePaginator

`Illuminate\Contracts\Pagination\LengthAwarePaginator` **没有** `getCollection()`。语言服务在变量被标成 Contracts 接口时会报 **PHP0418**（unknown method），尽管运行时 `paginate()` 返回的具体类有该方法。

### 规则

- 需要调用 `getCollection()` / `through()` 等具体类方法时，类型使用 **`Illuminate\Pagination\LengthAwarePaginator`**（具体类），不要用 Contracts 接口。
- 若只调用接口上已有的方法（`items()`、`total()`、`currentPage()`、`perPage()` 等），可用 Contracts，或继续用具体类保持一致。
- `map` 回调参数仍用 `mixed` + `Type::as(...)`，与 §2 相同。

### 示例

```php
use App\Support\Type;
use Illuminate\Pagination\LengthAwarePaginator;

/** @var LengthAwarePaginator<int, OrderReview> $paginator */
$paginator = $query->orderByDesc('id')->paginate($perPage);

return [
    'items' => $paginator->getCollection()
        ->map(fn (mixed $review): array => $this->present(Type::as($review, OrderReview::class)))
        ->values()
        ->all(),
    'total' => $paginator->total(),
];
```

```php
// ❌ Contracts 接口上没有 getCollection()
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
```

## 5. 本地文件 URL：勿对 Filesystem 合约调用 `url()`

`Storage::disk(...)` 的静态返回类型是 `Illuminate\Contracts\Filesystem\Filesystem`，该合约 **没有** `url()`（`url()` 在 `FilesystemAdapter` 上）。直接 `Storage::disk('public')->url($path)` 会触发 **PHP0418**。

### 规则

- **public disk 对外 URL**：用 `APP_URL` + `/storage/` + 相对路径拼绝对地址，不要依赖 `Filesystem::url()`。
- 落盘仍用 `UploadedFile::storeAs(..., 'public')` 或 `Storage::disk('public')->put(...)`。
- 返回给前端的图片地址须为绝对 URL，以满足现有 `url` 校验（如 `cover_url` / `banner_url`）。

### 示例

```php
$path = $file->storeAs($directory, $filename, 'public');

return [
    'url' => rtrim((string) config('app.url'), '/').'/storage/'.ltrim($path, '/'),
    'path' => $path,
];
```

```php
// ❌ 语言服务按 Contracts\Filesystem 推断，无 url()
Storage::disk('public')->url($path);
```

本地与生产需执行 `php artisan storage:link`，使 `/storage/...` 可访问。

## 6. 相关文件

| 约定 | 参考实现 |
| --- | --- |
| datetime 属性赋值 | `api/app/Services/Auth/WechatAuthService.php` |
| 持久化用的 `$now` | `api/app/Services/Orders/OrderService.php`、`PaymentService.php` |
| Collection map 收窄 | `api/app/Support/Type.php` 及各 Service 的 `map` 用法 |
| 拆分过大事务方法 | `api/app/Services/Orders/OrderService.php` |
| 分页 `getCollection()` | `api/app/Services/Reviews/ReviewService.php` |
| public disk 绝对 URL | `api/app/Services/Uploads/StoreUploadService.php` |
