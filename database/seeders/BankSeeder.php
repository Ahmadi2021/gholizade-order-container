<?php

namespace Database\Seeders;

use App\Models\Bank;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class BankSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $bank = new Bank();
        $bank->name = Bank::CASH_NAME;
        $bank->fa_title = "پرداخت خاص";
        $bank->config = null;
        $bank->logo = "";
        $bank->need_verification = true;
        $bank->status = Bank::INACTIVE_STATUS;
        $bank->save();
    }
}
