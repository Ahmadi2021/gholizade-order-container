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
        Schema::table('transactions', function (Blueprint $table) {
            if (!Schema::hasColumns("transactions", ["is_verified", "deleted_at"])) {
                $table->boolean("is_verified")->default(true)->after("is_success");
                $table->softDeletes();
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('transactions', function (Blueprint $table) {
            if (Schema::hasColumns("transactions", ["is_verified", "deleted_at"])) {
                $table->dropColumn("is_verified");
                $table->dropSoftDeletes();
            }
        });
    }
};
