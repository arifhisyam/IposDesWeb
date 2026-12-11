<?php

namespace App\Http\Requests\Pengaturan;

use App\Services\AppSettingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GeneralSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $enum = fn (string $k) => ['nullable', Rule::in(AppSettingService::enums()[$k])];

        // Semua pengaturan bertipe ya/tidak divalidasi otomatis dari daftar nilai bawaan.
        $booleans = [];
        foreach (AppSettingService::DEFAULTS as $key => $default) {
            if (is_bool($default)) {
                $booleans["settings.{$key}"] = ['nullable', 'boolean'];
            }
        }

        return $booleans + [
            'settings' => ['required', 'array'],
            'settings.jatuh_tempo_hari' => ['nullable', 'integer', 'min:0', 'max:365'],
            'settings.digit_angka' => ['nullable', 'integer', 'min:0', 'max:6'],
            'settings.maks_baris_pencarian' => ['nullable', 'integer', 'min:5', 'max:1000'],
            'settings.pajak_pembelian_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.pajak_penjualan_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.pecahan_custom' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'settings.pelanggan_umum' => ['nullable', 'string', 'max:60'],
            'settings.login_kantor' => ['nullable', 'string', 'max:20'],
            'settings.login_server' => ['nullable', 'string', 'max:120'],
            'settings.login_database' => ['nullable', 'string', 'max:120'],
            'settings.pajak_pembelian_jenis' => ['nullable', 'string', 'max:60'],
            'settings.pajak_penjualan_jenis' => ['nullable', 'string', 'max:60'],
            'settings.cara_pilih_pelanggan' => $enum('cara_pilih_pelanggan'),
            'settings.konfirmasi_ganti_pelanggan' => $enum('konfirmasi_ganti_pelanggan'),
            'settings.cek_stok_penjualan' => $enum('cek_stok_penjualan'),
            'settings.model_opname' => $enum('model_opname'),
            'settings.model_tambah_item' => $enum('model_tambah_item'),
            'settings.mode_tampil_data' => $enum('mode_tampil_data'),
            'settings.mode_baris_item' => $enum('mode_baris_item'),
            'settings.cetak_retur' => $enum('cetak_retur'),
            'settings.data_perusahaan_dari' => $enum('data_perusahaan_dari'),
            'settings.harga_pesanan_penjualan' => $enum('harga_pesanan_penjualan'),
            'settings.harga_penjualan' => $enum('harga_penjualan'),
            'settings.harga_kasir' => $enum('harga_kasir'),
            'settings.pecahan_terkecil' => $enum('pecahan_terkecil'),
            'settings.background_mode' => $enum('background_mode'),
            'settings.background_preset' => $enum('background_preset'),
            'settings.excel_driver' => $enum('excel_driver'),
            'background' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp', 'max:3072'],
        ];
    }

    public function messages(): array
    {
        return ['background.max' => 'Ukuran gambar background maksimal 3 MB.', 'background.mimes' => 'Background harus berupa gambar PNG, JPG, atau WEBP.'];
    }
}
