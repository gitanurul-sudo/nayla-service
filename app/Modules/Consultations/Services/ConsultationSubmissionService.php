<?php

namespace App\Modules\Consultations\Services;

use App\Modules\Consultations\Models\Consultation;
use App\Support\WhatsApp\WhatsAppNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Simpan konsultasi publik (FR-PUB-03, FR-PUB-06; OD-04, OD-10(4)).
 *
 * - Cabang dari PublicBranchContext: toko pilihan pelanggan (cabang aktif > 1) atau satu-satunya
 *   cabang aktif; tanpa keduanya gagal tertutup 503.
 * - Tidak membuat pelanggan/pesanan (FR-PUB-06).
 * - Foto: disk privat, nama uuid + ekstensi hasil deteksi; transaksi gagal → file dihapus.
 */
class ConsultationSubmissionService
{
    public const DISK = 'local';

    /** @var list<string> path yang sudah tersimpan di request ini; dihapus bila transaksi gagal. */
    private array $stored = [];

    public function __construct(private readonly ConsultationNumberGenerator $numbers) {}

    /**
     * @param  array{nama: string, whatsapp: string, model_hp: string, keluhan: string}  $data
     */
    public function submit(array $data, ?UploadedFile $photo): Consultation
    {
        $this->stored = [];

        try {
            return DB::transaction(function () use ($data, $photo) {
                $consultation = new Consultation([
                    'name' => trim($data['nama']),
                    'whatsapp' => WhatsAppNumber::normalize($data['whatsapp']),
                    'device_model' => trim($data['model_hp']),
                    'complaint' => trim($data['keluhan']),
                ]);
                $consultation->forceFill(['code' => $this->numbers->next()]);

                if ($photo !== null) {
                    $consultation->forceFill([
                        'photo_disk' => self::DISK,
                        'photo_path' => $this->storePhoto($photo),
                        'photo_mime' => $photo->getMimeType(),
                    ]);
                }

                $consultation->save();

                return $consultation;
            });
        } catch (Throwable $e) {
            if ($this->stored !== []) {
                Storage::disk(self::DISK)->delete($this->stored);
            }

            throw $e;
        }
    }

    protected function storePhoto(UploadedFile $photo): string
    {
        $extension = $photo->guessExtension() === 'png' ? 'png' : 'jpg';
        $path = Storage::disk(self::DISK)->putFileAs('consultations/'.now()->format('Y/m'), $photo, Str::uuid().'.'.$extension);

        if ($path === false) {
            throw new RuntimeException('Foto konsultasi gagal disimpan.');
        }

        // Dicatat segera setelah file ada, sebelum langkah lain yang bisa gagal.
        $this->stored[] = $path;

        return $path;
    }
}
