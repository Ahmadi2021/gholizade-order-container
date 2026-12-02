<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RemoveFromCampaignByOperatorJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private array $userIds = [];
    private int $itemID;
    private string $itemType;
    private int $campaignID = 0;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(array $userIds, int $itemID, string $itemType)
    {
        $this->userIds = $userIds;
        $this->itemID = $itemID;
        $this->itemType = $itemType;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $this->campaignID = $this->getCampaignID();
        if ($this->campaignID !== 0)
            $this->removeFromCampaign();
    }

    /**
     * Get the campaign-id
     * @return int
     */
    private function getCampaignID(): int
    {
        $data = [
            "item_id" => $this->itemID,
            "item_type" => $this->itemType,
        ];
        $response = Http::acceptJson()
            ->baseUrl(config("services.CrmContainer.domain"))
            ->post(url: "/operator/campaigns/find", data: $data);
        if (!$response->successful()) {
            Log::error("find-campaign:" . PHP_EOL, $response->json());
            return 0;
        }
        return $response->json()["id"];
    }

    /**
     * Add users to campaign
     * as customer
     * by operator
     * @return void
     */
    private function removeFromCampaign(): void
    {
        $data = [
            "user_ids" => $this->userIds,
            "id" => $this->campaignID,
        ];
        $response = Http::acceptJson()
            ->baseUrl(config("services.CrmContainer.domain"))
            ->post(url: "/operator/campaigns/remove/customers", data: $data);
        if (!$response->successful())
            Log::error("campaign-remove-customer:" . PHP_EOL, $response->json());
    }
}
