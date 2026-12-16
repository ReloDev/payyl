<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFedaFieldsToTransactionsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('transactions', function (Blueprint $table) {

            $table->string('feda_currency_json')->after('checked_reference')
            ->nullable()
            ->default(null);

            $table->string('feda_payment_mode')->after('checked_reference')
            ->nullable()
            ->default(null);

            $table->integer('feda_initial_transaction_id')->after('checked_reference')
            ->nullable()
            ->default(null);

        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn('feda_currency_json');
            $table->dropColumn('feda_payment_mode');
            $table->dropColumn('feda_initial_transaction_id');
        });
    }
}
