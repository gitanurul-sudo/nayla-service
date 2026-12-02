<?php

use App\Modules\Consultations\ConsultationsServiceProvider;
use App\Modules\Orders\OrdersServiceProvider;
use App\Modules\Payments\PaymentsServiceProvider;
use App\Modules\Purchases\PurchasesServiceProvider;
use App\Modules\Repairs\RepairsServiceProvider;
use App\Modules\Reports\ReportsServiceProvider;
use App\Modules\Tracking\TrackingServiceProvider;
use App\Modules\Warranties\WarrantiesServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    OrdersServiceProvider::class,
    ConsultationsServiceProvider::class,
    TrackingServiceProvider::class,
    PurchasesServiceProvider::class,
    RepairsServiceProvider::class,
    PaymentsServiceProvider::class,
    WarrantiesServiceProvider::class,
    ReportsServiceProvider::class,
];
