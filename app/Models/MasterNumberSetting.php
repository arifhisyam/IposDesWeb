<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MasterNumberSetting extends Model
{
    protected $fillable = [
        'entity',
        'label',
        'prefix',
        'separator',
        'digit_count',
        'last_number',
    ];

    protected function casts(): array
    {
        return [
            'digit_count' => 'integer',
            'last_number' => 'integer',
        ];
    }

    public function formatNumber(int $number): string
    {
        $padded = str_pad((string) $number, max(1, $this->digit_count), '0', STR_PAD_LEFT);

        return "{$this->prefix}{$this->separator}{$padded}";
    }
}
