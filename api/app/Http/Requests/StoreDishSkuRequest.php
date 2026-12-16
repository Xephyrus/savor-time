<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDishSkuRequest extends FormRequest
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
        $creating = $this->route('sku') === null;

        return [
            'spec_name' => [$creating ? 'required' : 'sometimes', 'string', 'max:100'],
            'price' => [$creating ? 'required' : 'sometimes', 'integer', 'min:0', 'max:100000000'],
            'stock' => ['sometimes', 'integer', 'min:-1', 'max:100000000'],
            'sold_out' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
        ];
    }
}
