<?php

namespace App\Jobs;

use App\Models\OrderItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CheckReleasedCartsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private OrderItem $orderItem;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(OrderItem $orderItem)
    {
        $this->orderItem = $orderItem;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        if ($this->orderItem and $this->orderItem->verified == 0) {
            $this->addToCampaign();
        }
    }

    public function addToCampaign()
    {
        $data = [
            "item_id" => $this->orderItem->item_id,
            "item_type" => $this->orderItem->item_type,
            "event_type" => "cart",
            "event_value" => true,
            "user_id" => $this->orderItem->user_id,
        ];

        $url = "/customers/add";
        $response = Http::acceptJson()
            ->baseUrl(config("services.CrmContainer.domain"))
            ->post(url: $url, data: $data);
        if (!$response->successful())
            Log::error($response->json());
    }
}
