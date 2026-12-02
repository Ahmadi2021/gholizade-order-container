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
        Schema::create('transmission_provience_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transmission_id');
            $table->unsignedBigInteger('provience_id');
            $table->unsignedBigInteger('price');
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
        Schema::dropIfExists('transmission_provience_prices');
    }
};
