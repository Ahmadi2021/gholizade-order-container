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

class UpdateUserTransactionsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(private int $userId, private array $data)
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
        $response = Http::acceptJson()
            ->baseUrl(config("services.UserContainer.domainV2"))
            ->patch(
                url: "/profile/" . $this->userId . "/attribute",
                data: $this->data);
        if (!$response->successful()) {
            Log::error("update-user-transactions-request:" . PHP_EOL .
                "user-id:" . $this->userId . PHP_EOL .
                "data:", $this->data);
            Log::error("update-user-transactions-response:" . PHP_EOL, $response->json());
        }
    }
}
