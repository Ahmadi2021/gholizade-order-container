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

class ReduceMoneybagJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private $user_id;
    private $price;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($user_id, $price, private int $orderId)
    {
        $this->user_id = $user_id;
        $this->price = $price;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $response = Http::baseUrl(config('services.UserContainer.domain'))->acceptJson()->post('moneybag/withdraw', [
            'user_id' => $this->user_id,
            'value' => $this->price
        ]);
        if (!$response->successful())
            Log::error("reduce-from-moneybag:", $response->json());
        $this->storeTransactionLog($response->ok());
    }

    private function storeTransactionLog(bool $result)
    {
        $transaction = new Transaction();
        $transaction->user_id = $this->user_id;
        $transaction->description = "پرداخت سفارش " . $this->orderId . " از طریق کیف پول";
        $transaction->price = $this->price;
        $transaction->concern = $transaction::REDUCE_MONEYBAG;
        $transaction->is_success = $result;
        $transaction->is_verified = true;
        $transaction->transaction_id = null;
        $transaction->type = $transaction::DECREASE_TYPE;
        $transaction->by_user = $this->user_id;
        $transaction->save();
    }
}
