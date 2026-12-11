<?php

namespace App\Http\Requests\Akuntansi;

use App\Models\CashTransaction;
use Illuminate\Foundation\Http\FormRequest;

/** Validasi form Kas Masuk / Kas Keluar / Kas Transfer (jenis dibaca dari default route). */
class CashTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // hak akses ditegakkan middleware permission pada route
    }

    public function rules(): array
    {
        $rules = [
            'tanggal' => ['required', 'date'],
            'account_kode' => ['required', 'string', 'max:30'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->route('jenis') === CashTransaction::TRANSFER) {
            return $rules + [
                'account_tujuan' => ['required', 'string', 'max:30', 'different:account_kode'],
                'jumlah' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            ];
        }

        return $rules + [
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.account_kode' => ['required', 'string', 'max:30'],
            'lines.*.keterangan' => ['nullable', 'string', 'max:255'],
            'lines.*.jumlah' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'tanggal.required' => 'Tanggal wajib diisi.',
            'account_kode.required' => 'Akun kas/bank wajib dipilih.',
            'account_tujuan.required' => 'Akun tujuan wajib dipilih.',
            'account_tujuan.different' => 'Akun asal dan akun tujuan tidak boleh sama.',
            'jumlah.required' => 'Jumlah wajib diisi.',
            'jumlah.gt' => 'Jumlah harus lebih dari nol.',
            'lines.required' => 'Isi minimal satu baris akun lawan.',
            'lines.min' => 'Isi minimal satu baris akun lawan.',
            'lines.*.account_kode.required' => 'Akun lawan pada setiap baris wajib dipilih.',
            'lines.*.jumlah.required' => 'Jumlah pada setiap baris wajib diisi.',
            'lines.*.jumlah.gt' => 'Jumlah pada setiap baris harus lebih dari nol.',
        ];
    }
}
