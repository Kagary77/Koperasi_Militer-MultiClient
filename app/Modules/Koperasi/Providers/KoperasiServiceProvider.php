<?php

namespace App\Modules\Koperasi\Providers;

use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class KoperasiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $viewsPath = dirname(__DIR__).'/resources/views';

        $this->loadViewsFrom($viewsPath, 'koperasi');

        Livewire::addNamespace(
            namespace: 'koperasi',
            viewPath: $viewsPath.'/livewire',
        );
    }
}
