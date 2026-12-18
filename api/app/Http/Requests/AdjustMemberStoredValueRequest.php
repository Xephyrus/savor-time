<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdjustMemberStoredValueRequest extends FormRequest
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
            'store_id' => ['required', 'integer', 'min:1', 'exists:stores,id'],
            'user_id' => ['required', 'integer', 'min:1', 'exists:users,id'],
            'amount_delta' => ['required', 'integer', 'not_in:0', 'min:-100000000', 'max:100000000'],
            'remark' => ['nullable', 'string', 'max:255'],
        ];
    }
}
