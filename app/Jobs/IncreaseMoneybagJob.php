<?php

namespace App\Jobs;

use App\Models\Transaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class IncreaseMoneybagJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private $user_id;
    private $ref_id;
    private $amount;
    private $status;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($user_id, $amount, $status, $ref_id = null)
    {
        $this->amount = $amount / 10;
        $this->user_id = $user_id;
        $this->status = $status;
        $this->ref_id = $ref_id;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $this->storeTransactionLog();
        if ($this->status == 'success')
            $this->increaseMoneyBagRequest();
    }

    public function storeTransactionLog()
    {
        $transaction = new Transaction();
        $transaction->user_id = $this->user_id;
        $transaction->price = $this->amount;
        $transaction->concern = "moneybag";
        $transaction->description = "شارژ کیف پول از طریق درگاه";
        $transaction->transaction_id = $this->ref_id;
        $transaction->type = "increase";
        $transaction->is_success = $this->status == 'success';
        $transaction->by_user = $this->user_id;
        $transaction->save();
    }

    private function increaseMoneyBagRequest()
    {
        $request = Http::baseUrl(config('services.UserContainer.domain'))
            ->acceptJson()
            ->post('moneybag/deposit', [
                'user_id' => $this->user_id,
                'value' => $this->amount
            ]);
        Log::info($request->json());
    }
}
