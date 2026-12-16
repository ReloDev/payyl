<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fedapay_customers', function (Blueprint $table) {
            $table->id();
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->string('number');
            $table->string('country');
            $table->timestamps();
            $table->integer('feda_id')->nullable()->default(null);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fedapay_customers');
    }
};
