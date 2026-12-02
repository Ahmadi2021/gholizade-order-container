<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->enum('name', ['MONEY BAG', 'IRANKISH', 'SADERAT', 'ZARINPAL', 'PARSIAN', 'PASARGAD', 'SAMAN', 'SAMAN MOBILE', 'ASAN PARDAKHT', 'PAY.IR', 'MELLI', 'MELLAT', 'JAHAN PAY', 'PAYLINE', 'PAYPAL']);
            $table->string('fa_title');
            $table->json('config')->nullable();
            $table->string('logo');
            $table->enum('status', ['active', 'inactive']);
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
        Schema::dropIfExists('banks');
    }
};
