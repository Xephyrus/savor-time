<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DishSkuFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DishSku extends Model
{
    /** @use HasFactory<DishSkuFactory> */
    use HasFactory;

    protected $fillable = [
        'store_id',
        'dish_id',
        'spec_name',
        'price',
        'stock',
        'sold_out',
        'status',
        'version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'stock' => 'integer',
            'sold_out' => 'integer',
            'status' => 'integer',
            'version' => 'integer',
        ];
    }

    public function isAvailable(): bool
    {
        return $this->status === 1
            && $this->sold_out === 0
            && ($this->stock === -1 || $this->stock > 0);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function dish(): BelongsTo
    {
        return $this->belongsTo(Dish::class);
    }
}
