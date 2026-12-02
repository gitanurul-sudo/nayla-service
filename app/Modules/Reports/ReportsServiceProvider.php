<?php

namespace App\Modules\Reports;

use App\Modules\Customers\Contracts\CustomerInsights;
use App\Modules\Reports\Queries\CustomerInsightsQuery;
use Illuminate\Support\ServiceProvider;

/**
 * Service provider modul Reports (Slice 8). Reports hanya membaca data modul lain dan
 * menyediakan implementasi kontrak statistik untuk modul yang tidak boleh bergantung ke Orders.
 */
class ReportsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CustomerInsights::class, CustomerInsightsQuery::class);
    }
}
