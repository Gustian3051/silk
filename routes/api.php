<?php

use App\Http\Controllers\API\Auth\LoginController;
use App\Http\Controllers\API\Pengguna\BerandaController;
use App\Http\Controllers\API\Pengguna\DetailController;
use App\Http\Controllers\API\Pengguna\InformasiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::post('login', [LoginController::class, 'store'])->middleware('throttle:login')->name('api.login.store');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('beranda', [BerandaController::class, 'index'])->name('api.beranda');
    Route::get('informasi-peminjaman', [InformasiController::class, 'indexPeminjaman'])->name('api.informasi.peminjaman');

    // harus paling akhir: menangkap semua path yang tersisa
    Route::get('{nama_barang}', [DetailController::class, 'index'])->name('api.detail');
});
