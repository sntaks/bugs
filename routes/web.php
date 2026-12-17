<?php

use App\Http\Controllers\B2CBalanceResultController;
use App\Http\Controllers\B2CBalanceTimeoutController;
use App\Http\Controllers\C2BBalanceResultController;
use App\Http\Controllers\C2BBalanceTimeoutController;
use App\Http\Controllers\VerifyAccountController;
use App\Http\Controllers\WithdrawResultController;
use App\Http\Controllers\WithdrawStatusResultController;
use App\Http\Controllers\WithdrawStatusTimeoutController;
use App\Http\Controllers\WithdrawTimeoutController;
use App\Http\Middleware\VerifyMpesaCallbackToken;
use App\Models\Category;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('welcome', [
    'categories' => Category::query()->where('is_active', true)->orderByDesc('base_max_amount')->get(['name', 'description', 'base_min_amount', 'base_max_amount']),
]))->name('home');

// Redirect authenticated users to admin panel, or verification if unverified
Route::middleware(['auth'])->get('/dashboard', function () {
    if (! auth()->user()->hasVerifiedEmail()) {
        return redirect()->route('verification.notice');
    }

    return redirect('/console');
})->name('dashboard');

Route::get('/account/verify/{id}/{hash}', VerifyAccountController::class)
    ->middleware(['signed', 'throttle:6,1'])
    ->whereNumber('id')
    ->name('account.verify');

Route::middleware(VerifyMpesaCallbackToken::class)->group(function (): void {
    Route::post('/result/{token}', WithdrawResultController::class);
    Route::post('/timeout/{token}', WithdrawTimeoutController::class);
    Route::post('/b2c/balance/result/{token}', B2CBalanceResultController::class);
    Route::post('/b2c/balance/timeout/{token}', B2CBalanceTimeoutController::class);
    Route::post('/c2b/balance/result/{token}', C2BBalanceResultController::class);
    Route::post('/c2b/balance/timeout/{token}', C2BBalanceTimeoutController::class);
    Route::post('/b2c/status/result/{token}', WithdrawStatusResultController::class);
    Route::post('/b2c/status/timeout/{token}', WithdrawStatusTimeoutController::class);
});

require __DIR__.'/settings.php';
