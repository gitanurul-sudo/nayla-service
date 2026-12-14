<?php

namespace App\Modules\Inventory\PriceList;

use RuntimeException;

/** Pesan untuk pengguna saat file daftar harga supplier tidak bisa dipakai (CR-UJI-31). */
final class SupplierPriceListException extends RuntimeException {}
