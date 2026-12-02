<?php

/**
 * Garansi (Slice 7B; OD-18). Pilihan masa garansi per item (hari; 0 = tanpa garansi) dan default
 * garansi jasa untuk servis (termasuk tanpa sparepart).
 */
return [
    'day_options' => [0, 7, 14, 30, 60, 90],
    'service_days' => (int) env('WARRANTY_SERVICE_DAYS', 7),
];
