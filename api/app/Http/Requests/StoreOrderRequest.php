<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\OrderType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'min:1', 'exists:stores,id'],
            'order_type' => ['required', 'integer', Rule::enum(OrderType::class)],
            'table_id' => ['nullable', 'integer', 'min:1'],
            'table_token' => ['nullable', 'string', 'size:32'],
            'client_token' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{7,63}$/'],
            'items' => ['sometimes', 'array', 'min:1', 'max:'.(int) config('savor.order.max_items', 50)],
            'items.*.sku_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.(int) config('savor.order.max_quantity', 99)],
            'items.*.attrs' => ['nullable', 'array', 'max:20'],
            'items.*.attrs.*' => ['string', 'max:100'],
            'remark' => ['nullable', 'string', 'max:255'],
            'tableware_count' => ['nullable', 'integer', 'min:0', 'max:20'],
            'dining_count' => ['nullable', 'integer', 'min:1', 'max:50'],
            'coupon_id' => ['nullable', 'integer', 'min:1'],
            'user_coupon_id' => ['nullable', 'integer', 'min:1'],
            'points_to_use' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'stored_value_to_use' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (
                    (int) $this->input('order_type') === OrderType::DineIn->value
                    && ! $this->filled('table_id')
                    && ! $this->filled('table_token')
                ) {
                    $validator->errors()->add('table_id', '堂食订单必须提供桌台');
                }

                if ($this->filled('coupon_id')) {
                    $validator->errors()->add('coupon_id', '请使用 user_coupon_id 选择已领取的优惠券');
                }
            },
        ];
    }
}
