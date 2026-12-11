<?php

namespace App\Http\Requests\Akuntansi;

use Illuminate\Foundation\Http\FormRequest;

/** Proses Bulanan dan Buka Kunci bulan (alasan wajib untuk buka kunci). */
class MonthlyProcessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'bulan' => ['required', 'integer', 'between:1,12'],
            'tahun' => ['required', 'integer', 'between:2000,2100'],
            'perbaikan_stok' => ['sometimes', 'boolean'],
            'alasan' => [$this->routeIs('proses.bulanan.buka') ? 'required' : 'nullable', 'string', 'max:255'],
            'konfirmasi' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'alasan.required' => 'Alasan buka kunci wajib diisi.',
            'konfirmasi.accepted' => 'Proses harus dikonfirmasi terlebih dahulu.',
        ];
    }

    public function periode(): string
    {
        return sprintf('%04d-%02d', (int) $this->input('tahun'), (int) $this->input('bulan'));
    }
}
