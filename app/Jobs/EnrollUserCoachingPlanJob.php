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

class EnrollUserCoachingPlanJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, SendNotificationTrait;

    private int $userID;
    private int $itemID;
    private int $categoryId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(int $itemID, int $userID, int $categoryId, private OrderItem $orderItem, private ?int $operator = null)
    {
        $this->userID = $userID;
        $this->itemID = $itemID;
        $this->categoryId = $categoryId;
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
            "coaching_plan_id" => $this->itemID,
            "category_id" => $this->categoryId,
        ];
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/Admin/operator/create/coaching/profile", data: $data);
        if (!$response->successful()) {
            Log::error("make-coaching-profile:" . PHP_EOL, $response->json());
            if (!is_null($this->operator))
                $this->storeNotification(user: $this->userID, operator: $this->operator);
            else {
                $this->notifyUser(user: $this->userID, title: Order::FAILED_ENROLL_PRODUCT_MESSAGE);
                dispatch(new ReturnToMoneyBagJob(userId: $this->userID, amount: $this->orderItem->order?->total_price, orderItem: $this->orderItem));
            }
            FailedTransactionJob::dispatch(orderItem: $this->orderItem);
        }
    }
}
