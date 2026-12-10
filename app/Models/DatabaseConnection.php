<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DatabaseConnection extends Model
{
    protected $fillable = [
        'name',
        'display_name',
        'driver',
        'host',
        'port',
        'database',
        'username',
        'password',
        'is_default',
        'is_active',
        'last_tested_at',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'last_tested_at' => 'datetime',
        ];
    }

    /**
     * Safe metadata array for frontend display without exposing credentials.
     *
     * @return array<string, mixed>
     */
    public function toSafeArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'display_name' => $this->display_name,
            'driver' => $this->driver,
            'host' => $this->host,
            'port' => $this->port,
            'database' => $this->driver === 'sqlite' ? basename($this->database) : $this->database,
            'database_path' => $this->database,
            'username' => $this->username,
            'is_default' => $this->is_default,
            'is_active' => $this->is_active,
            'last_tested_at' => $this->last_tested_at?->toIso8601String(),
        ];
    }
}
