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
        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->string("title");
            $table->string("code")->unique();
            $table->boolean("is_percentage")->default(true);
            $table->string("value");
            $table->dateTime("expired_at")->nullable();
            $table->unsignedInteger("usable_count")->default(1)->nullable();
            $table->unsignedInteger("usage")->default(0);
            $table->boolean("first_order")->default(false);
            $table->unsignedBigInteger("min_order_price")->nullable();
            $table->unsignedBigInteger("max_discount_price")->nullable();
            $table->boolean("is_user_specific")->default(false);
            $table->boolean("is_product_specific")->default(false);
            $table->softDeletes();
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
        Schema::dropIfExists('discounts');
    }
};
