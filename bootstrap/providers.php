<?php

use App\Modules\Catalog\CatalogServiceProvider;
use App\Modules\Koperasi\Providers\KoperasiServiceProvider;
use App\Modules\Ordering\OrderingServiceProvider;
use App\Modules\Payments\PaymentsServiceProvider;
use App\Modules\Pos\PosServiceProvider;
use App\Modules\Pusat\PusatServiceProvider;
use App\Modules\Reporting\ReportingServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    CatalogServiceProvider::class,
    KoperasiServiceProvider::class,
    OrderingServiceProvider::class,
    PaymentsServiceProvider::class,
    PosServiceProvider::class,
    PusatServiceProvider::class,
    ReportingServiceProvider::class,
    AppServiceProvider::class,
    FortifyServiceProvider::class,
];
