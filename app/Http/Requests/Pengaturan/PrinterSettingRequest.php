<?php

namespace App\Http\Requests\Pengaturan;

use App\Services\AppSettingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PrinterSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $e = AppSettingService::enums();

        return [
            'printer_lebar' => ['required', Rule::in($e['printer_lebar'])],
            'printer_header' => ['nullable', 'string', 'max:200'],
            'printer_footer' => ['nullable', 'string', 'max:200'],
            'printer_catatan' => ['nullable', 'string', 'max:300'],
            'printer_auto_cut' => ['required', 'boolean'],
            'printer_cashdrawer' => ['required', 'boolean'],
            'printer_cashdrawer_pin' => ['required', Rule::in($e['printer_cashdrawer_pin'])],
            'printer_copies' => ['required', 'integer', 'min:1', 'max:5'],
            'printer_baris_kosong' => ['required', 'integer', 'min:0', 'max:20'],
            'printer_reset_kasir' => ['required', 'boolean'],
            'printer_kasir_default' => ['required', 'integer', 'min:1', 'max:99'],
            'printer_label_pembulatan' => ['nullable', 'string', 'max:40'],
            'printer_opsi_pelanggan' => ['required', Rule::in($e['printer_opsi_pelanggan'])],
            'printer_logo_ratio' => ['required', 'integer', 'min:50', 'max:600'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,bmp', 'max:512', 'dimensions:max_width=200,max_height=200'],
            'hapus_logo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['logo.dimensions' => 'Logo mini printer maksimal 200 x 200 piksel.', 'logo.max' => 'Ukuran logo maksimal 512 KB.'];
    }
}
