<?php

namespace App\Modules\Orders\ViewComposers;

use Illuminate\View\View;

/**
 * Menyuntikkan tautan milik Orders ke detail pelanggan (AR-2, T3; spec §4.1).
 * View Customers hanya merender `$customerDetailLinks` (data generik).
 */
class CustomerDetailLinksComposer
{
    public const VIEW = 'admin.pelanggan.detail';

    public function compose(View $view): void
    {
        $customer = $view->getData()['customer'] ?? null;

        if ($customer === null) {
            return;
        }

        $view->with('customerDetailLinks', [
            [
                'label' => 'Riwayat Servis (cabang ini)',
                'description' => 'Semua pesanan profil ini di cabang Anda.',
                'url' => route('admin.pelanggan.riwayat', $customer),
                'icon' => 'history',
            ],
        ]);
    }
}
