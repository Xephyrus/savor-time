<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserCouponFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserCoupon extends Model
{
    /** @use HasFactory<UserCouponFactory> */
    use HasFactory;

    public const STATUS_UNUSED = 0;

    public const STATUS_USED = 1;

    protected $fillable = [
        'coupon_id',
        'store_id',
        'user_id',
        'status',
        'order_id',
        'used_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'used_at' => 'datetime',
        ];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
