<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;

class DataPurgeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama_file' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9 _.\-]+$/'],
            'acknowledge' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_file.required' => 'Tentukan nama file untuk backup database sebelum menghapus data.',
            'nama_file.regex' => 'Nama file hanya boleh berisi huruf, angka, spasi, titik, tanda - dan _.',
            'acknowledge.accepted' => 'Konfirmasi pengosongan data terlebih dahulu.',
        ];
    }
}
