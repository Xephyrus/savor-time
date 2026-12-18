<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected $fillable = [
        'order_no',
        'pickup_code',
        'store_id',
        'table_id',
        'table_no',
        'user_id',
        'order_type',
        'status',
        'total_amount',
        'discount_amount',
        'pay_amount',
        'paid_amount',
        'refund_amount',
        'coupon_id',
        'user_coupon_id',
        'points_used',
        'points_earned',
        'stored_value_used',
        'remark',
        'tableware_count',
        'dining_count',
        'pay_trade_no',
        'paid_at',
        'expire_at',
        'completed_at',
        'version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'order_type' => OrderType::class,
            'status' => OrderStatus::class,
            'total_amount' => 'integer',
            'discount_amount' => 'integer',
            'pay_amount' => 'integer',
            'paid_amount' => 'integer',
            'refund_amount' => 'integer',
            'points_used' => 'integer',
            'points_earned' => 'integer',
            'stored_value_used' => 'integer',
            'tableware_count' => 'integer',
            'dining_count' => 'integer',
            'version' => 'integer',
            'paid_at' => 'datetime',
            'expire_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'table_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
