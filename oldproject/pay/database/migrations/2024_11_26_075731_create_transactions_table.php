<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTransactionsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->nullable()->default(null);
            $table->string('checked_reference')->nullable()->default(null);
            $table->string('service');
            $table->string('origin');
            $table->string('type');
            $table->string('status');
            $table->string('phone_number');
            $table->string('callback_url')->nullable()->default(null);
            $table->string('amount')->nullable()->default(null);
            $table->longText('request');
            $table->longText('response')->nullable()->default(null);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('transactions');
    }
}
