<?php

namespace App\Modules\Diagnosis\Services;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Simpan dengan lock_version basi (OD-23 keputusan 2a): 409, tidak menimpa data orang lain.
 * Form biasa → kembali dengan pesan; simpan otomatis (JSON) → 409.
 */
final class StaleDiagnosisException extends HttpException
{
    public function __construct(string $message)
    {
        parent::__construct(409, $message);
    }
}
