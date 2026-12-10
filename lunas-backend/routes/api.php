
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\LayananController;
use App\Http\Controllers\Api\PelangganController;
use App\Http\Controllers\Api\PesananController;
use App\Http\Controllers\Api\PembayaranController;
use App\Http\Controllers\Api\RiwayatStatusController;

Route::get('/layanan', [LayananController::class, 'index']);

Route::get('/pelanggan', [PelangganController::class, 'index']);
Route::post('/pelanggan', [PelangganController::class, 'store']);

Route::get('/pesanan', [PesananController::class, 'index']);
Route::post('/pesanan', [PesananController::class, 'store']);
Route::get('/tracking/{kode}', [PesananController::class, 'tracking']);
Route::get('/pesanan/{kode}', [PesananController::class, 'show']);
Route::post('/pesanan/{kode}/kirim-ulang', [PesananController::class, 'kirimUlangStruk']);
Route::patch('/pesanan/{id}/status', [PesananController::class, 'updateStatus']);

Route::get('/pembayaran', [PembayaranController::class, 'index']);
Route::post('/pembayaran', [PembayaranController::class, 'store']);
Route::get('/pembayaran/{id}', [PembayaranController::class, 'show']);

Route::get('/riwayat-status', [RiwayatStatusController::class, 'index']);
Route::get('/riwayat-status/{id}', [RiwayatStatusController::class, 'show']);
