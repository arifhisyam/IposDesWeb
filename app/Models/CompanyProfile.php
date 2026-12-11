<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class CompanyProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_activated' => 'boolean'];
    }

    /** Baris tunggal Data Perusahaan (dibuat bila belum ada). */
    public static function current(): self
    {
        return static::query()->first() ?? static::query()->create(['nama' => config('app.name', 'iPos')]);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    /** Bentuk ringkas untuk kop laporan/faktur/struk dan props bersama Inertia. */
    public function letterhead(): array
    {
        return [
            'nama' => $this->nama ?: config('app.name'),
            'alamat' => trim(implode(', ', array_filter([$this->alamat1, $this->alamat2]))) ?: null,
            'telepon' => $this->telepon,
            'fax' => $this->fax,
            'npwp' => $this->npwp,
            'logo' => $this->logoUrl(),
        ];
    }
}
