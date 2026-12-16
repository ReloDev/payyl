<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware(['auth.bearer_token'])->group(function () {

    Route::post('/account_balance', 'App\Http\Controllers\TransactionController@account_balance')->name('account_balance');
    Route::post('/payment_status', 'App\Http\Controllers\TransactionController@payment_status')->name('payment_status');

    Route::post('/request_payment', 'App\Http\Controllers\TransactionController@request_payment')->name('request_payment');

    Route::post('/store_transaction_only', 'App\Http\Controllers\TransactionController@store_transaction_only')->name('store_transaction_only');

Route::post('/store_transaction_only_whmcs', 'App\Http\Controllers\TransactionController@store_transaction_only_whmcs')->name('store_transaction_only_whmcs');


});

Route::post('/create_acess_token', 'App\Http\Controllers\Auth\AccessTokenController@create')->name('access_token.create');

