<?php

namespace App\Providers;

use App\Services\MenuService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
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
        // Menu navigasi dihitung dari izin pengguna yang sedang masuk, sehingga cukup dihitung sekali per tampilan.
        View::composer('layouts.app', function ($view) {
            $pengguna = Auth::user();

            $view->with('menu', $pengguna === null ? [] : app(MenuService::class)->untukPengguna($pengguna));
        });
    }
}
