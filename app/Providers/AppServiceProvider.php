<?php

namespace App\Providers;

use App\Services\JejakOrganisasiService;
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
        // Menu navigasi dan jejak organisasi dihitung dari pengguna yang sedang masuk. Beranda dan kasir juga
        // menerimanya, karena isi halaman dirender sebelum layout sehingga tidak bisa memakai variabel milik layout.
        View::composer(['layouts.app', 'dashboard', 'lokal.kasir'], function ($view) {
            $pengguna = Auth::user();

            $menu = $pengguna === null ? [] : app(MenuService::class)->untukPengguna($pengguna);

            $view->with('menu', $menu);
            $view->with('kelompokMenu', MenuService::kelompokkan($menu));
            $view->with('jejakPengguna', $pengguna === null
                ? ['peran' => null, 'jejak' => []]
                : app(JejakOrganisasiService::class)->untukPengguna($pengguna));
        });
    }
}
