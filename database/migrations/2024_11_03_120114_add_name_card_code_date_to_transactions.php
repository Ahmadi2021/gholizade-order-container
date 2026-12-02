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
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('real_name')->nullable()->after('by_user');
            $table->integer('last_four_digit_card_number')->nullable()->after('real_name');
            $table->integer('last_six_digit_tracking_code')->nullable()->after('last_four_digit_card_number');
            $table->string('deposit_date')->nullable()->after('last_six_digit_tracking_code');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('transactions')) {
            if (Schema::hasColumn('transactions', 'real_name') &&
                Schema::hasColumn('transactions', 'last_four_digit_card_number') &&
                Schema::hasColumn('transactions', 'last_six_digit_tracking_code') &&
                Schema::hasColumn('transactions', 'deposit_date')) {

                Schema::table('transactions', function (Blueprint $table) {
                     $table->dropColumn(['real_name','last_four_digit_card_number','last_six_digit_tracking_code','deposit_date']);
                });
            }
        }

    }
};
