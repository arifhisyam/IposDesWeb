<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // izin dijaga middleware permission pada route
    }

    public function rules(): array
    {
        $group = $this->route('group');

        return [
            'code' => [$group ? 'prohibited' : 'required', 'string', 'max:30', 'alpha_dash', Rule::unique('user_groups', 'code')],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['array'],
            'all_ledger_accounts' => ['sometimes', 'boolean'],
            'ledger_accounts' => ['sometimes', 'array', 'max:'.config('access_matrix.ledger_slots', 4)],
            'ledger_accounts.*' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function attributes(): array
    {
        return ['code' => 'kode grup', 'name' => 'nama grup'];
    }
}
