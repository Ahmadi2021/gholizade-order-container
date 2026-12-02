<?php

namespace App\Http\Resources\Transaction;

use App\Http\Resources\Transaction\Source\SourceResource;
use App\Http\Resources\UserSpecificResource;
use App\Models\OrderInstallments;
use App\Models\OrderItem;
use App\Models\Transaction;
use Illuminate\Http\Resources\Json\ResourceCollection;

class TransactionCollection extends ResourceCollection
{
    /**
     * Transform the resource collection into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'data' => $this->collection->map(function (Transaction $transaction) {
                $user = $transaction->user;
                if ($transaction->user_id === $transaction->by_user)
                    $byUser = $user;
                else
                    $byUser = $transaction->byUser;
                $transaction = $transaction->setConnection('mysql');
                return [
                    'id' => $transaction->id,
                    'description' => $transaction->description,
                    'items' => $transaction->getItems(),
                    'order_id' => $transaction->order?->id,
                    'price' => $transaction->price,
                    'real_name' => $transaction->real_name,
                    'last_four_digit_card_number' => $transaction->last_four_digit_card_number,
                    'last_six_digit_tracking_code' => $transaction->last_six_digit_tracking_code,
                    'deposit_date' => $transaction->deposit_date ? jdate(strtotime($transaction->deposit_date))->format('Y/m/d H:i') : jdate(strtotime($transaction->created_at))->format('Y/m/d H:i'),
                    'depositDate' => strtotime($transaction->deposit_date) * 1000,
                    'user' => [
                        'key' => $transaction->user_id,
                        'label' => $transaction->user_id,
                        'value' => $user?->name,
                        'phone' => $user?->phone
                    ], 'user_object' => [
                        'value' => $transaction->user_id,
                        'label' => $user?->name,
                    ],
                    'by' => [
                        'key' => $transaction->by_user,
                        'value' => $byUser->name,
                    ],
                    'is_success' => (bool)$transaction->is_success,
                    'type' => $transaction->getType(),
                    'type_name' => $transaction->concern,
                    'products' => $transaction->order?->orderItems->map(function (OrderItem $orderItem) {
                        return [
                            'label' => $orderItem->getProductTitle($orderItem)['title'],
                            'value' => $orderItem->item_id
                        ];
                    }),
                    'transaction_id' => $transaction->transaction_id,
                    'transaction_source' => $transaction->transaction_source_id,
                    'created_at' => jdate(strtotime($transaction->created_at))->format('Y/m/d H:i'),
                    'updated_at' => jdate(strtotime($transaction->updated_at))->format('Y/m/d H:i'),

                    'note' => $transaction->note,
                    'is_installment' => $transaction->order?->is_installment ?? 0,
                    'installments' => $transaction->order?->orderInstallments?->map(function (OrderInstallments $installment) {
                        return [
                            'id' => $installment->id,
                            'price' => $installment->price,
                            'payment_date' => strtotime($installment->payment_date) * 1000,
                            'transaction_code' => $installment->transaction_code,
                            'status' => $installment->status,
                        ];
                    }),

                ];
            }),

        ];
    }

}
