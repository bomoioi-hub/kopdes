<?php

use Illuminate\Support\Facades\Schedule;

// Sinkronisasi otomatis penjualan offline. Hanya aktif jika node ini mengetahui organisasi unit-nya.
// Perintah yang tidak bisa menghubungi database regional akan dicoba lagi pada jadwal berikutnya.
Schedule::command('kopdes:sinkron-tertunda', [env('KOPDES_UNIT_ORGANIZATION_ID')])
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->when(fn () => filled(env('KOPDES_UNIT_ORGANIZATION_ID')));
