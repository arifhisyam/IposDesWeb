<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerDisplay extends Model
{
    public const TIPE = ['web_serial' => 'Web Serial (port serial)', 'dual_screen' => 'Dual-Screen Browser'];

    public const TEMPLATES = ['generic' => 'Generik (teks + CR/LF)', 'led8n' => 'LED 8N (China)', 'vfd_cd5220' => 'VFD CD5220'];

    public const BAUDRATES = [1200, 2400, 4800, 9600, 19200, 38400, 57600, 115200];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'baudrate' => 'integer'];
    }
}
