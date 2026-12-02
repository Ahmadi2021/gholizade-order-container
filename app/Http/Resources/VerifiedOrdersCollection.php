<?php

namespace App\Http\Resources;

use App\Models\Order;
use Illuminate\Http\Resources\Json\ResourceCollection;

class VerifiedOrdersCollection extends ResourceCollection
{
    /**
     * Transform the resource collection into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'data' => $this->collection->map(function (Order $order) {
                return [
                    'id' => $order->id,
                    'customer' => [
                        "key" => $order->user_id,
                        "value" => $order->user?->name,
                    ],
                    'created_at' => jdate(strtotime($order->created_at))->format('Y/m/d H:i'),
                    'updated_at' => jdate(strtotime($order->updated_at))->format('Y/m/d H:i'),
                    'order_state' => $order->state->title,
                    'total_price' => $order->total_price,
                    'payed_price' => $order->getPayedPrice()
                ];
            }),
            'total' => $this->total(),
            'count' => $this->count(),
            'per_page' => $this->perPage(),
            'current_page' => $this->currentPage(),
            'total_pages' => $this->lastPage()
        ];
    }
}
