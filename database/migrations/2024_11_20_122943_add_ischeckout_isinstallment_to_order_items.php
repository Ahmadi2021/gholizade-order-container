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
        Schema::table('order_items', function (Blueprint $table) {
            $table->boolean('is_checkout')->default(1)->after('verified');
            $table->boolean('is_installment')->default(0)->after('is_checkout');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('order_items', function (Blueprint $table) {
            if(Schema::hasColumn('order_items','is_checkout')){
                $table->dropColumn('is_checkout');
            }
            if(Schema::hasColumn('order_items','is_installment')){
                $table->dropColumn('is_installment');
            }
        });
    }
};
