<?php

/**
 * Proses anak untuk uji transaksi bersamaan (Slice 11B, keputusan 2a).
 *
 * Dipanggil oleh Tests\Feature\Security\ConcurrencyTest dengan env database testing. Semua worker
 * menunggu sampai detik mulai yang sama (barrier) lalu menjalankan skenario, hasil dicetak JSON.
 *
 * Argumen: base64(JSON {scenario, start_at, user_id, ...}).
 */

use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Services\StockMovementService;
use App\Modules\Inventory\Services\StockTransferService;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\OrderNumberGenerator;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentType;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Users\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$job = json_decode(base64_decode($argv[1] ?? ''), true, flags: JSON_THROW_ON_ERROR);

$user = User::query()->findOrFail($job['user_id']);
Auth::guard('web')->setUser($user);
DB::connection()->getPdo(); // koneksi dibuka sebelum barrier agar start serempak

while (microtime(true) < $job['start_at']) {
    usleep(500);
}

$result = ['ok' => [], 'rejected' => [], 'error' => null];

try {
    switch ($job['scenario']) {
        case 'order_number':
            for ($i = 0; $i < $job['count']; $i++) {
                $result['ok'][] = DB::transaction(fn () => app(OrderNumberGenerator::class)->next());
            }
            break;

        case 'last_stock_unit':
            $part = SparePart::query()->findOrFail($job['part_id']);
            try {
                DB::transaction(fn () => app(StockMovementService::class)
                    ->recordUsage($part, 1, 'Uji bersamaan', $user, (string) Str::uuid()));
                $result['ok'][] = 'used';
            } catch (ValidationException $e) {
                $result['rejected'][] = $e->validator->errors()->first();
            }
            break;

        case 'first_stock_purchase':
            $part = SparePart::query()->findOrFail($job['part_id']);
            DB::transaction(fn () => app(StockMovementService::class)
                ->recordPurchase($part, 2, 100000, $user, (string) Str::uuid()));
            $result['ok'][] = 'bought';
            break;

        case 'payment':
            $order = Order::query()->findOrFail($job['order_id']);
            try {
                app(PaymentService::class)->record($order, PaymentType::Pembayaran, PaymentMethod::Tunai,
                    $job['amount'], now(), null, $user, (string) Str::uuid());
                $result['ok'][] = 'paid';
            } catch (ValidationException $e) {
                $result['rejected'][] = $e->validator->errors()->first();
            }
            break;

        case 'transfer_receive':
            try {
                app(StockTransferService::class)->receive($job['transfer_id'], $user);
                $result['ok'][] = 'received';
            } catch (ValidationException $e) {
                $result['rejected'][] = $e->validator->errors()->first();
            }
            break;

        default:
            throw new InvalidArgumentException('Skenario tidak dikenal: '.$job['scenario']);
    }
} catch (Throwable $e) {
    $result['error'] = get_class($e).': '.$e->getMessage();
}

echo json_encode($result, JSON_THROW_ON_ERROR);
