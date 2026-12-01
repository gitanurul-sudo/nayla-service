<?php

namespace App\Modules\Orders\Services;

use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Enums\PhotoStage;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Penerimaan pesanan dalam satu transaksi (spec 3.2 §4.3, §4.4).
 *
 * Urutan: cek token → profil (pilih/buat) → nomor nota → pesanan → riwayat
 * `null → baru_dicatat` → akses perangkat terenkripsi → foto awal.
 * Gagal di titik mana pun → DB rollback + file yang sudah tertulis dihapus
 * (tidak ada pesanan, nomor, profil baru, riwayat, atau file yatim).
 * Token sama (submit ulang / bersamaan) → pesanan yang sudah ada dikembalikan.
 */
class OrderIntakeService
{
    public const PHOTO_DISK = 'local';

    public function __construct(
        private readonly OrderNumberGenerator $numbers,
        private readonly DeviceAccessVault $vault,
    ) {}

    /**
     * @param  array<string, mixed>  $data  hasil StoreOrderRequest::intakeData()
     * @param  list<UploadedFile>  $photos
     * @return array{0: Order, 1: bool} [pesanan, baru dibuat?]
     */
    public function intake(array $data, array $photos, User $admin): array
    {
        $existing = $this->findByToken($data['submission_token']);

        if ($existing !== null) {
            return [$existing, false];
        }

        $stored = [];

        try {
            $order = DB::transaction(function () use ($data, $photos, $admin, &$stored) {
                $customerId = $data['customer_id'] ?? Customer::query()->create($data['new_customer'] + ['address' => null])->getKey();

                $order = new Order($data['order']);
                $order->forceFill([
                    'order_number' => $this->numbers->next(),
                    'customer_id' => $customerId,
                    'priority' => $data['priority'],
                    'service_status' => ServiceStatus::BaruDicatat,
                    'submission_token' => $data['submission_token'],
                    'received_by' => $admin->getKey(),
                ])->save();

                $order->statusHistories()->create([
                    'from_status' => null,
                    'to_status' => ServiceStatus::BaruDicatat,
                    'changed_by' => $admin->getKey(),
                ]);

                $this->vault->record($order, $data['access_method'], $data['access_secret'], (int) $admin->getKey());

                foreach ($photos as $photo) {
                    $path = $this->storePhoto($order, $photo);
                    $stored[] = $path;

                    $order->photos()->create([
                        'stage' => PhotoStage::Penerimaan,
                        'is_initial' => true,
                        'disk' => self::PHOTO_DISK,
                        'path' => $path,
                        'mime' => (string) $photo->getMimeType(),
                        'size_bytes' => (int) $photo->getSize(),
                        'uploaded_by' => $admin->getKey(),
                    ]);
                }

                return $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            $this->deleteFiles($stored);

            // Request bersamaan dengan token sama sudah menang lebih dulu (AC-42).
            $winner = $this->findByToken($data['submission_token']);

            if ($winner !== null) {
                return [$winner, false];
            }

            throw $e;
        } catch (Throwable $e) {
            $this->deleteFiles($stored);

            throw $e;
        }

        return [$order, true];
    }

    protected function findByToken(string $token): ?Order
    {
        return Order::query()->where('submission_token', $token)->first();
    }

    /** Nama file acak (uuid) + ekstensi dari deteksi isi file, di disk privat. */
    protected function storePhoto(Order $order, UploadedFile $photo): string
    {
        $extension = $photo->guessExtension() === 'png' ? 'png' : 'jpg';
        $path = Storage::disk(self::PHOTO_DISK)->putFileAs("orders/{$order->getKey()}", $photo, Str::uuid().'.'.$extension);

        if ($path === false) {
            throw new RuntimeException('Foto gagal disimpan.');
        }

        return $path;
    }

    /**
     * @param  list<string>  $paths
     */
    private function deleteFiles(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk(self::PHOTO_DISK)->delete($paths);
        }
    }
}
