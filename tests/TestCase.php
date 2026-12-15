<?php

namespace Tests;

use App\Services\DatabaseConnectionService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected ?string $testBackupDir = null;

    protected function setUp(): void
    {
        parent::setUp();

        // File backup otomatis (pre-restore-*, cadangan Kosongkan Data) ditulis ke folder sementara,
        // bukan storage/app/private/backups milik aplikasi; folder ini dihapus di tearDown.
        $this->testBackupDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'iposweb-test-backups-'.getmypid().'-'.uniqid();
        config(['ipos.backup_dir' => $this->testBackupDir]);

        // Default: anggap database sudah dipilih di session.
        $this->withSession([
            DatabaseConnectionService::SESSION_KEY => ['name' => 'dbkasir'],
        ]);
    }

    protected function tearDown(): void
    {
        // Request yang memilih database lain memindahkan koneksi default (UseSelectedDatabase).
        // Kembalikan ke database utama agar rollback RefreshDatabase mengenai koneksi yang benar.
        if (isset($this->app)) {
            $this->app['db']->setDefaultConnection(\App\Models\DatabaseConnection::mainConnection());
        }
        if (isset($this->testBackupDir) && is_dir($this->testBackupDir)) {
            \Illuminate\Support\Facades\File::deleteDirectory($this->testBackupDir);
        }

        parent::tearDown();
    }
}
