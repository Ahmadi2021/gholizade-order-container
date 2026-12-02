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

class UserCompetitionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, SendNotificationTrait;

    private ?string $socialAccount = null;
    private int $userID;
    private int $itemID;
    private int $competitionID;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(int $userID, int $itemID, private OrderItem $orderItem, ?string $socialAccount = null, private ?int $operator = null)
    {
        $this->socialAccount = $socialAccount;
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
        if ($this->getCompetitionID())
            $this->postUserCompetition();
    }

    private function getCompetitionID(): bool
    {
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()->get(url: $baseUrl . "/Admin/competitions/$this->itemID/id");
        if (!$response->successful()) {
            Log::error("get-competition-id:" . PHP_EOL, $response->json());
            if (!is_null($this->operator))
                $this->storeNotification(user: $this->userID, operator: $this->operator);
            else {
                $this->notifyUser(user: $this->userID, title: Order::FAILED_ENROLL_PRODUCT_MESSAGE);
                dispatch(new ReturnToMoneyBagJob(userId: $this->userID, amount: $this->orderItem->order?->total_price, orderItem: $this->orderItem));
            }
            FailedTransactionJob::dispatch(orderItem: $this->orderItem);
            return false;
        } else {
            $this->competitionID = $response->json()["competition_id"];
            return true;
        }
    }

    private function postUserCompetition()
    {
        $data = [
            "user_id" => $this->userID,
            "competition_id" => $this->competitionID,
            "social_account" => $this->socialAccount,
        ];
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/competitions/", data: $data);
        if (!$response->successful()) {
            Log::error("store-user-competition:" . PHP_EOL, $response->json());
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
