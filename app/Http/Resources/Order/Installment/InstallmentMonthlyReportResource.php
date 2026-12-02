<?php

namespace App\Http\Resources\Order\Installment;

use Illuminate\Http\Resources\Json\JsonResource;

class InstallmentMonthlyReportResource extends JsonResource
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
            'monthName' => $this['monthName'],
            'price' => number_format($this['price']),
            'count' => $this['count'],
        ];
    }
}
