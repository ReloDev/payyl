<?php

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
