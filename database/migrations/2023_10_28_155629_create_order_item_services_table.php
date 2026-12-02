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
        Schema::create('order_item_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger("order_item_id");
            $table->string("service_type");
            $table->unsignedBigInteger("service_item_id");
            $table->unsignedBigInteger("price");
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
        Schema::dropIfExists('order_item_services');
    }
};
