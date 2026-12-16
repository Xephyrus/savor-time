<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StoreRole;
use Database\Factories\StoreUserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreUser extends Model
{
    /** @use HasFactory<StoreUserFactory> */
    use HasFactory;

    protected $fillable = [
        'store_id',
        'user_id',
        'role',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => StoreRole::class,
            'status' => 'integer',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === 1;
    }
}
