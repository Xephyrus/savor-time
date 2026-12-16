<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PaymentTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentTransaction extends Model
{
    /** @use HasFactory<PaymentTransactionFactory> */
    use HasFactory;

    public const TYPE_PAYMENT = 1;

    public const TYPE_REFUND = 2;

    public const STATUS_PENDING = 0;

    public const STATUS_SUCCESS = 1;

    public const STATUS_FAILED = 2;

    protected $fillable = [
        'store_id',
        'order_id',
        'order_no',
        'out_trade_no',
        'transaction_id',
        'channel',
        'type',
        'amount',
        'status',
        'raw_notify',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => 'integer',
            'amount' => 'integer',
            'status' => 'integer',
            'raw_notify' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
