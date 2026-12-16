<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\StoreRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStoreStaffRequest extends FormRequest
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
            'role' => ['sometimes', 'string', Rule::enum(StoreRole::class)],
            'status' => ['sometimes', 'integer', 'in:0,1'],
        ];
    }
}
