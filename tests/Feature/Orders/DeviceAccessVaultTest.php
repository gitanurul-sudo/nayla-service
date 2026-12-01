<?php

namespace Tests\Feature\Orders;

use App\Modules\Orders\Enums\DeviceAccessMethod;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderDeviceAccess;
use App\Modules\Orders\Services\DeviceAccessVault;
use App\Modules\Users\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

/**
 * Nilai akses perangkat (G1, G1a, TS-1, TS-2-B; AC-08).
 */
class DeviceAccessVaultTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->order = Order::factory()->create();
    }

    private function vault(): DeviceAccessVault
    {
        return app(DeviceAccessVault::class);
    }

    private function rawSecret(OrderDeviceAccess $access): ?string
    {
        return OrderDeviceAccess::query()->whereKey($access->id)->value('secret');
    }

    public function test_pin_is_stored_as_ciphertext_only(): void
    {
        $access = $this->vault()->record($this->order, DeviceAccessMethod::Pin, '482915', $this->admin->id);

        $raw = $this->rawSecret($access);
        $this->assertNotNull($raw);
        $this->assertStringNotContainsString('482915', $raw);
        $this->assertStringNotContainsString('482915', base64_decode($raw));
        $this->assertSame('482915', $this->vault()->reveal($access->fresh()));
    }

    public function test_pattern_is_stored_as_encrypted_dot_sequence(): void
    {
        $access = $this->vault()->record($this->order, DeviceAccessMethod::Pola, '1-5-9-6', $this->admin->id);

        $this->assertStringNotContainsString('1-5-9-6', $this->rawSecret($access));
        $this->assertSame('1-5-9-6', $this->vault()->reveal($access->fresh()));
    }

    public function test_secret_is_hidden_from_serialization(): void
    {
        $access = $this->vault()->record($this->order, DeviceAccessMethod::Password, 'rahasia123', $this->admin->id);
        $order = $this->order->fresh()->load('deviceAccess');

        $this->assertArrayNotHasKey('secret', $access->fresh()->toArray());
        $this->assertStringNotContainsString('secret', $order->toJson());
        $this->assertSame('password', $order->toArray()['device_access']['method']);
    }

    public function test_app_key_cannot_decrypt_the_secret(): void
    {
        $access = $this->vault()->record($this->order, DeviceAccessMethod::Pin, '1234', $this->admin->id);

        $this->expectException(DecryptException::class);
        Crypt::decryptString($this->rawSecret($access));
    }

    public function test_methods_without_secret_store_null(): void
    {
        foreach ([DeviceAccessMethod::TidakPerlu, DeviceAccessMethod::DibukaPelanggan, DeviceAccessMethod::TidakBersedia] as $method) {
            $order = Order::factory()->create();
            $access = $this->vault()->record($order, $method, '', $this->admin->id);

            $this->assertNull($this->rawSecret($access));
            $this->assertNull($this->vault()->reveal($access));
        }
    }

    public function test_method_without_secret_rejects_a_value(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->vault()->record($this->order, DeviceAccessMethod::TidakPerlu, '1234', $this->admin->id);
    }

    public function test_invalid_values_are_rejected_without_leaking_them(): void
    {
        $cases = [
            [DeviceAccessMethod::Pin, '12a4'],
            [DeviceAccessMethod::Pin, '123'],
            [DeviceAccessMethod::Pin, null],
            [DeviceAccessMethod::Pola, '1-2-3'],
            [DeviceAccessMethod::Pola, '1-2-2-3'],
            [DeviceAccessMethod::Pola, '0-1-2-3'],
            [DeviceAccessMethod::Password, ''],
        ];

        foreach ($cases as [$method, $value]) {
            try {
                $this->vault()->record($this->order, $method, $value, $this->admin->id);
                $this->fail("{$method->value} '{$value}' seharusnya ditolak.");
            } catch (InvalidArgumentException $e) {
                if ($value !== null && $value !== '') {
                    $this->assertStringNotContainsString($value, $e->getMessage());
                }
            }
        }

        $this->assertSame(0, OrderDeviceAccess::query()->count());
    }

    public function test_pattern_rules(): void
    {
        $this->assertTrue(DeviceAccessVault::isValidPattern('1-2-3-4'));
        $this->assertTrue(DeviceAccessVault::isValidPattern('1-2-3-4-5-6-7-8-9'));
        $this->assertFalse(DeviceAccessVault::isValidPattern('1-2-3'));
        $this->assertFalse(DeviceAccessVault::isValidPattern('1-1-2-3'));
        $this->assertFalse(DeviceAccessVault::isValidPattern('1234'));
    }

    public function test_clear_nulls_ciphertext_and_sets_cleared_at(): void
    {
        $access = $this->vault()->record($this->order, DeviceAccessMethod::Pin, '9999', $this->admin->id);

        $this->vault()->clear($access);

        $fresh = $access->fresh();
        $this->assertNull($fresh->secret);
        $this->assertNotNull($fresh->cleared_at);
        $this->assertSame(DeviceAccessMethod::Pin, $fresh->method);
        $this->assertNull($this->vault()->reveal($fresh));
    }

    public function test_one_access_row_per_order(): void
    {
        $this->vault()->record($this->order, DeviceAccessMethod::TidakPerlu, null, $this->admin->id);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->vault()->record($this->order, DeviceAccessMethod::TidakPerlu, null, $this->admin->id);
    }

    public function test_missing_key_fails_closed(): void
    {
        $vault = new DeviceAccessVault(null, config('app.key'));

        $this->expectException(RuntimeException::class);
        $vault->record($this->order, DeviceAccessMethod::Pin, '1234', $this->admin->id);
    }

    public function test_key_equal_to_app_key_is_refused(): void
    {
        $vault = new DeviceAccessVault(config('app.key'), config('app.key'));

        $this->expectException(RuntimeException::class);
        $vault->record($this->order, DeviceAccessMethod::Pin, '1234', $this->admin->id);
    }

    public function test_malformed_key_is_refused(): void
    {
        $vault = new DeviceAccessVault('base64:'.base64_encode('pendek'), config('app.key'));

        $this->expectException(RuntimeException::class);
        $vault->record($this->order, DeviceAccessMethod::Pin, '1234', $this->admin->id);
    }

    public function test_device_key_command_prints_a_valid_key(): void
    {
        $this->artisan('nayla:device-key')
            ->expectsOutputToContain('base64:')
            ->assertSuccessful();

        $key = 'base64:'.base64_encode(random_bytes(32));
        $vault = new DeviceAccessVault($key, config('app.key'));
        $access = $vault->record($this->order, DeviceAccessMethod::Pin, '2468', $this->admin->id);
        $this->assertSame('2468', $vault->reveal($access));
    }

    public function test_secret_field_is_never_flashed_to_session(): void
    {
        $handler = app(ExceptionHandler::class);
        $property = new \ReflectionProperty($handler, 'dontFlash');

        $this->assertContains('device_access_secret', $property->getValue($handler));
    }
}
