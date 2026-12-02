<?php

namespace Tests\Feature\Orders;

use App\Modules\Orders\Enums\DeviceAccessMethod;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\ServiceCategory;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\DeviceAccessVault;
use App\Modules\Orders\Services\OrderPhotoStorage;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Hardening 3.2.8: AC-24 (guest/role salah di setiap route Orders) dan
 * AC-52 (nilai akses tidak bocor di jalur mana pun yang terlihat).
 */
class OrderHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'standar-rahasia-58301';

    private User $admin;

    private User $technician;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(OrderPhotoStorage::DISK);
        $this->admin = User::factory()->admin()->create();
        $this->technician = User::factory()->teknisi()->create();
        $this->actingAs($this->admin);

        $this->order = Order::factory()->create();
        Storage::disk(OrderPhotoStorage::DISK)->put("orders/{$this->order->id}/a.jpg", 'bytes');
        $this->order->photos()->create([
            'stage' => 'penerimaan', 'is_initial' => true, 'disk' => OrderPhotoStorage::DISK,
            'path' => "orders/{$this->order->id}/a.jpg", 'mime' => 'image/jpeg', 'size_bytes' => 5, 'uploaded_by' => $this->admin->id,
        ]);
        app(DeviceAccessVault::class)->record($this->order, DeviceAccessMethod::Password, self::SECRET, $this->admin->id);
        app(AssignmentService::class)->assign($this->order, $this->technician, $this->admin);
    }

    /**
     * Route modul Orders di area admin/teknisi, dengan parameter terisi data nyata.
     *
     * @return list<array{RoutingRoute, string, string}>
     */
    private function ordersRoutes(): array
    {
        $params = [
            'order' => $this->order->id,
            'photo' => $this->order->photos()->value('id'),
            'customer' => $this->order->customer_id,
            'serviceCategory' => ServiceCategory::query()->create(['name' => 'Ganti Layar'])->id,
        ];

        $routes = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            $isOrders = str_starts_with((string) $route->getControllerClass(), 'App\\Modules\\Orders\\');
            $area = str_starts_with($name, 'admin.') ? 'admin' : (str_starts_with($name, 'teknisi.') ? 'teknisi' : null);

            if (! $isOrders || $area === null) {
                continue;
            }

            $uri = route($name, array_intersect_key($params, array_flip($route->parameterNames())));
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $routes[] = [$route, $method, $uri];
            }
        }

        return $routes;
    }

    public function test_every_orders_route_rejects_guest_and_wrong_role(): void
    {
        $routes = $this->ordersRoutes();
        $this->assertGreaterThanOrEqual(20, count($routes), 'Daftar route Orders tidak lengkap.');

        foreach ($routes as [$route, $method, $uri]) {
            $wrongRole = str_starts_with((string) $route->getName(), 'admin.') ? $this->technician : $this->admin;

            $this->assertSame(403, $this->actingAs($wrongRole)->call($method, $uri)->status(), "{$method} {$route->getName()} role salah");

            auth()->logout();
            $this->assertTrue($this->call($method, $uri)->isRedirect(route('login')), "{$method} {$route->getName()} guest");
        }
    }

    public function test_access_secret_never_leaks_into_visible_surfaces(): void
    {
        $logged = '';
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
            $logged .= $event->message.json_encode($event->context);
        });

        // Admin: detail, koreksi, lihat nilai (sah), batal → nilai dikosongkan.
        $this->actingAs($this->admin);
        $html = $this->get(route('admin.pesanan.show', $this->order))->getContent()
            .$this->get(route('admin.pesanan.koreksi', $this->order))->getContent()
            .$this->get(route('admin.pesanan'))->getContent();

        // Teknisi aktif: halaman tanpa nilai; nilai hanya di respons POST no-store.
        $this->actingAs($this->technician);
        $html .= $this->get(route('teknisi.pesanan.show', $this->order))->getContent()
            .$this->get(route('teknisi.antrean'))->getContent()
            .$this->get(route('teknisi.dashboard'))->getContent();
        $this->post(route('teknisi.pesanan.akses', $this->order))->assertOk()->assertHeader('Pragma', 'no-cache');

        $this->actingAs($this->admin);
        $this->post(route('admin.pesanan.status', $this->order), ['status' => ServiceStatus::Dibatalkan->value, 'note' => 'Batal'])
            ->assertSessionHasNoErrors();
        $html .= $this->get(route('admin.pesanan.show', $this->order))->getContent();

        $this->actingAs($this->technician);
        $html .= $this->get(route('teknisi.riwayat'))->getContent()
            .$this->get(route('teknisi.pesanan.show', $this->order))->getContent();

        $this->assertStringNotContainsString(self::SECRET, $html);

        $order = $this->order->fresh();
        $stored = json_encode([
            $order->toArray(),
            $order->load('deviceAccess', 'statusHistories', 'assignments', 'corrections', 'priorityChanges')->toArray(),
            AuditLog::query()->get()->toArray(),
            session()->all(),
        ]);
        $this->assertStringNotContainsString(self::SECRET, $stored);
        $this->assertNull($order->deviceAccess->secret);

        $this->assertStringNotContainsString(self::SECRET, $logged);
    }
}
