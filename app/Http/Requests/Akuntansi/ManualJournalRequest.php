<?php

namespace App\Http\Requests\Akuntansi;

use Illuminate\Foundation\Http\FormRequest;

class ManualJournalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_kode' => ['required', 'string', 'max:30'],
            'lines.*.keterangan' => ['nullable', 'string', 'max:255'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.kredit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'lines.required' => 'Jurnal minimal terdiri dari dua baris akun.',
            'lines.min' => 'Jurnal minimal terdiri dari dua baris akun.',
            'lines.*.account_kode.required' => 'Akun pada setiap baris wajib dipilih.',
        ];
    }
}
