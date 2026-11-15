<?php

namespace App\Support\Branches\Exceptions;

use RuntimeException;

/**
 * Cabang untuk provisioning akun staf (CLI) tidak valid (ADR-001 §7.3 C).
 * Pesan ditujukan ke operator server dan tidak memuat data akun.
 */
final class ProvisioningBranchUnavailable extends RuntimeException {}
