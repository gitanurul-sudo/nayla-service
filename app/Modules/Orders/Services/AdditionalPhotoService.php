<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Enums\PhotoStage;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Foto tambahan tahap penerimaan (G14, G14a, O5; AC-49): hanya Admin,
 * is_initial = false, total foto penerimaan per pesanan maks 15.
 * Foto awal tidak pernah disentuh (D2). Gagal → file yang tertulis dihapus.
 */
class AdditionalPhotoService
{
    public const MAX_RECEPTION_PHOTOS = 15;

    public function __construct(private readonly OrderPhotoStorage $storage) {}

    /**
     * @param  list<UploadedFile>  $photos
     */
    public function add(Order $order, array $photos, User $admin): int
    {
        $stored = [];

        try {
            return DB::transaction(function () use ($order, $photos, $admin, &$stored) {
                // Kunci pesanan agar dua unggahan bersamaan tidak melewati batas total.
                $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
                $existing = $order->photos()->where('stage', PhotoStage::Penerimaan)->count();

                if ($existing + count($photos) > self::MAX_RECEPTION_PHOTOS) {
                    throw ValidationException::withMessages([
                        'photos' => 'Total foto penerimaan maksimal '.self::MAX_RECEPTION_PHOTOS.'. Sisa kuota: '.max(0, self::MAX_RECEPTION_PHOTOS - $existing).'.',
                    ]);
                }

                foreach ($photos as $photo) {
                    $path = $this->storage->store($order, $photo);
                    $stored[] = $path;

                    $order->photos()->create([
                        'stage' => PhotoStage::Penerimaan,
                        'is_initial' => false,
                        'disk' => OrderPhotoStorage::DISK,
                        'path' => $path,
                        'mime' => (string) $photo->getMimeType(),
                        'size_bytes' => (int) $photo->getSize(),
                        'uploaded_by' => $admin->getKey(),
                    ]);
                }

                return count($photos);
            });
        } catch (Throwable $e) {
            $this->storage->delete($stored);

            throw $e;
        }
    }
}
