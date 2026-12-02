<?php

namespace App\Observers;

use App\Jobs\UpdateUserTransactionsJob;
use App\Models\Transaction;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TransactionObserver
{
    /**
     * Handle the Transaction "created" event.
     *
     * @param Transaction $transaction
     * @return void
     */
    public function created(Transaction $transaction): void
    {
        if ($transaction->completedIncreaseType())
            $this->updateUserTransactions($transaction);
    }

    /**
     * Handle the Transaction "updated" event.
     *
     * @param Transaction $transaction
     * @return void
     */
    public function updated(Transaction $transaction): void
    {
        if ($transaction->completedIncreaseType())
            $this->updateUserTransactions($transaction);
    }

    /**
     * Handle the Transaction "deleted" event.
     *
     * @param Transaction $transaction
     * @return void
     */
    public function deleted(Transaction $transaction): void
    {
        if ($transaction->completedIncreaseType())
            $this->updateUserTransactions($transaction, operator: "sub");
    }

    /**
     * Handle the Transaction "restored" event.
     *
     * @param Transaction $transaction
     * @return void
     */
    public function restored(Transaction $transaction): void
    {
        if ($transaction->completedIncreaseType())
            $this->updateUserTransactions($transaction);
    }

    /**
     * Handle the Transaction "force deleted" event.
     *
     * @param Transaction $transaction
     * @return void
     */
    public function forceDeleted(Transaction $transaction)
    {
        //
    }

    private function updateUserTransactions(Transaction $transaction, string $operator = "add"): void
    {
        $totalPrice = ($operator === "add")
            ? $transaction->total_price
            : -($transaction->total_price);
        $data = [
            "properties" => [
                "user_transactions" => $totalPrice
            ]
        ];
        dispatch(job: new UpdateUserTransactionsJob(userId: $transaction->user_id, data: $data));
    }
}
