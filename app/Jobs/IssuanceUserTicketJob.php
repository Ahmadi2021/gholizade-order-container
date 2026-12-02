<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\OrderItem;
use App\Traits\SendNotificationTrait;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class IssuanceUserTicketJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, SendNotificationTrait;

    private OrderItem $orderItem;
    private int $itemID;
    private int $packageID;
    private int $userID;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(int $userID, int $itemID, OrderItem $orderItem, int $packageId, private ?int $operator = null)
    {
        $this->userID = $userID;
        $this->itemID = $itemID;
        $this->packageID = $packageId;
        $this->orderItem = $orderItem;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $data = [
            "user_id" => $this->userID,
            "package_id" => $this->packageID,
            "item_id" => $this->itemID,
            "order_item_id" => $this->orderItem->id,
        ];
        $response = Http::acceptJson()
            ->baseUrl(config("services.UserContainer.domain"))
            ->post(url: "/Admin/operator/tickets", data: $data);
        if (!$response->successful()) {
            Log::error("store-user-tickets:" . PHP_EOL, $response->json());
            if (!is_null($this->operator))
                $this->storeNotification(user: $this->userID, operator: $this->operator);
            else {
                $this->notifyUser(user: $this->userID, title: Order::FAILED_ENROLL_PRODUCT_MESSAGE);
                dispatch(new ReturnToMoneyBagJob(userId: $this->userID, amount: $this->orderItem->order?->total_price, orderItem: $this->orderItem));
            }
            ReturnToStockJob::dispatch(packageId: $this->packageID, qty: 1);
            FailedTransactionJob::dispatch(orderItem: $this->orderItem);
        }

    }
}
