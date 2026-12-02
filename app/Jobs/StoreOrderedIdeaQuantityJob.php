<?php

namespace App\Jobs;

use App\Models\OrderItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class StoreOrderedIdeaQuantityJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private int $itemID;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(int $itemID)
    {
        $this->itemID = $itemID;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        OrderItem::incrementOrderedQuantity($this->itemID);
    }
}
