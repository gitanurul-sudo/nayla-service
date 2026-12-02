<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Models\Order;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * File foto pesanan di disk PRIVAT (D2). Nama acak (uuid) + ekstensi hasil
 * deteksi isi file; tidak pernah memakai nama dari klien.
 */
class OrderPhotoStorage
{
    public const DISK = 'local';

    public function store(Order $order, UploadedFile $photo): string
    {
        $extension = $photo->guessExtension() === 'png' ? 'png' : 'jpg';
        $path = Storage::disk(self::DISK)->putFileAs("orders/{$order->getKey()}", $photo, Str::uuid().'.'.$extension);

        if ($path === false) {
            throw new RuntimeException('Foto gagal disimpan.');
        }

        return $path;
    }

    /**
     * @param  list<string>  $paths
     */
    public function delete(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk(self::DISK)->delete($paths);
        }
    }
}
