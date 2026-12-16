<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class StoreReportRequest extends FormRequest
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
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('start_date') || $validator->errors()->has('end_date')) {
                    return;
                }

                $hasStart = $this->filled('start_date');
                $hasEnd = $this->filled('end_date');

                if ($hasStart !== $hasEnd) {
                    $validator->errors()->add('end_date', '开始日期与结束日期需要同时提供');

                    return;
                }

                if (! $hasStart) {
                    return;
                }

                $start = Carbon::createFromFormat('Y-m-d', (string) $this->input('start_date'))->startOfDay();
                $end = Carbon::createFromFormat('Y-m-d', (string) $this->input('end_date'))->startOfDay();

                if ($end->lt($start)) {
                    $validator->errors()->add('end_date', '结束日期不能早于开始日期');
                } elseif ($start->diffInDays($end) > 366) {
                    $validator->errors()->add('end_date', '查询时间范围不能超过 366 天');
                }
            },
        ];
    }
}
