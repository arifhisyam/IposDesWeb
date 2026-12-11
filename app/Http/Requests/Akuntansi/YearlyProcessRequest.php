<?php

namespace App\Http\Requests\Akuntansi;

use Illuminate\Foundation\Http\FormRequest;

/** Proses Tahunan (tutup buku) dan Buka Tutup Tahun (alasan wajib). */
class YearlyProcessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tahun' => ['required', 'integer', 'between:2000,2100'],
            'alasan' => [$this->routeIs('proses.tahunan.buka') ? 'required' : 'nullable', 'string', 'max:255'],
            'konfirmasi' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'alasan.required' => 'Alasan buka tutup tahun wajib diisi.',
            'konfirmasi.accepted' => 'Proses harus dikonfirmasi terlebih dahulu.',
        ];
    }
}
