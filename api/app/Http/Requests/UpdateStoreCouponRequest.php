<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStoreCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:100'],
            'amount' => ['sometimes', 'integer', 'min:1', 'max:100000000'],
            'min_order_amount' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'total_quantity' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'per_user_limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
        ];
    }
}
