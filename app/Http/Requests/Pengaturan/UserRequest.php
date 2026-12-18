<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'username' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9_.-]+$/', Rule::unique('users', 'username')->ignore($user?->id)],
            'name' => ['required', 'string', 'max:120'],
            'location_code' => ['required', 'string', 'max:20'],
            'user_group_id' => ['required', 'integer', 'exists:user_groups,id'],
            'is_active' => ['required', 'boolean'],
            'login_gudang_mode' => ['nullable', 'in:TERBATAS,UMUM'],
            'login_shift' => ['nullable', 'boolean'],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:4', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return ['username.regex' => 'User ID hanya boleh huruf, angka, titik, minus, dan garis bawah.'];
    }
}
