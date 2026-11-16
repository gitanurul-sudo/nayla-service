<?php

namespace Tests\Feature\Customers;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Queries\CustomersByPhone;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Fase 3.2.1 — nomor WhatsApp pelanggan (D9, G3) dan konfirmasi nomor yang sudah
 * dipakai profil lain saat menambah (H3) dan saat mengganti nomor (H3a).
 */
class CustomerWhatsAppNumberTest extends TestCase
{
    use RefreshDatabase;

    private const SHARED_WARNING = 'Nomor ini sudah dipakai profil pelanggan lain.';

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function indonesianPrefixes(): array
    {
        return [
            '08' => ['0812 3456 7890'],
            '62' => ['62 812 3456 7890'],
            '+62' => ['+62 812-3456-7890'],
        ];
    }

    #[DataProvider('indonesianPrefixes')]
    public function test_indonesian_prefixes_are_stored_as_plus62(string $input): void
    {
        $this->actingAs($this->admin())->post(route('admin.pelanggan.store'), [
            'name' => 'Pelanggan Uji',
            'phone' => $input,
        ])->assertSessionHasNoErrors();

        $this->assertSame('+6281234567890', Customer::query()->sole()->phone);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rejectedPhones(): array
    {
        return [
            'tanpa awalan Indonesia' => ['81234567890'],
            'luar negeri' => ['+60123456789'],
            'luar negeri tanpa plus' => ['60123456789'],
            'telepon tetap 021' => ['021 555 1234'],
            'telepon tetap +6221' => ['+62 21 555 1234'],
            'telepon tetap 6221' => ['6221 555 1234'],
            'telepon tetap luar Jakarta 0274' => ['0274 512345'],
        ];
    }

    #[DataProvider('rejectedPhones')]
    public function test_non_indonesian_or_unprefixed_numbers_are_rejected_on_create(string $phone): void
    {
        $this->actingAs($this->admin())
            ->from(route('admin.pelanggan.create'))
            ->post(route('admin.pelanggan.store'), ['name' => 'Pelanggan Uji', 'phone' => $phone])
            ->assertRedirect(route('admin.pelanggan.create'))
            ->assertSessionHasErrors([
                'phone' => 'Nomor WhatsApp harus nomor HP Indonesia berawalan 08, 62, atau +62 (contoh 0812 3456 7890). Nomor telepon tetap dan nomor luar negeri tidak diterima.',
            ]);

        $this->assertSame(0, Customer::query()->count());
    }

    #[DataProvider('rejectedPhones')]
    public function test_non_indonesian_or_unprefixed_numbers_are_rejected_on_update(string $phone): void
    {
        $customer = Customer::factory()->create(['phone' => '+6281111111111']);

        $this->actingAs($this->admin())
            ->put(route('admin.pelanggan.update', $customer), ['name' => 'Pelanggan Uji', 'phone' => $phone])
            ->assertSessionHasErrors('phone');

        $this->assertSame('+6281111111111', $customer->refresh()->phone);
    }

    public function test_phone_is_displayed_as_08_in_list_detail_and_edit_form(): void
    {
        $customer = Customer::factory()->create(['name' => 'Dinda Aulia', 'phone' => '+6281234568890']);
        $admin = $this->admin();

        foreach ([
            route('admin.pelanggan'),
            route('admin.pelanggan.show', $customer),
            route('admin.pelanggan.edit', $customer),
        ] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertSee('081234568890')
                ->assertDontSee('+6281234568890');
        }
    }

    public function test_saving_edit_form_with_displayed_08_number_keeps_canonical_value(): void
    {
        $customer = Customer::factory()->create(['name' => 'Lama', 'phone' => '+6281234568890']);

        $this->actingAs($this->admin())->put(route('admin.pelanggan.update', $customer), [
            'name' => 'Baru',
            'phone' => '081234568890',
        ])->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertSame('Baru', $customer->name);
        $this->assertSame('+6281234568890', $customer->phone);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function phoneSearchKeywords(): array
    {
        return [
            'awalan 08 lengkap' => ['081922334455'],
            'awalan 08 sebagian' => ['0819'],
            'awalan 08 berformat' => ['0819-2233'],
            'awalan 62' => ['62819223'],
            'awalan +62' => ['+62819223'],
            'potongan tengah' => ['22334'],
        ];
    }

    #[DataProvider('phoneSearchKeywords')]
    public function test_search_finds_canonical_numbers_from_display_and_partial_input(string $keyword): void
    {
        Customer::factory()->create(['name' => 'Arga Pratama', 'phone' => '+6281922334455']);
        Customer::factory()->create(['name' => 'Budi Santoso', 'phone' => '+6287700001111']);

        $this->actingAs($this->admin())
            ->get(route('admin.pelanggan', ['q' => $keyword]))
            ->assertOk()
            ->assertSee('Arga Pratama')
            ->assertDontSee('Budi Santoso');
    }

    public function test_customers_by_phone_returns_every_profile_with_exact_canonical_number(): void
    {
        $ibu = Customer::factory()->create(['name' => 'Ibu Sari', 'phone' => '+6281200001111']);
        $anak = Customer::factory()->create(['name' => 'Anak Sari', 'phone' => '+6281200001111']);
        Customer::factory()->create(['name' => 'Nomor Mirip', 'phone' => '+62812000011112']);

        $query = app(CustomersByPhone::class);

        $this->assertSame([$ibu->id, $anak->id], $query->find('+6281200001111')->modelKeys());
        $this->assertSame([$anak->id], $query->find('+6281200001111', $ibu->id)->modelKeys());
        $this->assertTrue($query->isUsedByAnotherCustomer('+6281200001111', $ibu->id));
        $this->assertFalse($query->isUsedByAnotherCustomer('+6289999999999'));
    }

    public function test_h3_create_with_used_number_shows_warning_and_is_rejected_without_confirmation(): void
    {
        Customer::factory()->create(['name' => 'Ibu Sari', 'phone' => '+6281200001111']);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from(route('admin.pelanggan.create'))
            ->post(route('admin.pelanggan.store'), ['name' => 'Anak Sari', 'phone' => '0812-0000-1111'])
            ->assertRedirect(route('admin.pelanggan.create'))
            ->assertSessionHasErrors('confirm_shared_phone');

        $this->assertSame(1, Customer::query()->count());

        // Peringatan menampilkan profil yang memakai nomor itu dan kotak konfirmasi.
        $this->actingAs($admin)->get(route('admin.pelanggan.create'))
            ->assertOk()
            ->assertSee(self::SHARED_WARNING)
            ->assertSee('Ibu Sari')
            ->assertSee('name="confirm_shared_phone" value="+6281200001111"', false);
    }

    public function test_h3_create_with_used_number_succeeds_with_confirmation_without_merging(): void
    {
        $ibu = Customer::factory()->create(['name' => 'Ibu Sari', 'phone' => '+6281200001111', 'address' => 'Alamat Ibu']);

        $this->actingAs($this->admin())->post(route('admin.pelanggan.store'), [
            'name' => 'Anak Sari',
            'phone' => '0812-0000-1111',
            'confirm_shared_phone' => '+6281200001111',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, Customer::query()->where('phone', '+6281200001111')->count());
        // Profil lama tidak digabung atau diubah.
        $ibu->refresh();
        $this->assertSame('Ibu Sari', $ibu->name);
        $this->assertSame('Alamat Ibu', $ibu->address);
    }

    public function test_h3_confirmation_for_a_different_number_does_not_count(): void
    {
        Customer::factory()->create(['phone' => '+6281200001111']);

        $this->actingAs($this->admin())
            ->post(route('admin.pelanggan.store'), [
                'name' => 'Anak Sari',
                'phone' => '081200001111',
                'confirm_shared_phone' => '+6289999999999',
            ])
            ->assertSessionHasErrors('confirm_shared_phone');

        $this->assertSame(1, Customer::query()->count());
    }

    public function test_h3_unused_number_needs_no_confirmation(): void
    {
        Customer::factory()->create(['phone' => '+6281200001111']);

        $this->actingAs($this->admin())
            ->post(route('admin.pelanggan.store'), ['name' => 'Orang Lain', 'phone' => '081299990000'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Customer::query()->count());
    }

    public function test_h3a_changing_number_to_used_number_is_rejected_without_confirmation(): void
    {
        Customer::factory()->create(['name' => 'Ibu Sari', 'phone' => '+6281200001111']);
        $anak = Customer::factory()->create(['name' => 'Anak Sari', 'phone' => '+6285700002222']);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from(route('admin.pelanggan.edit', $anak))
            ->put(route('admin.pelanggan.update', $anak), ['name' => 'Anak Sari', 'phone' => '081200001111'])
            ->assertRedirect(route('admin.pelanggan.edit', $anak))
            ->assertSessionHasErrors('confirm_shared_phone');

        $this->assertSame('+6285700002222', $anak->refresh()->phone);

        $this->actingAs($admin)->get(route('admin.pelanggan.edit', $anak))
            ->assertOk()
            ->assertSee(self::SHARED_WARNING)
            ->assertSee('Ibu Sari')
            ->assertSee('name="confirm_shared_phone" value="+6281200001111"', false);
    }

    public function test_h3a_changing_number_to_used_number_succeeds_with_confirmation(): void
    {
        $ibu = Customer::factory()->create(['name' => 'Ibu Sari', 'phone' => '+6281200001111']);
        $anak = Customer::factory()->create(['name' => 'Anak Sari', 'phone' => '+6285700002222']);

        $this->actingAs($this->admin())->put(route('admin.pelanggan.update', $anak), [
            'name' => 'Anak Sari',
            'phone' => '081200001111',
            'confirm_shared_phone' => '+6281200001111',
        ])->assertSessionHasNoErrors();

        $this->assertSame('+6281200001111', $anak->refresh()->phone);
        $this->assertSame('Ibu Sari', $ibu->refresh()->name);
        $this->assertSame(2, Customer::query()->count());
    }

    public function test_h3a_unchanged_shared_number_needs_no_confirmation(): void
    {
        Customer::factory()->create(['name' => 'Ibu Sari', 'phone' => '+6281200001111']);
        $anak = Customer::factory()->create(['name' => 'Anak Sari', 'phone' => '+6281200001111']);

        // Nomor ditulis dalam bentuk tampilan maupun +62: tetap dianggap tidak berubah.
        foreach (['0812 0000 1111', '+6281200001111'] as $phone) {
            $this->actingAs($this->admin())->put(route('admin.pelanggan.update', $anak), [
                'name' => 'Anak Sari Baru',
                'phone' => $phone,
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame('Anak Sari Baru', $anak->refresh()->name);
        $this->assertSame('+6281200001111', $anak->phone);
    }

    public function test_h3a_changing_to_unused_number_needs_no_confirmation(): void
    {
        Customer::factory()->create(['phone' => '+6281200001111']);
        $anak = Customer::factory()->create(['phone' => '+6285700002222']);

        $this->actingAs($this->admin())->put(route('admin.pelanggan.update', $anak), [
            'name' => 'Anak Sari',
            'phone' => '081377778888',
        ])->assertSessionHasNoErrors();

        $this->assertSame('+6281377778888', $anak->refresh()->phone);
    }

    public function test_teknisi_cannot_bypass_admin_only_create_with_confirmation(): void
    {
        Customer::factory()->create(['phone' => '+6281200001111']);

        $this->actingAs(User::factory()->teknisi()->create())
            ->post(route('admin.pelanggan.store'), [
                'name' => 'Diubah Teknisi',
                'phone' => '081200001111',
                'confirm_shared_phone' => '+6281200001111',
            ])
            ->assertForbidden();

        $this->assertSame(1, Customer::query()->count());
    }

    public function test_phone_column_has_no_unique_index(): void
    {
        $phoneIndexes = array_filter(
            Schema::getIndexes('customers'),
            fn (array $index) => in_array('phone', $index['columns'], true),
        );

        $this->assertNotEmpty($phoneIndexes, 'Kolom phone tetap ber-index untuk pencarian.');

        foreach ($phoneIndexes as $index) {
            $this->assertFalse($index['unique'], 'Kolom phone tidak boleh unique (N1, N2).');
        }
    }
}
