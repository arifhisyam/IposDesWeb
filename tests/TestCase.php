<?php

namespace Tests;

use App\Services\DatabaseConnectionService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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

        parent::tearDown();
    }
}
