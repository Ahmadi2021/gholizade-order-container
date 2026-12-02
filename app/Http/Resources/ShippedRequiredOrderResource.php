<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Log;

class ShippedRequiredOrderResource extends JsonResource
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
            "id" => $this->resource->id,
            "created_at" => jdate(strtotime($this->resource->created_at))->format('Y/m/d H:i'),
            "updated_at" => jdate(strtotime($this->resource->updated_at))->format('Y/m/d H:i'),
            'order_state' => $this->resource->state->title,
            "transport_price" => number_format($this->resource->transpor_price),
            'items' => OrderItemWithProductDetailResource::collection($this->resource->orderItems),
            'customer' => new UserResource($this->resource),
            'address' => new AddressDetailResource($this->resource),
            'factor' => new FactorDetailResource($this->resource)
        ];
    }
}
