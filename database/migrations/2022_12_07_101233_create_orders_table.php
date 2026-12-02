<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('transport_id')->nullable();
            $table->string('address')->nullable();
            $table->string('lng', 10)->nullable();
            $table->string('lat', 10)->nullable();
            $table->unsignedBigInteger('transport_price');
            $table->unsignedBigInteger('total_price');
            $table->unsignedBigInteger('order_state_id');
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('reagent')->nullable();
            $table->string('payment_method');
            $table->string('transaction_id')->nullable();
            $table->boolean('verified')->default(0);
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
        Schema::dropIfExists('orders');
    }
};
