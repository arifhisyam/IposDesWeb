<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;

class ImportFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:csv,txt,sql', 'max:5120'],
            'entities' => ['sometimes', 'array', 'max:5'],
            'entities.*' => ['string', 'in:supplier,pelanggan,item,saldo_hutang,saldo_piutang,saldo_item'],
        ];
    }

    public function messages(): array
    {
        return ['file.extensions' => 'File harus berformat CSV atau SQL (di Excel: Simpan Sebagai CSV).', 'file.max' => 'Ukuran file maksimal 5 MB.'];
    }
}
