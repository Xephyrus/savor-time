<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MemberStoredValueTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberStoredValueTransaction extends Model
{
    /** @use HasFactory<MemberStoredValueTransactionFactory> */
    use HasFactory;

    public const TYPE_RECHARGE = 1;

    public const TYPE_REDEEM = 2;

    public const TYPE_RESTORE = 3;

    public const TYPE_ADMIN_ADJUST = 4;

    protected $fillable = [
        'store_id',
        'user_id',
        'order_id',
        'amount',
        'type',
        'remark',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'type' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
