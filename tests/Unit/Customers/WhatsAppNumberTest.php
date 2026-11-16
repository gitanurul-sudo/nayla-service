<?php

namespace Tests\Unit\Customers;

use App\Modules\Customers\Support\WhatsAppNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Aturan nomor WhatsApp (D9, G3): hanya awalan 08, 62, +62; database +62, tampilan 08.
 * Tes murni tanpa database.
 */
class WhatsAppNumberTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function acceptedInputs(): array
    {
        return [
            'awalan 08' => ['081234567890', '+6281234567890'],
            'awalan 62' => ['6281234567890', '+6281234567890'],
            'awalan +62' => ['+6281234567890', '+6281234567890'],
            '08 dengan spasi' => ['0812 3456 7890', '+6281234567890'],
            '08 dengan tanda hubung' => ['0812-3456-7890', '+6281234567890'],
            '+62 dengan spasi dan tanda hubung' => ['+62 812-3456-7890', '+6281234567890'],
            '62 dengan spasi' => ['62 812 3456 7890', '+6281234567890'],
            'spasi di awal dan akhir' => ['  081234567890  ', '+6281234567890'],
            'minimum 8 digit tampilan' => ['08123456', '+628123456'],
            'maksimum 14 digit tampilan' => ['08123456789012', '+628123456789012'],
        ];
    }

    #[DataProvider('acceptedInputs')]
    public function test_accepted_inputs_are_normalized_to_plus62(string $input, string $expected): void
    {
        $this->assertSame($expected, WhatsAppNumber::normalize($input));
        $this->assertTrue(WhatsAppNumber::isCanonical($expected));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rejectedInputs(): array
    {
        return [
            'tanpa awalan Indonesia' => ['81234567890'],
            'luar negeri Malaysia' => ['+60123456789'],
            'luar negeri Singapura' => ['+6591234567'],
            'luar negeri tanpa plus' => ['60123456789'],
            'telepon tetap 021' => ['0212345678'],
            '+62 diikuti 0' => ['+62081234567890'],
            '62 diikuti 0' => ['62081234567890'],
            'telepon tetap +6221' => ['+62215551234'],
            'telepon tetap 6221' => ['62215551234'],
            'telepon tetap 021 berformat' => ['021-555-1234'],
            'telepon tetap 0274' => ['0274512345'],
            'plus tanpa 62' => ['+081234567890'],
            'terlalu pendek' => ['0812345'],
            'terlalu panjang' => ['081234567890123'],
            'berisi huruf' => ['0812abc4567'],
            'berisi titik' => ['0812.3456.7890'],
            'kosong' => [''],
            'hanya awalan' => ['+62'],
        ];
    }

    #[DataProvider('rejectedInputs')]
    public function test_rejected_inputs_return_null(string $input): void
    {
        $this->assertNull(WhatsAppNumber::normalize($input));
    }

    public function test_display_converts_plus62_to_08(): void
    {
        $this->assertSame('081234567890', WhatsAppNumber::display('+6281234567890'));
        $this->assertSame('08123456', WhatsAppNumber::display('+628123456'));
    }

    public function test_display_leaves_non_canonical_values_unchanged(): void
    {
        // Data lama sebelum migrasi tidak disembunyikan atau diubah diam-diam.
        $this->assertSame('081234567890', WhatsAppNumber::display('081234567890'));
        $this->assertSame('+60123456789', WhatsAppNumber::display('+60123456789'));
    }

    public function test_display_round_trips_through_normalize(): void
    {
        $canonical = '+6285711223344';

        $this->assertSame($canonical, WhatsAppNumber::normalize(WhatsAppNumber::display($canonical)));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function searchKeywords(): array
    {
        return [
            'awalan tampilan 08' => ['0812', '62812'],
            'tampilan 08 berformat' => ['0819-2233', '628192233'],
            'awalan 62' => ['62812', '62812'],
            'awalan +62' => ['+62812', '62812'],
            'potongan tengah' => ['3456', '3456'],
            'tanpa digit' => ['budi', ''],
        ];
    }

    #[DataProvider('searchKeywords')]
    public function test_search_digits_map_display_prefix_to_database_form(string $keyword, string $expected): void
    {
        $this->assertSame($expected, WhatsAppNumber::searchDigits($keyword));
    }
}
