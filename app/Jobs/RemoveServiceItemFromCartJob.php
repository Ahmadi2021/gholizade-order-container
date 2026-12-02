<?php

namespace App\Jobs;

use App\Models\OrderItem;
use App\Models\OrderItemService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RemoveServiceItemFromCartJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(private int $itemId, private array $serviceItems)
    {
        //
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        foreach ($this->serviceItems as $serviceItemId) {
            $serviceItems = OrderItemService::query()
                ->where("service_item_id", $serviceItemId)
                ->withWhereHas('orderItem', fn($query) => $query
                    ->where("item_id", $this->itemId)
                    ->whereNull("order_id")
                    ->where("verified", false))
                ->get();
            if ($serviceItems->isNotEmpty())
                $serviceItems->each(function ($serviceItem) {
                    $serviceItem->orderItem()->delete();
                    $serviceItem->delete();
                });
        }
    }
}
