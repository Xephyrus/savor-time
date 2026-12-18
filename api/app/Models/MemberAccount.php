<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MemberAccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MemberAccount extends Model
{
    /** @use HasFactory<MemberAccountFactory> */
    use HasFactory;

    protected $fillable = [
        'store_id',
        'user_id',
        'points',
        'lifetime_points',
        'stored_value_balance',
        'lifetime_stored_value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'lifetime_points' => 'integer',
            'stored_value_balance' => 'integer',
            'lifetime_stored_value' => 'integer',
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

    public function transactions(): HasMany
    {
        return $this->hasMany(MemberPointTransaction::class, 'user_id', 'user_id')
            ->where('store_id', $this->store_id);
    }
}
