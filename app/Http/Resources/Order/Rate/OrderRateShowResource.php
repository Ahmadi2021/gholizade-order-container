<?php

namespace App\Http\Resources\Order\Rate;

use Illuminate\Http\Resources\Json\JsonResource;

class OrderRateShowResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'title' => $this->title,
            'order_count' => $this->order_count,
        ];
    }
}
