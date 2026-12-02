<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class OrderDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'order_id' => $this->id,
            "address" => new AddressDetailResource($this),
            'user' => new UserResource($this),
            'created_at' => jdate(strtotime($this->created_at))->format('Y/m/d'),
            'total' => $this->orderItems()->sum('qty'),
            'discount_items' => $this->orderItems()->sum('discount'),
            'bank_title' => $this->getBankTitle(),
            'total_unit_price' => $this->orderItems()->sum('order_items.price'),
            'total_discount' => $this->discount,
            'total_price' => $this->total_price,
            'payed_price' => $this->getPayedPrice(),
            'transport_price' => $this->transport_price,
            'items' => $this->resource->orderItems->map(function ($item) {
                return [
                    'product' => $item->getProductTitle($item),
                    'qty' => $item->qty,
                    'price' => $item->price,
                    'discount' => $item->discount,
                ];
            })
        ];
    }
}
