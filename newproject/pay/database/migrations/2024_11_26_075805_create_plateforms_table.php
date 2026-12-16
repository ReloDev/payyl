<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plateforms', function (Blueprint $table) {
            $table->id();
            $table->string('origin', 150)->unique();
            $table->string('name');
            $table->string('api_token', 80)->unique()->nullable()->default(null);
            $table->dateTime('token_created_at')->nullable()->default(null);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plateforms');
    }
};
