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
 * Foto tambahan pesanan, privat (G14, G14a, O5; AC-49).
 *
 * - Penerimaan: hanya Admin, is_initial = false, total maks 15. Foto awal tidak disentuh (D2).
 * - Diagnosis (Slice 3A, keputusan 4a): Teknisi bertugas atau Admin, total 0–5.
 *   Otorisasi aktor dicek di controller pemanggil.
 * Gagal → file yang sudah tertulis dihapus.
 */
class AdditionalPhotoService
{
    public const MAX_RECEPTION_PHOTOS = 15;

    public const MAX_DIAGNOSIS_PHOTOS = 5;

    public function __construct(private readonly OrderPhotoStorage $storage) {}

    /**
     * @param  list<UploadedFile>  $photos
     */
    public function add(Order $order, array $photos, User $admin): int
    {
        return $this->addForStage($order, $photos, $admin, PhotoStage::Penerimaan, self::MAX_RECEPTION_PHOTOS, 'penerimaan');
    }

    /**
     * @param  list<UploadedFile>  $photos
     */
    public function addDiagnosis(Order $order, array $photos, User $uploader): int
    {
        return $this->addForStage($order, $photos, $uploader, PhotoStage::Diagnosis, self::MAX_DIAGNOSIS_PHOTOS, 'diagnosis');
    }

    /**
     * @param  list<UploadedFile>  $photos
     */
    private function addForStage(Order $order, array $photos, User $uploader, PhotoStage $stage, int $max, string $label): int
    {
        $stored = [];

        try {
            return DB::transaction(function () use ($order, $photos, $uploader, $stage, $max, $label, &$stored) {
                // Kunci pesanan agar dua unggahan bersamaan tidak melewati batas total.
                $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
                $existing = $order->photos()->where('stage', $stage)->count();

                if ($existing + count($photos) > $max) {
                    throw ValidationException::withMessages([
                        'photos' => "Total foto {$label} maksimal {$max}. Sisa kuota: ".max(0, $max - $existing).'.',
                    ]);
                }

                foreach ($photos as $photo) {
                    $path = $this->storage->store($order, $photo);
                    $stored[] = $path;

                    $order->photos()->create([
                        'stage' => $stage,
                        'is_initial' => false,
                        'disk' => OrderPhotoStorage::DISK,
                        'path' => $path,
                        'mime' => (string) $photo->getMimeType(),
                        'size_bytes' => (int) $photo->getSize(),
                        'uploaded_by' => $uploader->getKey(),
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
