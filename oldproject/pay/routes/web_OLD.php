<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return redirect('https://youpilab.com');
});

Route::post('/init_payment', 'App\Http\Controllers\TransactionController@init_payment')->name('init_payment');
Route::get('/make_payment/{reference}/{phone_number?}/{mode?}/{country?}', 'App\Http\Controllers\TransactionController@make_payment')->name('make_payment');
Route::get('/quit/{reference}', 'App\Http\Controllers\TransactionController@quit')->name('quit');


Route::get('/entry_point/{reference}', 'App\Http\Controllers\TransactionController@entry_point')->name('entry_point');
Route::post('/start_payment', 'App\Http\Controllers\TransactionController@start_payment')->name('start_payment');


Route::get('/payment_status_json/{reference}', 'App\Http\Controllers\TransactionController@payment_status_json')->name('payment_status_json');


Route::get('/test', 'App\Http\Controllers\TransactionController@test')->name('test');

Route::get('/default_callback/{status}', function ($status) {
    return view('payment_status',compact('status'));
})->name('default_callback');



