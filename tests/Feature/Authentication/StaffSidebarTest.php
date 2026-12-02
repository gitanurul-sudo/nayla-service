<?php

namespace Tests\Feature\Authentication;

use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Sidebar staf: tombol Logout (POST + CSRF) dan identitas akun yang login.
 * User dibuat dengan make() (tidak disimpan), tetapi database tetap dipakai
 * karena middleware cabang staf memverifikasi cabang NS01 yang nyata.
 */
class StaffSidebarTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function staffPages(): array
    {
        return [
            'admin dashboard' => ['admin', '/admin/dashboard'],
            'admin pesanan' => ['admin', '/admin/pesanan'],
            'admin pelanggan' => ['admin', '/admin/pelanggan'],
            'admin laporan' => ['admin', '/admin/laporan'],
            'admin update-status' => ['admin', '/admin/update-status'],
            'admin konsultasi' => ['admin', '/admin/konsultasi'],
            'admin kategori layanan' => ['admin', '/admin/kategori-layanan'],
            'admin sparepart' => ['admin', '/admin/sparepart'],
            'admin master sparepart' => ['admin', '/admin/master-sparepart'],
            'teknisi dashboard' => ['teknisi', '/teknisi/dashboard'],
            'teknisi antrean' => ['teknisi', '/teknisi/antrean'],
            'teknisi riwayat' => ['teknisi', '/teknisi/riwayat'],
            'teknisi diagnosis' => ['teknisi', '/teknisi/diagnosis'],
        ];
    }

    #[DataProvider('staffPages')]
    public function test_sidebar_has_post_logout_form_with_csrf(string $role, string $uri): void
    {
        $html = $this->actingAs(User::factory()->{$role}()->make(['name' => 'Akun Uji']))
            ->get($uri)
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, 'class="staff-logout-form"'), 'Harus ada tepat satu form logout.');
        $this->assertMatchesRegularExpression(
            '#<form method="POST" action="'.preg_quote(route('logout'), '#').'" class="staff-logout-form">\s*<input type="hidden" name="_token" value="[^"]+"#',
            $html,
        );
        $this->assertSame(1, substr_count($html, '.staff-logout-btn {'), 'Gaya tombol hanya dimuat sekali.');
    }

    #[DataProvider('staffPages')]
    public function test_sidebar_shows_the_logged_in_account_instead_of_hardcoded_names(string $role, string $uri): void
    {
        $response = $this->actingAs(User::factory()->{$role}()->make(['name' => 'Akun Cabang Utama']))
            ->get($uri)
            ->assertOk();

        $response->assertSee('<strong>Akun Cabang Utama</strong>', false);
        $response->assertSee('>AC</', false);

        // Identitas lama yang tidak tercatat sebagai akun tidak lagi tampil di avatar.
        $response->assertDontSee('avatar">NA<', false);
        $response->assertDontSee('avatar avatar-top">NA<', false);
        $response->assertDontSee('avatar">RA<', false);
        $response->assertDontSee('<strong>Raka</strong>', false);
    }

    public function test_initials_are_derived_from_account_name(): void
    {
        $this->assertSame('AU', User::factory()->make(['name' => 'admin utama'])->initials());
        $this->assertSame('T', User::factory()->make(['name' => 'Teknisi'])->initials());
        $this->assertSame('NS', User::factory()->make(['name' => '  Nayla   Service  Cabang '])->initials());
    }
}
