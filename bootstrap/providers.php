<?php

use App\Modules\Consultations\ConsultationsServiceProvider;
use App\Modules\Orders\OrdersServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    OrdersServiceProvider::class,
    ConsultationsServiceProvider::class,
];
