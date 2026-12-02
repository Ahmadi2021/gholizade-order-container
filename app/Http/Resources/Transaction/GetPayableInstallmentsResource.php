<?php

namespace App\Http\Resources\Transaction;

use App\Models\OrderInstallments;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Log;

class GetPayableInstallmentsResource extends JsonResource
{


    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        $userInfo = $this->resource->order->user;//$this->userInfo();
        $this->resource->setConnection('mysql');
        return [
            'price' => number_format($this->resource->price / 10) . 'تومان',
            'payment_date' => jdate(strtotime($this->resource->payment_date))->format('Y/m/d'),
            'name' => $userInfo?->name,
            'phone' => $userInfo?->phone,
            'user_id' => $this->resource->order->user_id,
            'order_installment_id' => $this->resource->id,
            'status' => $this->resource->transaction()->exists() ? OrderInstallments::PAYED : OrderInstallments::PENDING,
        ];

    }


    private function userInfo()
    {
        return $this->resource->order->getUserDetail()['data'] ?? null;
    }


}
