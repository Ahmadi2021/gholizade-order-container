<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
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
            "transport_price" => number_format($this->resource->transpor_price),
            'items' => OrderItemResource::collection($this->resource->orderItems),
            'user' => new UserResource($this->resource),
            'address' => new AddressDetailResource($this->resource),
            'factor' => new FactorDetailResource($this->resource)
        ];
    }
}
