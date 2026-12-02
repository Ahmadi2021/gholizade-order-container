<?php

namespace App\Http\Resources\Order\Installment;

use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserInstallmentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->resource->id,
            'price' => number_format($this->resource->price),
            'status' => $this->resource->persianStatus(),
            'description' => $this->resource->order->orderItems->map(function (OrderItem $orderItem) {
                return "خرید محصول " . $orderItem->getProductTitle($orderItem)['title'] . PHP_EOL;
            }),
            'transaction_code' => $this->resource->transaction_code,
            'payment_date' => jdate(strtotime($this->resource->payment_date))->format('Y/m/d'),
            "concern" => $this->resource->transaction()->exists() ? $this->resource->transaction->getType() : null,
        ];
    }
}
