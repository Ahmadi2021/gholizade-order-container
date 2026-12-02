<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('banks', function (Blueprint $table) {
            if (Schema::hasColumn("banks", "name"))
                DB::statement(query: "ALTER TABLE banks CHANGE name name ENUM('MONEY BAG', 'IRANKISH', 'SADERAT', 'ZARINPAL', 'PARSIAN', 'PASARGAD', 'SAMAN', 'SAMAN MOBILE', 'ASAN PARDAKHT', 'PAY.IR', 'MELLI', 'MELLAT', 'JAHAN PAY', 'PAYLINE', 'PAYPAL','CASH')");
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('banks', function (Blueprint $table) {
            if (Schema::hasColumn("banks", "name"))
                DB::statement(query: "ALTER TABLE banks CHANGE name name ENUM('MONEY BAG', 'IRANKISH', 'SADERAT', 'ZARINPAL', 'PARSIAN', 'PASARGAD', 'SAMAN', 'SAMAN MOBILE', 'ASAN PARDAKHT', 'PAY.IR', 'MELLI', 'MELLAT', 'JAHAN PAY', 'PAYLINE', 'PAYPAL')");
        });
    }
};
