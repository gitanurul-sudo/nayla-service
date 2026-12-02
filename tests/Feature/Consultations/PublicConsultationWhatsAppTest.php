<?php

namespace Tests\Feature\Consultations;

use App\Support\WhatsApp\WhatsAppNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * G3 pada formulir konsultasi publik (FR-PUB-02): aturan nomor WhatsApp sama dengan profil
 * pelanggan. Kiriman valid kini disimpan (Slice 2), jadi memakai RefreshDatabase.
 */
class PublicConsultationWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function validInput(string $whatsapp): array
    {
        return [
            'nama' => 'Pelanggan Uji',
            'whatsapp' => $whatsapp,
            'model_hp' => 'Contoh HP',
            'keluhan' => 'Layar tidak menyala.',
            'persetujuan' => '1',
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function acceptedNumbers(): array
    {
        return [
            'awalan 08' => ['081234567890'],
            'awalan 62' => ['6281234567890'],
            'awalan +62' => ['+6281234567890'],
            '08 dengan spasi' => ['0812 3456 7890'],
            '+62 dengan tanda hubung' => ['+62 812-3456-7890'],
        ];
    }

    #[DataProvider('acceptedNumbers')]
    public function test_indonesian_mobile_numbers_are_accepted(string $whatsapp): void
    {
        $this->post(route('customer.konsultasi.submit'), $this->validInput($whatsapp))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('customer.konsultasi.sukses'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rejectedNumbers(): array
    {
        return [
            'tanpa awalan Indonesia' => ['81234567890'],
            'luar negeri Malaysia' => ['+60123456789'],
            'luar negeri tanpa plus' => ['60123456789'],
            'telepon tetap 021' => ['0215551234'],
            'telepon tetap +6221' => ['+62215551234'],
            'telepon tetap 6221' => ['62215551234'],
            'telepon tetap 0274' => ['0274512345'],
            '+62 diikuti 0' => ['+62081234567890'],
            'berisi huruf' => ['0812abc4567'],
            'terlalu panjang' => ['081234567890123'],
        ];
    }

    #[DataProvider('rejectedNumbers')]
    public function test_unprefixed_foreign_and_landline_numbers_are_rejected(string $whatsapp): void
    {
        $this->from('/beranda')
            ->post(route('customer.konsultasi.submit'), $this->validInput($whatsapp))
            ->assertRedirect('/beranda')
            ->assertSessionHasErrors(['whatsapp' => WhatsAppNumber::INVALID_MESSAGE])
            ->assertSessionDoesntHaveErrors(['nama', 'model_hp', 'keluhan', 'persetujuan']);
    }

    public function test_missing_whatsapp_shows_indonesian_message(): void
    {
        $input = $this->validInput('');

        $this->from('/beranda')
            ->post(route('customer.konsultasi.submit'), $input)
            ->assertSessionHasErrors(['whatsapp' => 'Nomor WhatsApp wajib diisi.']);
    }

    public function test_validation_message_is_shown_on_the_form(): void
    {
        $this->from('/')
            ->followingRedirects()
            ->post(route('customer.konsultasi.submit'), $this->validInput('0215551234'))
            ->assertOk()
            ->assertSee('Nomor WhatsApp harus nomor HP Indonesia berawalan 08, 62, atau +62');
    }

    public function test_consultation_uses_the_same_rule_as_customer_profiles(): void
    {
        // Satu aturan bersama: setiap nomor yang diterima formulir konsultasi menghasilkan
        // bentuk kanonik +628… yang sama dengan profil pelanggan, dan tampil sebagai 08….
        foreach (self::acceptedNumbers() as [$whatsapp]) {
            $canonical = WhatsAppNumber::normalize($whatsapp);

            $this->assertSame('+6281234567890', $canonical);
            $this->assertSame('081234567890', WhatsAppNumber::display($canonical));
        }
    }
}
