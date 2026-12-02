<?php

namespace App\Jobs;

use App\Models\OrderItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RemovePackageFromCartJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(private ?int $packageId = null)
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
        if (is_null($this->packageId))
            return;
        $orderItems = OrderItem::query()
            ->where("verified", false)
            ->whereNull("order_id")
            ->whereNotNull("package_id")
            ->where("package_id", $this->packageId)
            ->get();
        if ($orderItems->isNotEmpty())
            $orderItems->each(function ($orderItem) {
                if ($orderItem->services()->exists())
                    $orderItem->services()->delete();
                $orderItem->delete();
            });
    }
}
