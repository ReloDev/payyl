<?php

use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\PlateformController as AdminPlateformController;
use App\Http\Controllers\Admin\TransactionController as AdminTransactionController;
use App\Http\Controllers\TransactionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', [TransactionController::class, 'start_pay_to'])->name('start_pay_to');
Route::post('/start_payment_init', [TransactionController::class, 'start_payment_init'])->name('start_payment_init');

Route::post('/init_payment', [TransactionController::class, 'init_payment'])->name('init_payment');
Route::get('/make_payment/{reference}/{number?}/{mode?}/{country?}', [TransactionController::class, 'make_payment'])->name('make_payment');
Route::post('/start_payment', [TransactionController::class, 'start_payment'])->name('start_payment');
Route::get('/quit/{reference}', [TransactionController::class, 'quit'])->name('quit');

Route::get('/entry_point/{reference}', [TransactionController::class, 'entry_point'])->name('entry_point');
Route::get('/payment_status_json/{reference}', [TransactionController::class, 'payment_status_json'])->name('payment_status_json');

Route::get('/default_callback/{status}', function (Request $request, string $status) {
    if (session()->has('from_back')) {
        session()->forget('from_back');

        return view('payment_status', compact('status'));
    }

    return 'Not autorized';
})->name('default_callback');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->name('login.submit');

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/plateforms/{plateform}', [AdminPlateformController::class, 'show'])->name('plateforms.show');
        Route::post('/plateforms/{plateform}/token', [AdminPlateformController::class, 'regenerateToken'])->name('plateforms.token');
        Route::get('/plateforms/{plateform}/transactions', [AdminTransactionController::class, 'index'])->name('plateforms.transactions');
        Route::get('/plateforms/{plateform}/transactions/export', [AdminTransactionController::class, 'export'])->name('plateforms.transactions.export');
        Route::get('/transactions', [AdminTransactionController::class, 'index'])->name('transactions.index');
        Route::get('/transactions/{reference}', [AdminTransactionController::class, 'show'])->name('transactions.show');
        Route::post('/transactions/{reference}/refresh', [AdminTransactionController::class, 'refresh'])->name('transactions.refresh');
    });
});
