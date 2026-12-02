<?php

namespace App\Traits;

use App\Jobs\FailedTransactionJob;
use App\Jobs\ReturnToMoneyBagJob;
use App\Jobs\ReturnToStockJob;
use App\Models\Discount;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

trait ProfileTrait
{
    use SendNotificationTrait;

    private OrderItem $orderItem;
    private Response $response;
    private string $baseUrl = "", $url = "";

    public function setOrderItem(OrderItem $orderItem): void
    {
        $this->orderItem = $orderItem;
    }

    public function makeUserProfile(OrderItem $orderItem, array $data = []): mixed
    {
        $this->setOrderItem(orderItem: $orderItem);
        $this->setUrl();
        $this->setBaseUrl();
        if (empty($this->url) or empty($this->baseUrl))
            return 0;

        $this->response = Http::acceptJson()
            ->baseUrl(config($this->baseUrl))
            ->post(url: $this->url, data: $data);

        if (!$this->response->successful()) {
            Log::error("store-user-profile-" . $this->orderItem->item_type . ":", $this->response->json());
            $this->notifyUser(user: $this->orderItem->user_id, title: Order::FAILED_ENROLL_PRODUCT_MESSAGE);
            dispatch(new ReturnToMoneyBagJob(userId: $this->orderItem->user_id, amount: $this->orderItem->order->total_price, orderItem: $this->orderItem));
            if ($this->orderItem->order->discountObject()->exists())
                $this->orderItem->order->discountObject->changeUsage(qty: +1);
            ReturnToStockJob::dispatch(packageId: $this->orderItem->package_id, qty: $this->orderItem->qty);
            FailedTransactionJob::dispatch(orderItem: $this->orderItem);
            return 0;
        }
        return $this->response->json()["data"];
    }

    private function setUrl(): void
    {
        $this->url = match ($this->orderItem->item_type) {
            $this->orderItem::PLANNING_SYSTEM => "/admin/profile/planning/system",

            default => ""
        };
    }

    private function setBaseUrl(): void
    {
        $this->baseUrl = match ($this->orderItem->item_type) {
            $this->orderItem::PLANNING_SYSTEM => "services.UserContainer.domainV2",
            default => "services.UserContainer.domain"
        };
    }
}
