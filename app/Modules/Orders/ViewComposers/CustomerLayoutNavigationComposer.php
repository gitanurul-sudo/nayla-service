<?php

namespace App\Modules\Orders\ViewComposers;

use Illuminate\View\View;

/**
 * Menyuntikkan tautan navigasi milik Orders ke layout Customers (AR-2, T3).
 *
 * Customers tidak boleh bergantung pada Orders, termasuk di view. Layout
 * Customers hanya merender `$moduleNavLinks` (data generik) pada slot posisi
 * yang ia sediakan; nama route Orders hanya disebut di sini. Arah dependency
 * tetap Orders -> Customers.
 *
 * Badge jumlah pesanan sengaja tidak disediakan sampai data pesanan nyata
 * tersedia (Fase 3.2.5).
 */
class CustomerLayoutNavigationComposer
{
    /** View Customers yang menerima tautan ini. */
    public const VIEW = 'admin.pelanggan.layout';

    public function compose(View $view): void
    {
        $view->with('moduleNavLinks', [
            'after-dashboard' => [
                $this->link('Pesanan', 'admin.pesanan', 'file-text'),
                $this->link('Review Diagnosis', 'admin.diagnosis', 'stethoscope'),
            ],
            'after-pelanggan' => [
                $this->link('Sparepart', 'admin.sparepart', 'package'),
                $this->link('Kategori Layanan', 'admin.kategori-layanan', 'tags'),
            ],
            'after-laporan' => [
                $this->link('Audit Log', 'admin.audit', 'shield-check'),
            ],
        ]);
    }

    /**
     * @return array{label: string, url: string, icon: string}
     */
    private function link(string $label, string $route, string $icon): array
    {
        return ['label' => $label, 'url' => route($route), 'icon' => $icon];
    }
}
