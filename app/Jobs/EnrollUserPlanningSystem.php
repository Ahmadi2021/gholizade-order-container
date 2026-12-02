<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemService;
use App\Traits\SendNotificationTrait;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EnrollUserPlanningSystem implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, SendNotificationTrait;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(
        private int        $itemId,
        private int        $packageId,
        private int        $userId,
        private OrderItem  $orderItem,
        private Collection $services,
        private ?int       $operator = null
    )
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
        if (isset($this->itemId, $this->userId)) {
            $data = [
                "user_id" => $this->userId,
                "plan_id" => $this->itemId,
                "package_id" => $this->packageId,
                "service_item_ids" => $this->getServices(),
            ];
            $response = Http::acceptJson()
                ->baseUrl(config("services.UserContainer.domainV2"))
                ->post(url: "/admin/profile/planning/system", data: $data);
            if (!$response->successful()) {
                Log::error("store-user-profile-planning-system:", $response->json());
                if (!is_null($this->operator))
                    $this->storeNotification(user: $this->userId, operator: $this->operator);
                else {
                    $this->notifyUser(user: $this->userId, title: Order::FAILED_ENROLL_PRODUCT_MESSAGE);
                    dispatch(new ReturnToMoneyBagJob(userId: $this->userId, amount: $this->orderItem->order?->total_price, orderItem: $this->orderItem));
                }
                ReturnToStockJob::dispatch(packageId: $this->packageId, qty: 1);
                FailedTransactionJob::dispatch(orderItem: $this->orderItem);
            }
        }
    }

    private function getServices(): array
    {
        return ($this->services->isNotEmpty())
            ? $this->services->pluck("service_item_id")->toArray()
            : [];
    }
}
