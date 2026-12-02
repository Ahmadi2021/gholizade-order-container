<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class FactorDetailResource extends JsonResource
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
            'payment_method' => $this->getBankTitle(),
            'transport_price' => $this->transport_price,
            'total_price' => $this->total_price,
            'state' => $this->order_state_id,
            'discount' => $this->discount,
            'payed_price' => $this->getPayedPrice()
        ];
    }
}
