<?php

namespace App\Jobs;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RemoveCampaignerJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    private int $userId;

    public function __construct(int $userId)
    {
        $this->userId = $userId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $campaignId = Order::UNSUCCESSFUL_ORDER_CAMPAIGN_ID;//$this->findCampaignerId();
        $data = [
            'user_id' => $this->userId,
            'campaign_id' => $campaignId
        ];

        $response = Http::acceptJson()
            ->baseUrl(config('services.CrmContainer.domain'))
            ->post('/customers/remove', $data);

        if (!$response->successful())
            Log::error('remove_campaigner_after_payment:', $response->json());
    }

    private function findCampaignerId()
    {
        $response = Http::acceptJson()
            ->baseUrl(config('services.MainContainer.domain'))
            ->get('/Admin/getSpecificOption?', http_build_query([
                'option_name' => 'failed_order_campaign_id'
            ]));
        if (!$response->successful())
            Log::error("Find Campaign Id:", $response->json());
        return $response->json()['data'];
    }
}
