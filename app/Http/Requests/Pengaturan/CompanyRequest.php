<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;

class CompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:150'],
            'alamat1' => ['nullable', 'string', 'max:200'],
            'alamat2' => ['nullable', 'string', 'max:200'],
            'telepon' => ['nullable', 'string', 'max:40'],
            'fax' => ['nullable', 'string', 'max:40'],
            'npwp' => ['nullable', 'string', 'max:40'],
            'nitku' => ['nullable', 'string', 'max:40'],
            'tanggal_pkp' => ['nullable', 'string', 'max:40'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,gif,webp', 'mimetypes:image/png,image/jpeg,image/gif,image/webp', 'max:1024'],
            'hapus_logo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['logo.max' => 'Ukuran logo maksimal 1 MB.', 'logo.mimes' => 'Logo harus berupa gambar PNG, JPG, GIF, atau WEBP.'];
    }
}
