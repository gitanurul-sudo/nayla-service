<?php

namespace App\Modules\Purchases\Imports;

use RuntimeException;

/** File import tidak bisa dipakai sama sekali (format, judul kolom, terlalu banyak baris). */
final class StockImportException extends RuntimeException {}
