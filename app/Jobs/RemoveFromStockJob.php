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

class RemoveFromStockJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private int $itemID;
    private int $quantity;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(int $itemID, int $quantity = 1)
    {
        $this->itemID = $itemID;
        $this->quantity = $quantity;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $product["package_id"] = $this->itemID;
        $product["qty"] = $this->quantity;
        $data[] = $product;
        $response = Http::acceptJson()
            ->baseUrl(config("services.ContentContainer.domain"))
            ->post(url: "/decrease/qty", data: ["packages" => $data]);
        if (!$response->successful())
            Log::error("decrease-stock-qty:" . PHP_EOL, $response->json());
    }
}
