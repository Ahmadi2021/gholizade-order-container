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

class EnrollUserBusinessPlanJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, SendNotificationTrait;

    private int $userID;
    private int $itemID;
    private int|null $operator;
    private int $businessPlanID;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(int $itemID, int $userID, private OrderItem $orderItem, ?int $operator = null)
    {
        $this->itemID = $itemID;
        $this->userID = $userID;
        $this->operator = $operator;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        if ($this->getBusinessPlanID())
            $this->storeUserBusinessPlan();
    }

    /**
     * Storing user's business-plan in user container
     * @return void
     */
    private function storeUserBusinessPlan(): void
    {
        $data = ["user_id" => $this->userID, "business_plan_id" => $this->businessPlanID];
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/Admin/operator/create/user/business/plan/profile", data: $data);
        if (!$response->successful()) {
            Log::error("create-user's business-plan profile:" . PHP_EOL, $response->json());
            if (!is_null($this->operator))
                $this->storeNotification(user: $this->userID, operator: $this->operator);
            else {
                $this->notifyUser(user: $this->userID, title: Order::FAILED_ENROLL_PRODUCT_MESSAGE);
                dispatch(new ReturnToMoneyBagJob(userId: $this->userID, amount: $this->orderItem->order?->total_price, orderItem: $this->orderItem));
            }
            FailedTransactionJob::dispatch(orderItem: $this->orderItem);
        }

    }

    /**
     * Get business-plan-id by post-id(item-id)
     * @return bool
     */
    private function getBusinessPlanID(): bool
    {
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()->get(url: $baseUrl . "/Admin/business/plans/" . $this->itemID . "/id");
        if (!$response->successful()) {
            Log::error("get-business-plan-id:" . PHP_EOL, $response->json());
            if (!is_null($this->operator))
                $this->storeNotification(user: $this->userID, operator: $this->operator);
            else {
                $this->notifyUser(user: $this->userID, title: Order::FAILED_ENROLL_PRODUCT_MESSAGE);
                dispatch(new ReturnToMoneyBagJob(userId: $this->userID, amount: $this->orderItem->order?->total_price, orderItem: $this->orderItem));
            }
            FailedTransactionJob::dispatch(orderItem: $this->orderItem);
            return false;
        }
        $this->businessPlanID = $response->json()["data"];
        return true;
    }
}
