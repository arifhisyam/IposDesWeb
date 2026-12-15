<?php

return [
    'produk' => 'Program Toko iPos 4.0',
    'edisi' => 'Edisi Profesional (Web)',
    'versi' => '4.0.9.0',
    'build' => '2026-12-15',
    'pembuat' => 'Inspirasibiz',

    // Folder file backup otomatis (pre-restore-*, cadangan Kosongkan Data). Test memakai folder sementara.
    // Zona waktu untuk cap waktu pada nama file backup (default WIB).
    'file_timezone' => env('IPOS_FILE_TIMEZONE', 'Asia/Jakarta'),

    'backup_dir' => env('IPOS_BACKUP_DIR', storage_path('app/private/backups')),
];
