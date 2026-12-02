<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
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
            'product' => $this->resource->getProductTitle($this),
            'postal_tracking_code' => $this->resource->order->postal_tracking_code,
            'state' => $this->resource->order->state->title,
            'price' => $this->resource->price,
            'discount' => $this->resource->discount,
            'order_id' => $this->resource->order->id,
            'created_at' => jdate(strtotime($this->resource->created_at))->format('d F Y')
        ];
    }
}
