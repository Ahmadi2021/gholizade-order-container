<?php

namespace App\Http\Resources\Transaction;

use App\Models\OrderItem;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        return [
            "total_sales" => $this->resource["total_sales"]
                ->map(function (OrderItem $orderItem) {
                    return [
                        "sum_price" => number_format($orderItem->sumPrice - $orderItem->discount),
                        "qty" => $orderItem->cnt,
                        "item_type" => $orderItem->findItemType(),
                    ];
                })->toArray(),
            "unsuccessful_transaction" => [
                "sum_price" => (isset($this->resource["unsuccessful_transactions"])) ? number_format($this->resource["unsuccessful_transactions"]->sumPrice) : null,
                "qty" => (isset($this->resource["unsuccessful_transactions"])) ? $this->resource["unsuccessful_transactions"]->cnt : null,
            ],
//            "total_transactions" => $this->resource["total_transactions"],
            "total_grouped_transactions" => $this->resource["total_grouped_transactions"]
                ->map(function (Transaction $transaction) {
                    return [
                        "qty" => $transaction->cnt,
                        "total_price" => number_format($transaction->sumPrice),
                        "concern" => $transaction->getType(),
                        "percentage" => !empty($this->resource["total_transactions"])
                            ? round(($transaction->cnt / $this->resource["total_transactions"]) * 100, 2)
                            : 0,
                    ];
                })->toArray(),
//            "total_products_transactions" => $this->resource["total_products_transactions"],
            "grouped_products_transactions" => $this->resource["grouped_products_transactions"]
                ->map(function (OrderItem $orderItem) {
                    return [
                        "id" => $orderItem->item_id,
                        "item" => $orderItem->post?->title ?? "نامشخص",
                        "qty" => $orderItem->cnt,
                        "sum_price" => number_format($orderItem->sumPrice),
                        "percentage" => !empty($this->resource["total_products_transactions"])
                            ? round(($orderItem->cnt / $this->resource["total_products_transactions"]) * 100, 2)
                            : 0,
                    ];
                })->toArray(),
//            "operator_transactions" => $this->resource["operator_transactions"],
            "grouped_operator_transactions" => $this->resource["grouped_operator_transactions"]
                ->map(function (Transaction $transaction) {
                    return [
                        "qty" => $transaction->cnt,
                        "sum_price" => number_format($transaction->sumPrice),
                        "by_user" => $transaction->byUser?->name,
                        "percentage" => !empty($this->resource["operator_transactions"])
                            ? round(($transaction->cnt / $this->resource["operator_transactions"]) * 100, 2)
                            : 0,
                    ];
                })->toArray(),
            'installments' =>$this->resource["installmentsReport"],
            'installmentsFutureReport' =>$this->resource["installmentsFutureReport"],
            'sourceTransactions' => $this->resource["sourceTransactions"]->map(function (Transaction $transaction) {
                return [
                    'source' => $transaction->source_title ,
                    'count' => $transaction->cnt,
                    'sum_price' => number_format($transaction->sumPrice),
                ];
            }),
            'transactionsDateRangeReport' => $this->resource["transactionsDateRangeReport"]
        ];
    }
}
