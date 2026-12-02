<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\OrderItem;
use App\Traits\SendNotificationTrait;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EnrollUserBusinessWheelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, SendNotificationTrait;

    private Response $response;
    private array $data = [];

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(private int $itemId, private int $userId, private OrderItem $orderItem, private ?int $operator = null)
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
        $this->getBusinessWheelInfo();
        if (!empty($this->data))
            $this->createUserBusinessWheelProfile();
    }

    private function getBusinessWheelInfo()
    {
        $data = ["id" => $this->itemId];
        $this->response = Http::acceptJson()
            ->baseUrl(config("services.ContentContainer.domain"))
            ->get(url: "/Admin/business/wheel/detail", query: http_build_query($data));
        if (!$this->response->successful())
            Log::error("get-business-wheel-info:" . PHP_EOL, $this->response->json());
        else {
            $this->prepareDataRequest($this->response->object()->data);
        }
    }

    private function createUserBusinessWheelProfile()
    {
        $this->response = Http::acceptJson()
            ->baseUrl(config("services.UserContainer.domain"))
            ->post(url: "/Admin/operator/business/wheel/profile/create", data: $this->data);
        if (!$this->response->successful()) {
            Log::error("create-business-wheel-profile:" . PHP_EOL, $this->response->json());
            if (!is_null($this->operator))
                $this->storeNotification(user: $this->userId, operator: $this->operator);
            else {
                $this->notifyUser(user: $this->userId, title: Order::FAILED_ENROLL_PRODUCT_MESSAGE);
                dispatch(new ReturnToMoneyBagJob(userId: $this->userId, amount: $this->orderItem->order?->total_price, orderItem: $this->orderItem));
            }
            FailedTransactionJob::dispatch(orderItem: $this->orderItem);
        }
    }

    private function prepareDataRequest(mixed $data)
    {
        $this->data["business_wheel_id"] = $data->business_wheel->id;
        $this->data["user_id"] = $this->userId;
        foreach ($data->business_wheel->sections as $key => $section) {
            $this->data["sections"][$key]["id"] = $section->id;
        }
    }

    public function makeProfile(): array|int
    {
        $this->getBusinessWheelInfo();
        if (!empty($this->data)) {
            $this->response = Http::acceptJson()
                ->baseUrl(config("services.UserContainer.domain"))
                ->post(url: "/Admin/operator/business/wheel/profile/create", data: $this->data);
            if (!$this->response->successful()) {
                Log::error("user-container:" . $this->response->status());
                return [];
            } else
                return $this->response->json()["data"];
        }
        return [];
    }
}
