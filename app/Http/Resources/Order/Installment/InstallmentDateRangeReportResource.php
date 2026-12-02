<?php

namespace App\Http\Resources\Order\Installment;

use App\Models\OrderItem;
use Illuminate\Http\Resources\Json\JsonResource;

class InstallmentDateRangeReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $products = $this->order->orderItems->map(function (OrderItem $item) {
            return $item->getProductTitle($item)['title'] . ',';
        });
        $byUserName = $this->order->transaction?->byUser->name;
        $user = $this->order->user;
        $this->setConnection('mysql');
        return [
            'id' => $this->id,
            'price' => $this->price,
            'installment_number' => $this->getInstallmentNumber(),
            'products' => $products,
            'payment_date' => jdate($this->payment_date)->format('Y-m-d'),
            'status' => $this->status,
            'by_user' => $byUserName,
            'user_id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
        ];
    }


}
