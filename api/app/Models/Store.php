<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\StoreFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Store extends Model
{
    /** @use HasFactory<StoreFactory> */
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
        'contact_phone',
        'address',
        'banner_url',
        'business_hours',
        'status',
        'pay_mode',
        'wx_mch_id',
        'wx_sub_mch_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'business_hours' => 'array',
            'status' => 'integer',
            'pay_mode' => 'integer',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 1;
    }

    public function tables(): HasMany
    {
        return $this->hasMany(DiningTable::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function dishes(): HasMany
    {
        return $this->hasMany(Dish::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
