<?php

namespace App\Http\Resources\Transaction\Campaign;

use App\Models\Transaction;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerTransactionResource extends JsonResource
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
            'note' =>$this->note,
            'created_at' =>jdate(strtotime($this->created_at))->format('Y-m-d H:i'),
            'registered_by' =>Transaction::getUserName($this->by_user),
        ];
    }
}
