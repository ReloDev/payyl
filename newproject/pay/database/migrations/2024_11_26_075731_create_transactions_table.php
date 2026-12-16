<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->nullable()->default(null);
            $table->string('initial_reference')->nullable()->default(null);
            $table->integer('feda_initial_transaction_id')->nullable()->default(null);
            $table->string('feda_payment_mode')->nullable()->default(null);
            $table->string('feda_currency_json')->nullable()->default(null);
            $table->integer('feda_transaction_id')->nullable()->default(null);
            $table->integer('feda_customer_id')->nullable()->default(null);
            $table->string('service');
            $table->string('origin');
            $table->string('type');
            $table->string('status');
            $table->string('phone_number');
            $table->string('callback_url')->nullable()->default(null);
            $table->string('amount')->nullable()->default(null);
            $table->string('comment')->nullable()->default(null);
            $table->string('customer_email')->nullable()->default(null);
            $table->longText('request');
            $table->longText('response')->nullable()->default(null);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
