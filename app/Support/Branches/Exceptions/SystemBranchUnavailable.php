<?php

namespace App\Support\Branches\Exceptions;

use RuntimeException;

/**
 * Konteks cabang sistem (CLI/queue/proses terjadwal) tidak valid: cabang tidak
 * ditemukan di database atau nonaktif. Gagal tertutup.
 */
final class SystemBranchUnavailable extends RuntimeException {}
