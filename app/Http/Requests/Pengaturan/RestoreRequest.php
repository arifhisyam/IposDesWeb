<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;

class RestoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:sql,sqlite,db', 'max:102400'],
            'confirm' => ['required', 'in:RESTORE'],
            'acknowledge' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'confirm.in' => 'Ketik RESTORE (huruf besar) untuk mengonfirmasi.',
            'acknowledge.accepted' => 'Centang pernyataan bahwa semua modul sudah ditutup dan data saat ini akan ditimpa.',
            'file.extensions' => 'File harus berformat .sql atau .sqlite hasil Backup Database.',
        ];
    }
}
