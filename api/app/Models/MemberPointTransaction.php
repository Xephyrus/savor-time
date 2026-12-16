<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MemberPointTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberPointTransaction extends Model
{
    /** @use HasFactory<MemberPointTransactionFactory> */
    use HasFactory;

    public const TYPE_EARN = 1;

    public const TYPE_REDEEM = 2;

    public const TYPE_RESTORE = 3;

    public const TYPE_REFUND_REVERSAL = 4;

    public const TYPE_ADMIN_ADJUST = 5;

    protected $fillable = [
        'store_id',
        'user_id',
        'order_id',
        'points',
        'type',
        'remark',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'points' => 'integer',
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
