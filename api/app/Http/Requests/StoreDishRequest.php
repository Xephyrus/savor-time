<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDishRequest extends FormRequest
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
        $creating = $this->route('dish') === null;

        return [
            'store_id' => $creating
                ? ['required', 'integer', 'min:1', 'exists:stores,id']
                : ['prohibited'],
            'category_id' => [$creating ? 'required' : 'sometimes', 'integer', 'min:1', 'exists:categories,id'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'cover_url' => ['sometimes', 'nullable', 'url', 'max:500'],
            'price' => [$creating ? 'required' : 'sometimes', 'integer', 'min:0', 'max:100000000'],
            'is_recommend' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
            'sort' => ['sometimes', 'integer', 'min:-9999', 'max:9999'],
            'skus' => [$creating ? 'required' : 'prohibited', 'array', 'min:1', 'max:20'],
            'skus.*.spec_name' => ['required', 'string', 'max:100'],
            'skus.*.price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'skus.*.stock' => ['sometimes', 'integer', 'min:-1', 'max:100000000'],
            'skus.*.sold_out' => ['sometimes', 'boolean'],
            'skus.*.status' => ['sometimes', 'integer', 'in:0,1'],
        ];
    }
}
