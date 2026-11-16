<?php

namespace Tests\Feature\Customers;

use App\Modules\Customers\Support\WhatsAppNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Migrasi data Fase 3.2.1: nomor pelanggan lama → +62 (D9, G3; spesifikasi §4.5).
 *
 * Berjalan di database test terisolasi (RefreshDatabase). Data lama disisipkan lewat
 * query builder dalam bentuk yang mungkin tersimpan oleh Fase 3.1, lalu up() dijalankan.
 */
class NormalizeCustomerPhonesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_11_16_000001_normalize_customer_phones_to_plus62';

    private const CREATED_AT = '2026-11-01 08:00:00';

    private const UPDATED_AT = '2026-11-02 09:30:00';

    private function migration(): Migration
    {
        return require database_path('migrations/'.self::MIGRATION.'.php');
    }

    private function insertLegacy(string $name, string $phone): int
    {
        return DB::table('customers')->insertGetId([
            'name' => $name,
            'phone' => $phone,
            'address' => 'Alamat '.$name,
            'created_at' => self::CREATED_AT,
            'updated_at' => self::UPDATED_AT,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function snapshot(): array
    {
        return DB::table('customers')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    public function test_legacy_numbers_are_converted_to_plus62_without_touching_other_columns(): void
    {
        $ids = [
            'awalan 08' => $this->insertLegacy('Satu', '081234567890'),
            'awalan 62' => $this->insertLegacy('Dua', '6281398761122'),
            'sudah +62' => $this->insertLegacy('Tiga', '+6285711223344'),
            'minimum 8 digit' => $this->insertLegacy('Empat', '08123456'),
        ];
        $before = $this->snapshot();

        $this->migration()->up();

        $after = collect($this->snapshot())->keyBy('id');
        $this->assertSame('+6281234567890', $after[$ids['awalan 08']]['phone']);
        $this->assertSame('+6281398761122', $after[$ids['awalan 62']]['phone']);
        $this->assertSame('+6285711223344', $after[$ids['sudah +62']]['phone']);
        $this->assertSame('+628123456', $after[$ids['minimum 8 digit']]['phone']);

        // Selain phone, setiap baris identik: id, nama, alamat, created_at, updated_at.
        foreach ($before as $row) {
            $expected = $row;
            unset($expected['phone']);
            $actual = $after[$row['id']];
            unset($actual['phone']);

            $this->assertSame($expected, $actual);
            $this->assertSame(self::UPDATED_AT, $actual['updated_at']);
        }

        $this->assertSame(count($before), DB::table('customers')->count());
    }

    public function test_each_number_stays_with_its_own_customer(): void
    {
        // Dua bentuk berbeda dari nomor yang sama dan nomor lain: tidak ada yang tertukar.
        $a = $this->insertLegacy('Ibu Sari', '081200001111');
        $b = $this->insertLegacy('Anak Sari', '6281200001111');
        $c = $this->insertLegacy('Tetangga', '081200001112');

        $this->migration()->up();

        $phones = DB::table('customers')->pluck('phone', 'id');
        $this->assertSame('+6281200001111', $phones[$a]);
        $this->assertSame('+6281200001111', $phones[$b]);
        $this->assertSame('+6281200001112', $phones[$c]);
        $this->assertSame(['Ibu Sari', 'Anak Sari', 'Tetangga'], DB::table('customers')->orderBy('id')->pluck('name')->all());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidLegacyNumbers(): array
    {
        return [
            'tanpa awalan Indonesia' => ['81234567890'],
            'luar negeri' => ['+60123456789'],
            'telepon tetap 021' => ['0215551234'],
            'telepon tetap +6221' => ['+62215551234'],
            'telepon tetap 6221' => ['62215551234'],
            'plus tanpa 62' => ['+081234567890'],
            'terlalu panjang' => ['081234567890123'],
        ];
    }

    #[DataProvider('invalidLegacyNumbers')]
    public function test_migration_fails_closed_without_changing_any_row(string $invalid): void
    {
        $this->insertLegacy('Valid Sebelum', '081234567890');
        $this->insertLegacy('Bermasalah', $invalid);
        $this->insertLegacy('Valid Sesudah', '6281398761122');
        $before = $this->snapshot();

        try {
            $this->migration()->up();
            $this->fail('Migration seharusnya gagal.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1 data tidak dapat dikonversi', $e->getMessage());
            $this->assertStringContainsString('Tidak ada data yang diubah', $e->getMessage());
            // Pesan tidak memuat nomor pribadi mana pun.
            foreach ($before as $row) {
                $this->assertStringNotContainsString(ltrim($row['phone'], '+'), $e->getMessage());
            }
        }

        $this->assertSame($before, $this->snapshot(), 'Tidak ada baris yang boleh berubah.');
    }

    public function test_error_reports_count_of_all_invalid_rows(): void
    {
        $this->insertLegacy('A', '81234567890');
        $this->insertLegacy('B', '+60123456789');
        $this->insertLegacy('C', '081234567890');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('2 data tidak dapat dikonversi');

        $this->migration()->up();
    }

    public function test_empty_table_and_rerun_are_safe(): void
    {
        $this->migration()->up();
        $this->assertSame(0, DB::table('customers')->count());

        $this->insertLegacy('Satu', '081234567890');
        $this->migration()->up();
        $first = $this->snapshot();

        $this->migration()->up();
        $this->assertSame($first, $this->snapshot(), 'Menjalankan ulang tidak mengubah apa pun.');
    }

    public function test_down_is_a_documented_no_op(): void
    {
        $this->insertLegacy('Satu', '081234567890');
        $this->migration()->up();
        $after = $this->snapshot();

        $this->migration()->down();

        $this->assertSame($after, $this->snapshot());
        $source = file_get_contents(database_path('migrations/'.self::MIGRATION.'.php'));
        $this->assertStringContainsString('konversi ke +62 bersifat satu arah', $source);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function equivalenceSamples(): array
    {
        return [
            ['081234567890'], ['6281234567890'], ['+6281234567890'], ['08123456'],
            ['08123456789012'], ['081234567890123'], ['81234567890'], ['+60123456789'],
            ['0215551234'], ['+62215551234'], ['62215551234'], ['+62081234567890'], ['+081234567890'], ['0812345'],
        ];
    }

    /**
     * Aturan snapshot di migration harus sama dengan WhatsAppNumber saat ini.
     */
    #[DataProvider('equivalenceSamples')]
    public function test_migration_rules_match_application_rules(string $phone): void
    {
        $migration = $this->migration();
        $canonical = (fn (string $value) => $this->canonical($value))->call($migration, $phone);

        $this->assertSame(WhatsAppNumber::normalize($phone), $canonical);
    }
}
