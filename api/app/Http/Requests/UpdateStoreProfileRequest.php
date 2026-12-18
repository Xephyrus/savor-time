<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStoreProfileRequest extends FormRequest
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
            'name' => ['sometimes', 'string', 'max:100'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'banner_url' => ['sometimes', 'nullable', 'url', 'max:500'],
            'business_hours_open' => ['nullable', 'string', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/', 'required_with:business_hours_close'],
            'business_hours_close' => ['nullable', 'string', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/', 'required_with:business_hours_open'],
        ];
    }
}
