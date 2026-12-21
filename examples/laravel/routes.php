<?php

declare(strict_types=1);

/**
 * Kopyalayın: routes/paysera.php
 *
 * Laravel 11, bootstrap/app.php içinde web dosyasından ayrı yükleyin
 * (csrf-exemption-snippet.php içindeki then kapanışı). Böylece callback
 * oturum ve CSRF middleware'ine girmez.
 *
 * Laravel 10, RouteServiceProvider::boot içinde middleware grubu olmadan:
 * require base_path('routes/paysera.php');
 *
 * Bu dosyayı routes/web.php içinden require etmek callback'i web grubuna sokar
 * ve 419 üretir. O durumda csrf-exemption-snippet.php zorunludur.
 */

use App\Http\Controllers\PayseraPaymentController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function (): void {
    Route::get('/odeme/baslat', [PayseraPaymentController::class, 'start'])->name('paysera.start');
    Route::get('/odeme/tamam', [PayseraPaymentController::class, 'accept'])->name('paysera.accept');
    Route::get('/odeme/iptal', [PayseraPaymentController::class, 'cancel'])->name('paysera.cancel');
    Route::get('/odeme/modern', [PayseraPaymentController::class, 'modern'])->name('paysera.modern');
});

Route::match(['GET', 'POST'], '/odeme/callback', [PayseraPaymentController::class, 'callback'])
    ->name('paysera.callback');

Route::post('/odeme/modern/webhook', [PayseraPaymentController::class, 'modernWebhook'])
    ->name('paysera.modern.webhook');
