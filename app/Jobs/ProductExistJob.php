<?php

namespace App\Jobs;

use App\Models\OrderItem;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ProductExistJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private int $itemID;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($itemID)
    {
        $this->itemID = (int)$itemID;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        try {
            OrderItem::query()->notVerified()->whereItemID($this->itemID)->delete();
        } catch (Exception $exception) {
            Log::error(serialize([
                "code" => $exception->getCode(),
                "line" => $exception->getLine(),
                "message" => $exception->getMessage()
            ]));
        }
    }

}
