<?php

namespace Tests\Feature\Consultations;

use App\Modules\Consultations\Enums\ConsultationStatus;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Services\ConsultationNumberGenerator;
use App\Modules\Consultations\Services\ConsultationSubmissionService;
use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Slice 2 — Konsultasi publik → Admin: FR-PUB-02..06, FR-ADM-CON-01..03, §16.8, CONSULT-01;
 * OD-04 (V1 satu cabang aktif), OD-19 (kode KS + riwayat kontak), OD-10(4) (foto), §9.3.
 */
class ConsultationFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(ConsultationSubmissionService::DISK);
        Carbon::setTestNow(Carbon::parse('2026-12-02 03:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'nama' => 'Dinda Aulia',
            'whatsapp' => '0812 3456 8890',
            'model_hp' => 'iPhone 13 Pro',
            'keluhan' => 'Layar berkedip dan touch kadang tidak responsif.',
            'persetujuan' => '1',
        ], $overrides);
    }

    private function submit(array $overrides = []): TestResponse
    {
        return $this->post(route('customer.konsultasi.submit'), $this->payload($overrides));
    }

    /** Konsultasi milik cabang staf yang sedang login (untuk uji isolasi). */
    private function consultationFor(User $staff, array $attributes = []): Consultation
    {
        $this->actingAs($staff);
        $consultation = new Consultation(array_merge([
            'name' => 'Pelanggan Lain', 'whatsapp' => '+6281111111111', 'device_model' => 'Oppo A5', 'complaint' => 'Baterai drop',
        ], $attributes));
        $consultation->forceFill(['code' => 'KS-X-'.uniqid()])->save();
        auth()->logout();

        return $consultation;
    }

    // ---- publik: FR-PUB-02/03/06, OD-19 ----------------------------------------

    public function test_guest_submission_is_saved_with_branch_code_and_canonical_number(): void
    {
        $this->submit()->assertSessionHasNoErrors()->assertRedirect(route('customer.konsultasi.sukses'));
        $this->submit(['nama' => 'Rafi'])->assertRedirect(route('customer.konsultasi.sukses'));

        $first = Consultation::query()->forPublicBranch()->orderBy('id')->first();
        $this->assertSame('KS-NS01-2612-0001', $first->code);
        $this->assertSame('+6281234568890', $first->whatsapp);
        $this->assertSame(Branch::query()->where('code', 'NS01')->value('id'), $first->branch_id);
        $this->assertSame(ConsultationStatus::BelumDihubungi, $first->status);
        $this->assertSame('KS-NS01-2612-0002', Consultation::query()->forPublicBranch()->orderByDesc('id')->value('code'));

        // FR-PUB-06: tidak otomatis menjadi pelanggan atau pesanan.
        $this->assertSame(0, Customer::query()->count());
        $this->assertSame(0, Order::query()->forPublicBranch()->count());
    }

    public function test_success_page_shows_only_the_code(): void
    {
        $this->followingRedirects()->submit()
            ->assertOk()
            ->assertSee('KS-NS01-2612-0001')
            ->assertDontSee('081234568890');

        $this->get(route('customer.konsultasi.sukses'))->assertOk()->assertDontSee('KS-NS01');
    }

    public function test_optional_photo_is_stored_privately_and_hidden_from_serialization(): void
    {
        $this->submit(['foto' => UploadedFile::fake()->image('layar.png')])->assertSessionHasNoErrors();

        $consultation = Consultation::query()->forPublicBranch()->sole();
        $this->assertTrue($consultation->hasPhoto());
        Storage::disk(ConsultationSubmissionService::DISK)->assertExists($consultation->photo_path);
        $this->assertStringStartsWith('consultations/', $consultation->photo_path);
        $this->assertArrayNotHasKey('photo_path', $consultation->toArray());
    }

    public function test_photo_is_removed_when_saving_fails(): void
    {
        $this->app->bind(ConsultationSubmissionService::class, fn ($app) => new class($app->make(ConsultationNumberGenerator::class)) extends ConsultationSubmissionService
        {
            protected function storePhoto(UploadedFile $photo): string
            {
                $path = parent::storePhoto($photo);

                throw new \RuntimeException('gagal setelah simpan file');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->submit(['foto' => UploadedFile::fake()->image('layar.jpg')]);
            $this->fail('Seharusnya gagal.');
        } catch (\RuntimeException) {
        }

        $this->assertSame([], Storage::disk(ConsultationSubmissionService::DISK)->allFiles('consultations'));
        $this->assertSame(0, Consultation::query()->forPublicBranch()->count());
    }

    // ---- anti-spam §9.3 --------------------------------------------------------

    public function test_honeypot_submission_looks_successful_but_is_not_saved(): void
    {
        $this->submit(['website' => 'http://spam.example'])->assertRedirect(route('customer.konsultasi.sukses'));

        $this->assertSame(0, Consultation::query()->forPublicBranch()->count());
    }

    public function test_public_form_is_throttled_per_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->submit()->assertRedirect(route('customer.konsultasi.sukses'));
        }

        $this->submit()->assertStatus(429);
        $this->assertSame(5, Consultation::query()->forPublicBranch()->count());
    }

    // ---- OD-04 (keputusan 1a): pilih toko bila cabang aktif > 1 ---------------

    public function test_single_active_branch_hides_picker_and_auto_assigns(): void
    {
        Branch::factory()->inactive()->create(['code' => 'NS09', 'name' => 'Nayla Tutup']);

        $this->get('/')->assertOk()->assertDontSee('data-branch-picker', false)->assertDontSee('Nayla Tutup');
        $this->submit(['cabang' => 'NS09'])->assertSessionHasErrors('cabang');
        $this->submit()->assertRedirect(route('customer.konsultasi.sukses'));
        $this->assertSame(1, (int) Consultation::query()->withoutGlobalScopes()->value('branch_id'));
    }

    public function test_customer_must_choose_an_active_store_when_several_are_open(): void
    {
        $serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Serpong']);
        $serpong->forceFill(['address' => 'Jl. Raya Serpong 12'])->save();
        Branch::factory()->inactive()->create(['code' => 'NS03', 'name' => 'Nayla Cisauk']);

        $this->get('/')->assertOk()->assertSee('data-branch-picker', false)
            ->assertSee('Nayla Serpong — Jl. Raya Serpong 12')->assertDontSee('Nayla Cisauk');

        $this->submit()->assertSessionHasErrors('cabang');
        $this->submit(['cabang' => 'NS03'])->assertSessionHasErrors('cabang');
        $this->submit(['cabang' => (string) $serpong->id])->assertSessionHasErrors('cabang');
        $this->assertSame(0, Consultation::query()->withoutGlobalScopes()->count());

        $this->submit(['cabang' => 'NS02'])->assertRedirect(route('customer.konsultasi.sukses'));
        $consultation = Consultation::query()->withoutGlobalScopes()->sole();
        $this->assertSame($serpong->id, (int) $consultation->branch_id);
        $this->assertStringStartsWith('KS-NS02-', $consultation->code);

        // Admin toko terpilih melihatnya; Admin ITC tidak.
        $this->actingAs(User::factory()->admin()->forBranch($serpong)->create());
        $this->get(route('admin.konsultasi'))->assertSee($consultation->code);
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('admin.konsultasi'))->assertDontSee($consultation->code);
    }

    // ---- Admin: daftar, kartu, filter (FR-ADM-CON-01/02, §16.8) ----------------

    public function test_admin_sees_only_own_branch_with_counts(): void
    {
        $this->submit();
        $this->submit(['nama' => 'Rafi Maulana', 'whatsapp' => '081399990000', 'model_hp' => 'Samsung S23']);
        $foreign = $this->consultationFor(User::factory()->admin()->forBranch(Branch::factory()->create())->create());

        $admin = User::factory()->admin()->create();
        $html = $this->actingAs($admin)->get(route('admin.konsultasi'))
            ->assertOk()
            ->assertSee('Dinda Aulia')
            ->assertSee('Rafi Maulana')
            ->assertSee('081234568890')
            ->assertDontSee($foreign->code)
            ->getContent();

        $this->assertStringContainsString('data-count="total">2<', $html);
        $this->assertStringContainsString('data-count="pending">2<', $html);
        $this->assertStringContainsString('data-count="done">0<', $html);

        // Detail cabang lain lewat ?pilih tidak tampil.
        $this->get(route('admin.konsultasi', ['pilih' => $foreign->id]))->assertDontSee('Baterai drop');
    }

    public function test_admin_filters_by_keyword_whatsapp_status_and_date(): void
    {
        $this->submit();
        $this->submit(['nama' => 'Rafi Maulana', 'whatsapp' => '081399990000', 'model_hp' => 'Samsung S23']);
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.konsultasi', ['q' => 'samsung']))->assertSee('Rafi Maulana')->assertDontSee('Dinda Aulia');
        $this->get(route('admin.konsultasi', ['q' => '0813 9999']))->assertSee('Rafi Maulana')->assertDontSee('Dinda Aulia');
        $this->get(route('admin.konsultasi', ['q' => 'KS-NS01-2612-0001']))->assertSee('Dinda Aulia')->assertDontSee('Rafi Maulana');
        $this->get(route('admin.konsultasi', ['status' => 'sudah_dihubungi']))->assertSee('Tidak ada konsultasi yang sesuai');
        // 03:00 UTC = 10:00 WIB tanggal 2 Des.
        $this->get(route('admin.konsultasi', ['tanggal' => '2026-12-02']))->assertSee('Dinda Aulia');
        $this->get(route('admin.konsultasi', ['tanggal' => '2026-12-01']))->assertDontSee('Dinda Aulia');
        $this->get(route('admin.konsultasi', ['tanggal' => 'bukan-tanggal', 'status' => 'ngawur']))->assertOk()->assertSee('Dinda Aulia');
    }

    public function test_detail_shows_exact_submission_and_photo_is_private(): void
    {
        $this->submit(['keluhan' => '<script>alert(1)</script> layar mati', 'foto' => UploadedFile::fake()->image('a.jpg')]);
        $consultation = Consultation::query()->forPublicBranch()->sole();
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.konsultasi', ['pilih' => $consultation->id]))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; layar mati', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee(route('admin.konsultasi.foto', $consultation), false);

        $this->get(route('admin.konsultasi.foto', $consultation))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs(User::factory()->admin()->forBranch(Branch::factory()->create())->create());
        $this->get(route('admin.konsultasi.foto', $consultation))->assertNotFound();
    }

    // ---- CONSULT-01, OD-19: kontak WhatsApp ------------------------------------

    public function test_contact_marks_contacted_once_and_logs_every_attempt(): void
    {
        $this->submit();
        $consultation = Consultation::query()->forPublicBranch()->sole();
        $first = User::factory()->admin()->create(['name' => 'Admin Pagi']);
        $second = User::factory()->admin()->create(['name' => 'Admin Sore']);

        $this->actingAs($first)->post(route('admin.konsultasi.hubungi', $consultation))
            ->assertRedirect('https://wa.me/6281234568890');

        Carbon::setTestNow(now()->addHour());
        $this->actingAs($second)->post(route('admin.konsultasi.hubungi', $consultation))
            ->assertRedirect('https://wa.me/6281234568890');

        $consultation = Consultation::query()->find($consultation->id);
        $this->assertSame(ConsultationStatus::SudahDihubungi, $consultation->status);
        $this->assertSame($first->id, $consultation->first_contacted_by);
        $this->assertTrue($consultation->first_contacted_at->eq(Carbon::parse('2026-12-02 03:00:00', 'UTC')));
        $this->assertSame([$first->id, $second->id], $consultation->contactAttempts()->orderBy('id')->pluck('contacted_by')->all());

        $this->get(route('admin.konsultasi', ['pilih' => $consultation->id]))
            ->assertSee('Riwayat Kontak (2)')
            ->assertSee('Admin Pagi')
            ->assertSee('Admin Sore')
            ->assertSee('Hubungi Lagi via WhatsApp');
    }

    public function test_contact_is_isolated_by_branch_and_role(): void
    {
        $this->submit();
        $consultation = Consultation::query()->forPublicBranch()->sole();
        $find = fn () => Consultation::query()->withoutGlobalScopes()->findOrFail($consultation->id);

        $this->actingAs(User::factory()->admin()->forBranch(Branch::factory()->create())->create())
            ->post(route('admin.konsultasi.hubungi', $consultation))->assertNotFound();

        $this->actingAs(User::factory()->teknisi()->create())
            ->post(route('admin.konsultasi.hubungi', $consultation))->assertForbidden();

        auth()->logout();
        $this->post(route('admin.konsultasi.hubungi', $consultation))->assertRedirect(route('login'));
        $this->get(route('admin.konsultasi.foto', $consultation))->assertRedirect(route('login'));

        $this->assertSame(ConsultationStatus::BelumDihubungi, $find()->status);
        $this->assertSame(0, $find()->contactAttempts()->count());
    }
}
