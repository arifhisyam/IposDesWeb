<?php

namespace App\Http\Requests\Pengaturan;

use App\Services\TransactionNumberService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NumberFormatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kantor' => ['required', 'string', 'max:16', 'exists:warehouses,kode'],
            'prefix' => ['required', Rule::in(array_keys(TransactionNumberService::MODULES))],
            'format' => ['required', 'array', 'max:'.TransactionNumberService::SLOTS],
            'format.*' => ['nullable', 'string', 'max:20'],
            'digit_count' => ['required', 'integer', 'min:1', 'max:10'],
            'reset_mode' => ['required', Rule::in(array_keys(TransactionNumberService::RESET_MODES))],
            'last_number' => ['nullable', 'integer', 'min:0', 'max:999999999'],
        ];
    }
}
