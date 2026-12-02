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

class ReturnToStockJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(private int $packageId, private int $qty = 1)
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
        $response = Http::acceptJson()
            ->baseUrl(config("services.ContentContainer.domain"))
            ->post(
                url: "/increase/qty",
                data: [
                    "packages" => [
                        [
                            "qty" => $this->qty,
                            "package_id" => $this->packageId
                        ],
                    ]
                ]);
        if (!$response->successful())
            Log::error("return-qty-to-stock:" . PHP_EOL, $response->json());

    }
}
