<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class OrderInstallmentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return
            [
                'price' => number_format($this->price),
                'transaction_code' => $this->transaction_code,
                'date' => jdate($this->date)->format('Y/m/d'),
                'status' => $this->status == 1 ? 'پرداخت شده' : 'پرداخت نشده' ,
            ];
    }
}
