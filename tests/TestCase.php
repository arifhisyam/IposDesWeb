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
}
