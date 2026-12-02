<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;


class OrderItemShortResource extends JsonResource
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
            'id' => $this->item_id,
            'title' => $this->getProductTitle($this)['title'],
            'created_at' =>  jdate(strtotime($this->orders->created_at))->format('Y/m/d H:i'),
        ];
    }
}
