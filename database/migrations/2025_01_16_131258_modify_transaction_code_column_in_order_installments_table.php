<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('order_installments', function (Blueprint $table) {
            if(Schema::hasColumn('order_installments','transaction_code'))
                DB::statement(query:'ALTER TABLE order_installments CHANGE  transaction_code transaction_code VARCHAR(255) NULL');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('order_installments', function (Blueprint $table) {
            if(Schema::hasColumn('order_installments','transaction_code'))
                DB::statement(query:'ALTER TABLE order_installments CHANGE  transaction_code transaction_code VARCHAR(255) NOT NULL ');
        });
    }
};
