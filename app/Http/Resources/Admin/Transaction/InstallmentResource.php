<?php

namespace App\Http\Resources\Admin\Transaction;

use App\Models\OrderInstallments;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InstallmentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        return $this->resource->order->orderInstallments->map(function (OrderInstallments $orderInstallment) {
            return [
                'id' => $orderInstallment->id,
                'price' => number_format($orderInstallment->price),
                'payment_date' => jdate(strtotime($orderInstallment->payment_date))->format('Y/m/d'),
                'transaction_code' => $orderInstallment->transaction_id,
                'status' => $orderInstallment->persianStatus(),
            ];
        })->toArray();
    }
}
