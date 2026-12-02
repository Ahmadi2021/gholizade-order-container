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

class UserChecklistJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, SendNotificationTrait;

    private int $userID;
    private int $checklistID;
    private array $taskIds = [];
    private int $itemID;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(int $userID, int $itemID, private OrderItem $orderItem, private ?int $operator = null)
    {
        $this->userID = $userID;
        $this->itemID = $itemID;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        if ($this->getChecklistWithTaskIds())
            $this->StoreUserChecklist();
    }

    /**
     * Get checklist info from content container
     * @return bool
     */
    private function getChecklistWithTaskIds(): bool
    {
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()->get(url: $baseUrl . "/Admin/checklist/$this->itemID/with/tasks/ids");
        if (!$response->successful()) {
            Log::error($baseUrl . "/Admin/checklist/$this->itemID/with/tasks/ids");
            Log::error("get-checklist-info:" . PHP_EOL, $response->json());
            if (!is_null($this->operator))
                $this->storeNotification(user: $this->userID, operator: $this->operator);
            else {
                $this->notifyUser(user: $this->userID, title: Order::FAILED_ENROLL_PRODUCT_MESSAGE);
                dispatch(new ReturnToMoneyBagJob(userId: $this->userID, amount: $this->orderItem->order?->total_price, orderItem: $this->orderItem));
            }
            FailedTransactionJob::dispatch(orderItem: $this->orderItem);
            return false;
        } else {
            Log::info($response);
            $this->checklistID = $response["data"]["checklist_id"];
            foreach ($response["data"]["tasks"] as $task) {
                $this->taskIds[] = $task["id"];
            }
            return true;
        }
    }

    /**
     * Store the checklist info that bought by user
     * in user container
     * @return void
     */
    private function StoreUserChecklist(): void
    {
        $data = [
            "checklist_id" => $this->checklistID,
            "user_id" => $this->userID,
            "tasks" => $this->taskIds,
        ];
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/checklists", data: $data);
        if (!$response->successful()) {
            Log::error("create-user-checklist:" . PHP_EOL, $response->json());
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
