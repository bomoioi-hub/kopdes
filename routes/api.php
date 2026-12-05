<?php

use App\Http\Controllers\Api\BacaController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('token.api')->group(function () {
    Route::get('/organisasi', [BacaController::class, 'organisasi']);
    Route::get('/organisasi/{organisasi}/stok', [BacaController::class, 'stok'])->whereUuid('organisasi');
    Route::get('/organisasi/{organisasi}/penjualan', [BacaController::class, 'penjualan'])->whereUuid('organisasi');
});
