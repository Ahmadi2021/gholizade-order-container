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
        Schema::create('transmissions', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->boolean('take_address');
            $table->string('picture', 1024);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price')->default(0);
            $table->enum('pricing_type',['constant','by_location'])->default('constant');
            $table->unsignedBigInteger('free_for_minimum_price');
            $table->boolean('for_tehran');
            $table->boolean('for_other_cities');
            $table->enum('status', ['active', 'inactive']);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('transmissions');
    }
};
