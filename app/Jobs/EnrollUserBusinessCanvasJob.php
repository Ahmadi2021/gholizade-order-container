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

class EnrollUserBusinessCanvasJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, SendNotificationTrait;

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
        $this->getBusinessCanvasInfo();
        if (!empty($this->data))
            $this->createUserBusinessCanvasProfile();
    }

    /**
     * Get business-canvas info from content-container
     * @return void
     */
    private function getBusinessCanvasInfo(): void
    {
        $response = Http::acceptJson()
            ->baseUrl(config("services.ContentContainer.domain"))
            ->post(url: "/Admin/business/canvas", data: ["id" => $this->itemId]);
        if (!$response->successful())
            Log::error("get-business-canvas-info:" . PHP_EOL, $response->json());
        else {
            $this->prepareDataRequest($response->object()->data);
        }
    }

    /**
     * Create user's profile related to business-canvas
     * in user-container
     * @return void
     */
    private function createUserBusinessCanvasProfile(): void
    {
        $response = Http::acceptJson()
            ->baseUrl(config("services.UserContainer.domain"))
            ->post(url: "/Admin/operator/business/canvas/profile/create", data: $this->data);
        if (!$response->successful()) {
            Log::error("create-business-canvas-profile:" . PHP_EOL, $response->json());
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
        $this->data["business_canvas_id"] = $data->business_canvas->id;
        $this->data["user_id"] = $this->userId;
        $this->data["business_canvas_title"] = "عنوان پروژه";
        foreach ($data->business_canvas->sections as $key => $section) {
            $this->data["sections"][$key]["title"] = $section->title;
            $this->data["sections"][$key]["id"] = $section->id;
        }
    }

    public function makeProfile(): array|int
    {
        $this->getBusinessCanvasInfo();
        if (!empty($this->data)) {
            $response = Http::acceptJson()
                ->baseUrl(config("services.UserContainer.domain"))
                ->post(url: "/Admin/operator/business/canvas/profile/create", data: $this->data);
            if (!$response->successful()) {
                Log::error($response->status());
                return [];
            } else
                return $response->json()["data"];
        }
        return [];
    }
}
