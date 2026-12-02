<?php

namespace App\Http\Resources\Transaction;

use App\Models\OrderItem;
use App\Models\Transaction;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $user = $this->user;
        if ($this->user_id === $this->by_user)
            $byUser = $user;
        else
            $byUser = $this->byUser;
        $this->setConnection('mysql');
        return [
                'id' => $this->id,
                'description' => $this->description,
                'items' => $this->getItems(),
                'order_id' => $this->order?->id,
                'price' => $this->price,
                'real_name' => $this->real_name,
                'last_four_digit_card_number' => $this->last_four_digit_card_number,
                'last_six_digit_tracking_code' => $this->last_six_digit_tracking_code,
                'deposit_date' => strtotime($this->deposit_date) * 1000,
                'user' => [
                    'key' => $this->user_id,
                    'label' => $this->user_id,
                    'value' => $user?->name,
                    'phone' => $user?->phone
                ], 'user_object' => [
                    'value' => $this->user_id,
                    'label' => $user?->name,
                ],
                'by_user_id' => $this->by_user,

                'is_success' => (bool)$this->is_success,
                'type' => $this->getType(),
                'type_name' => $this->concern,
                'products' => $this->order?->orderItems->map(function (OrderItem $orderItem) {
                    return [
                        'label' => $orderItem->getProductTitle($orderItem)['title'],
                        'value' => $orderItem->item_id
                    ];
                }),
                'transaction_id' => $this->transaction_id,
                'transaction_source' => $this->transaction_source_id,
                'created_at' => jdate(strtotime($this->created_at))->format('Y/m/d H:i'),
                'updated_at' => jdate(strtotime($this->updated_at))->format('Y/m/d H:i'),
                'note' => $this->note,
                'is_installment' => $this->order?->is_installment,
                'order_installment' => ($this->installment() == 1) ? $this->installment() : [] ,


        ];

    }

    public function is_installment()
    {
        return $this->order?->is_installment ;
    }

    public function installment()
    {
      $installments = [];
      $installmentsObj = $this->order->orderInstallments;
      foreach($installmentsObj as $item) {
           $installments[] =
               [
                   'id' => $item->id,
                   'price' => number_format($item->price) ,
                   'payment_date' => strtotime($item->payment_date) * 1000,
               ];
      }
      return $installments;
    }
}
