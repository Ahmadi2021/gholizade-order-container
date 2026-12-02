<?php

namespace App\Jobs;

use App\Models\OrderItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class FailedTransactionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(private ?OrderItem $orderItem = null)
    {
        //
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        if (is_null($this->orderItem))
            return;

        if ($this->orderItem->order()->exists()) {
            $order = $this->orderItem->order;
            if ($order->verified)
                return;
            if ($order->transaction()->exists()) {
                $transaction = $order->transaction;
                $transaction->is_success = false;
                $transaction->save();
            }
            $order->delete();
        }
        if ($this->orderItem->verified)
            return;
        $this->orderItem->delete();
    }
}
