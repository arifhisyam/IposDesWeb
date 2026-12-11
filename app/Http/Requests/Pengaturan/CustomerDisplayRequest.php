<?php

namespace App\Http\Requests\Pengaturan;

use App\Models\CustomerDisplay;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerDisplayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $serial = $this->input('tipe') === 'web_serial';

        return [
            'nama' => ['required', 'string', 'max:80'],
            'tipe' => ['required', Rule::in(array_keys(CustomerDisplay::TIPE))],
            'baudrate' => [$serial ? 'required' : 'nullable', 'integer', Rule::in(CustomerDisplay::BAUDRATES)],
            'template' => [$serial ? 'required' : 'nullable', Rule::in(array_keys(CustomerDisplay::TEMPLATES))],
            'baris' => ['required', 'integer', 'min:1', 'max:4'],
            'kolom' => ['required', 'integer', 'min:8', 'max:40'],
        ];
    }
}
