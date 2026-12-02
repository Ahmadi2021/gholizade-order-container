<?php

namespace App\Http\Resources\Transmission;

use Illuminate\Http\Resources\Json\JsonResource;

class TransmissionDetailResource extends JsonResource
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
            'id' => $this->id,
            'title' => $this->title,
            'status' => $this->status,
            'take_address' => $this->take_address,
            'price' => $this->price,
            'free_for_minimum_price' => $this->free_for_minimum_price,
            'description' => $this->description,
            'for_tehran' => $this->for_tehran,
            'for_other_cities' => $this->for_other_cities,
            'pricing_type' => $this->pricing_type,
            'zone' => $this->resource->zone?->zone,
            'province' => $this->resource->province?->provience_id,
        ];
    }
}
