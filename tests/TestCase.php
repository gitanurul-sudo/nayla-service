<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Nama database yang satu-satunya boleh dipakai pengujian.
     */
    public const TEST_DATABASE = 'nayla_service_test';

    /**
     * Membuat aplikasi lalu memastikan pengujian tidak bisa menyentuh
     * database development/production.
     *
     * Pemeriksaan ini berjalan sebelum trait seperti RefreshDatabase
     * dijalankan, sehingga database yang salah tidak pernah dikosongkan.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $default = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$default}.database");

        if ($app->environment() !== 'testing' || $database !== self::TEST_DATABASE) {
            throw new RuntimeException(sprintf(
                'Pengujian dibatalkan: environment "%s" memakai database "%s". '
                .'Pengujian hanya boleh memakai database "%s". '
                .'Periksa phpunit.xml, .env.testing, dan pastikan tidak ada config cache (php artisan config:clear).',
                $app->environment(),
                (string) $database,
                self::TEST_DATABASE,
            ));
        }

        return $app;
    }
}
