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

class ReturnToMoneyBagJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(private ?int $userId = 0, private ?int $amount = 0, private ?OrderItem $orderItem = null)
    {
        Log::info(
            "return-to-moneybag:" . PHP_EOL .
            "user-id:" . $this->userId . PHP_EOL .
            "amount:" . $this->amount . PHP_EOL .
            "order-item:", $this->orderItem?->toArray());
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        if (empty($this->amount) or empty($this->userId))
            return;
        $response = Http::acceptJson()
            ->baseUrl(config("services.UserContainer.domain"))
            ->post(
                url: "/moneybag/deposit",
                data: [
                    "user_id" => $this->userId,
                    "value" => $this->amount,
                ]);
        if (!$response->successful()) {
            Log::error("moneybag-deposit:", $response->json());
        }
    }
}
