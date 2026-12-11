<?php

namespace App\Services;

use App\Models\AppSetting;

/** Pengaturan Umum (Pengaturan/04-09): key/value dengan nilai bawaan dan tipe yang dijaga. */
class AppSettingService
{
    /** Nilai bawaan sekaligus daftar key yang sah. */
    public const DEFAULTS = [
        // Umum 1
        'kas_laci_aktif' => false,
        'jatuh_tempo_hari' => 10,
        'digit_angka' => 2,
        'maks_baris_pencarian' => 40,
        'disain_report_aktif' => true,
        'gambar_transaksi' => false,
        'reminder_hutang_piutang' => true,
        'konfirmasi_harga_jual_rendah' => true,
        'pelanggan_umum' => 'UMUM',
        'cara_pilih_pelanggan' => 'nama',
        'login_kantor' => 'UTM',
        'konfirmasi_ganti_pelanggan' => 'tidak',
        'cek_stok_penjualan' => 'habis_tidak_bisa_jual',
        'model_opname' => 'scan_simpan',
        'model_tambah_item' => 'mode1',
        'mode_tampil_data' => 'masih_dijual',
        'mode_baris_item' => 'satuan',
        // Umum 2
        'kolom_merek' => false,
        'kolom_info' => false,
        'pilih_customer_sales' => false,
        'edit_lihat_master' => true,
        'edit_lihat_pembelian' => true,
        'edit_lihat_penjualan' => true,
        'edit_lihat_akuntansi' => true,
        'cetak_retur' => 'umum',
        'pajak_pembelian_aktif' => false,
        'pajak_pembelian_jenis' => '',
        'pajak_pembelian_persen' => 10,
        'pajak_penjualan_aktif' => false,
        'pajak_penjualan_jenis' => '',
        'pajak_penjualan_persen' => 10,
        'data_perusahaan_dari' => 'perusahaan',
        // Penjualan
        'harga_dari_pengaturan' => false,
        'harga_pesanan_penjualan' => 'satu',
        'harga_penjualan' => 'satu',
        'harga_kasir' => 'satu',
        'pembulatan_aktif' => false,
        'pecahan_terkecil' => 'custom',
        'pecahan_custom' => 500,
        // Opsi login database
        'langsung_terhubung' => false,
        'login_server' => '',
        'login_database' => '',
        // Background
        'background_mode' => 'default',
        'background_preset' => 'biru',
        'background_path' => null,
        // System
        'excel_driver' => 'jet',
    ];

    private const ENUMS = [
        'cara_pilih_pelanggan' => ['nama', 'kode'],
        'konfirmasi_ganti_pelanggan' => ['ya', 'tidak'],
        'cek_stok_penjualan' => ['tidak_cek', 'stok_minimum', 'jika_habis', 'habis_tidak_bisa_jual'],
        'model_opname' => ['semua', 'satu_per_satu', 'scan_simpan'],
        'model_tambah_item' => ['mode1', 'mode2', 'mode3'],
        'mode_tampil_data' => ['semua', 'masih_dijual'],
        'mode_baris_item' => ['satuan', 'semua'],
        'cetak_retur' => ['umum', 'mini'],
        'data_perusahaan_dari' => ['perusahaan', 'gudang'],
        'harga_pesanan_penjualan' => ['satu', 'multi'],
        'harga_penjualan' => ['satu', 'multi'],
        'harga_kasir' => ['satu', 'multi'],
        'pecahan_terkecil' => ['100', '500', '1000', 'custom'],
        'background_mode' => ['default', 'preset', 'upload'],
        'background_preset' => ['biru', 'silver', 'gelap', 'hijau'],
        'excel_driver' => ['jet', 'ace'],
    ];

    /** @var ?array<string,mixed> */
    private ?array $loaded = null;

    public function all(): array
    {
        if ($this->loaded === null) {
            $stored = AppSetting::query()->pluck('value', 'key')->map(fn ($v) => json_decode((string) $v, true))->all();
            $this->loaded = array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
        }

        return $this->loaded;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /** Simpan hanya key yang dikenal; nilai disesuaikan dengan tipe bawaannya. */
    public function save(array $values): void
    {
        foreach ($values as $key => $value) {
            if (! array_key_exists($key, self::DEFAULTS)) {
                continue;
            }
            AppSetting::query()->updateOrCreate(['key' => $key], ['value' => json_encode($this->cast($key, $value))]);
        }
        $this->loaded = null;
    }

    public static function enums(): array
    {
        return self::ENUMS;
    }

    private function cast(string $key, mixed $value): mixed
    {
        $default = self::DEFAULTS[$key];
        if (is_bool($default)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }
        if (is_int($default)) {
            return (int) $value;
        }
        if (isset(self::ENUMS[$key]) && ! in_array((string) $value, self::ENUMS[$key], true)) {
            return $default;
        }

        return $value === null ? null : (string) $value;
    }
}
