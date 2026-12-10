<?php

namespace App\Modules\Orders\Services;

use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Enums\PhotoStage;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Events\OrderReceived;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Queries\WarrantySourceLookup;
use App\Modules\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
    public const PHOTO_DISK = OrderPhotoStorage::DISK;

    public function __construct(
        private readonly OrderNumberGenerator $numbers,
        private readonly DeviceAccessVault $vault,
        private readonly OrderPhotoStorage $photoStorage = new OrderPhotoStorage,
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

                $warrantyOf = $this->warrantySource($data['warranty_of_order_id'] ?? null, $data['customer_id'] ?? null);

                $order = new Order($data['order']);
                $order->forceFill([
                    'order_number' => $this->numbers->next(),
                    'customer_id' => $customerId,
                    'priority' => $data['priority'],
                    'service_status' => ServiceStatus::BaruDicatat,
                    'submission_token' => $data['submission_token'],
                    'received_by' => $admin->getKey(),
                    'warranty_of_order_id' => $warrantyOf?->getKey(),
                ])->save();

                $order->statusHistories()->create([
                    'from_status' => null,
                    'to_status' => ServiceStatus::BaruDicatat,
                    'changed_by' => $admin->getKey(),
                ]);

                $this->vault->record($order, $data['access_method'], $data['access_secret'], (int) $admin->getKey());

                // Satu akun Teknisi per cabang → langsung ditugaskan, Admin tidak perlu memilih.
                app(AssignmentService::class)->assignBranchTechnician($order, $admin);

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

                // Klaim garansi (Slice 7B): Warranties memvalidasi & mencatat item klaim; gagal → rollback.
                event(new OrderReceived($order, $admin, $data['warranty_claim'] ?? []));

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

    /**
     * Nota asal klaim garansi: pelanggan sama, sudah Selesai, bukan nota klaim — boleh cabang lain
     * (Slice 9B, OD-09 keputusan 3a). Nota klaim tetap dibuat di cabang staf.
     */
    private function warrantySource(?int $orderId, ?int $customerId): ?Order
    {
        if ($orderId === null) {
            return null;
        }

        $source = $customerId !== null ? app(WarrantySourceLookup::class)->byId($orderId, $customerId) : null;
        if ($source === null) {
            throw ValidationException::withMessages(['warranty_of_order_id' => 'Nota asal klaim harus pesanan Selesai milik pelanggan yang sama (bukan nota klaim).']);
        }

        return $source;
    }

    protected function findByToken(string $token): ?Order
    {
        return Order::query()->where('submission_token', $token)->first();
    }

    protected function storePhoto(Order $order, UploadedFile $photo): string
    {
        return $this->photoStorage->store($order, $photo);
    }

    /**
     * @param  list<string>  $paths
     */
    private function deleteFiles(array $paths): void
    {
        $this->photoStorage->delete($paths);
    }
}
