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

class LoggingCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private int $userID;
    private int $postID;
    private string $postType;
    private string $eventType;
    private bool $eventValue;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(int $userID, int $postID, string $postType, string $eventType, bool $eventValue)
    {
        $this->userID = $userID;
        $this->postID = $postID;
        $this->postType = $postType;
        $this->eventType = $eventType;
        $this->eventValue = $eventValue;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $data = [
            "item_id" => $this->postID,
            "item_type" => $this->postType,
            "event_type" => $this->eventType,
            "event_value" => $this->eventValue,
            "user_id" => $this->userID,
        ];

        $url = match ($this->eventValue) {
            true => "/customers/add",
            false => "/customers/remove",
            default => ""
        };

        $response = Http::acceptJson()
            ->baseUrl(config("services.CrmContainer.domain"))
            ->post(url: $url, data: $data);
        if (!$response->successful())
            Log::error("crm-" . $url . ":", $response->json());
    }
}
