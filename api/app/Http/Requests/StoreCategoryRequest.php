<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCategoryRequest extends FormRequest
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
        $creating = $this->route('category') === null;

        return [
            'store_id' => $creating
                ? ['required', 'integer', 'min:1', 'exists:stores,id']
                : ['prohibited'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:50'],
            'sort' => ['sometimes', 'integer', 'min:-9999', 'max:9999'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
        ];
    }
}
