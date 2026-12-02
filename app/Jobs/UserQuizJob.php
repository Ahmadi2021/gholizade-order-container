<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\OrderItem;
use App\Traits\SendNotificationTrait;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class UserQuizJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, SendNotificationTrait;

    private int $userID;
    private int $quizID;
    private int $itemID;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userID, $itemID, private OrderItem $orderItem, private ?int $operator = null)
    {
        $this->userID = $userID;
        $this->itemID = $itemID;
    }

    /**
     * Execute the job.
     *
     * @return void
     * @throws RequestException
     */
    public function handle(): void
    {
        if ($this->getQuizID())
            $this->postUserQuiz();
    }

    /**
     * Store user-id and quiz-id in user_quizzes table on user container
     * @return void
     * @throws RequestException
     */
    private function postUserQuiz(): void
    {
        $data = ["user_id" => $this->userID, "quiz_id" => $this->quizID];
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/quizzes/", data: $data)->throw();
        if (!$response->successful()) {
            {
                Log::error("create-user-quiz-profile:" . PHP_EOL, $response->json());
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

    /**
     * Get quiz-id by post-id from content container
     * @return bool
     * @throws RequestException
     */
    private function getQuizID(): bool
    {
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()->get(url: $baseUrl . "/Admin/quizzes/$this->itemID/id")->throw();
        if (!$response->successful()) {
            Log::error("get-quiz-id:" . PHP_EOL, $response->json());
            if (!is_null($this->operator))
                $this->storeNotification(user: $this->userID, operator: $this->operator);
            else {
                $this->notifyUser(user: $this->userID, title: Order::FAILED_ENROLL_PRODUCT_MESSAGE);
                dispatch(new ReturnToMoneyBagJob(userId: $this->userID, amount: $this->orderItem->order?->total_price, orderItem: $this->orderItem));
            }
            FailedTransactionJob::dispatch(orderItem: $this->orderItem);
            return false;
        } else {
            $this->quizID = $response->json()["quiz_id"];
            return true;
        }
    }
}
