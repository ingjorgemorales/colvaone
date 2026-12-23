<?php

namespace App\Providers;

use App\Models\ClosingActivity;
use App\Models\User;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.colvaone');
        Paginator::defaultSimpleView('vendor.pagination.simple-colvaone');

        // Usuarios en copia (CC) de alguna actividad del cronograma de cierre: acceso de consulta.
        Gate::define('closing.cc-access', fn (User $user) => ClosingActivity::hasCcAccess($user));
    }
}
