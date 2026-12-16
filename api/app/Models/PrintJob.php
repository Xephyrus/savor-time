<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PrintJobFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrintJob extends Model
{
    /** @use HasFactory<PrintJobFactory> */
    use HasFactory;

    public const TYPE_KITCHEN = 1;

    public const TYPE_FRONT = 2;

    public const STATUS_PENDING = 0;

    public const STATUS_SUCCESS = 1;

    public const STATUS_FAILED = 2;

    protected $fillable = [
        'store_id',
        'order_id',
        'printer_id',
        'job_type',
        'payload',
        'status',
        'retry_count',
        'next_retry_at',
        'last_error',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'job_type' => 'integer',
            'payload' => 'array',
            'status' => 'integer',
            'retry_count' => 'integer',
            'next_retry_at' => 'datetime',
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
