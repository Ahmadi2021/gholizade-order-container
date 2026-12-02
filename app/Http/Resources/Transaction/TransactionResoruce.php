<?php

namespace App\Http\Resources\Transaction;

use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResoruce extends JsonResource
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
            'description' => $this->description,
            'price' => $this->price,
            'status' => (bool)$this->is_success,
            'type' => $this->getType(),
            'transaction_id' => $this->transaction_id,
            'created_at' => jdate(strtotime($this->created_at))->format('Y/m/d H:i'),

        ];
    }
}
