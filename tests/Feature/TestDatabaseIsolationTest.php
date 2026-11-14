<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Membuktikan pengujian terhubung ke database testing yang terpisah
 * dan tidak bisa mengakses database development.
 */
class TestDatabaseIsolationTest extends TestCase
{
    public function test_connection_uses_the_dedicated_test_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame(self::TEST_DATABASE, DB::connection()->getDatabaseName());
        $this->assertSame(self::TEST_DATABASE, DB::selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_test_user_cannot_access_development_database(): void
    {
        $visible = collect(DB::select('SHOW DATABASES'))
            ->map(fn ($row) => array_values((array) $row)[0])
            ->all();

        $this->assertContains(self::TEST_DATABASE, $visible);
        $this->assertNotContains('nayla_service', $visible);
    }
}
