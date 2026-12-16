<?php

use App\Http\Controllers\Auth\AccessTokenController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth.bearer_token'])->group(function () {
    Route::post('/account_balance', [TransactionController::class, 'account_balance'])
        ->name('account_balance');
    Route::post('/payment_status', [TransactionController::class, 'payment_status'])
        ->name('payment_status');
    Route::post('/request_payment', [TransactionController::class, 'request_payment'])
        ->name('request_payment');
    Route::post('/store_transaction_only', [TransactionController::class, 'store_transaction_only'])
        ->name('store_transaction_only');
    Route::post('/store_transaction_only_whmcs', [TransactionController::class, 'store_transaction_only_whmcs'])
        ->name('store_transaction_only_whmcs');
});

Route::post('/create_acess_token', [AccessTokenController::class, 'create'])
    ->name('access_token.create');
