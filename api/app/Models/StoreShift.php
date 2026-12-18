<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\StoreShiftFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreShift extends Model
{
    /** @use HasFactory<StoreShiftFactory> */
    use HasFactory;

    public const STATUS_OPEN = 1;

    public const STATUS_CLOSED = 0;

    protected $fillable = [
        'store_id',
        'opened_by_user_id',
        'closed_by_user_id',
        'status',
        'opening_note',
        'closing_note',
        'opened_at',
        'closed_at',
        'summary',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'summary' => 'array',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_user_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }
}
