<?php

namespace App\Http\Resources\Admin\Report;

use App\Models\OrderInstallments;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Log;
use Morilog\Jalali\CalendarUtils;

class OrderInstallmentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        if ($this->resource->isEmpty()) {
            return [
                'data' => [
                    [
                        'title' => 'گزارش اقساط در تاریخ ' . jdate(time())->format('Y/m/d'),
                        'month_name' => jdate(time())->format('F Y'),
                        'installments' => []
                    ]
                ]
            ];
        }
        $data = ['data' => []];
        $months = [];
        $timestamps = [];
        $firstInstallment = $this->resource->first()?->payment_date ?? now()->toDateString();
        $lastInstallment = $this->resource->last()?->payment_date ?? now()->toDateString();
        $jalaliFirstInstalment = jdate(strtotime($firstInstallment))->getMonth();
        $jalaliLastInstalment = jdate(strtotime($lastInstallment))->getMonth();
        $diffInMonth = abs($jalaliLastInstalment - $jalaliFirstInstalment);//now()->setTimestamp(strtotime($lastInstallment))->diffInMonths(now()->setTimestamp(strtotime($firstInstallment)));
        foreach (range(0, $diffInMonth) as $date) {
            $monthName = ($date != 0)
                ? jdate($firstInstallment)->addMonths($date)->format('F Y')
                : jdate($firstInstallment)->format('F Y');
            $timestamps[] = ($date != 0)
                ? jdate($firstInstallment)->addMonths($date)->getTimestamp()
                : jdate($firstInstallment)->getTimestamp();
            if (!in_array($monthName, $months))
                $months[] = $monthName;

        }
        $timestamps = array_unique($timestamps);
        foreach ($months as $key => $month) {
            $date = now()->setTimestamp($timestamps[$key]);
            $orderInstallments = $this->resource->filter(function (OrderInstallments $orderInstallment) use ($date) {
                $paymentDate = now()->setTimestamp(strtotime($orderInstallment->payment_date));
                $firstDayOfMonth = jdate($date)->getFirstDayOfMonth();
                $lastDayOfMonth = $firstDayOfMonth->addMonths()->subDays();
                return (
                        $firstDayOfMonth->toCarbon()->isBefore($paymentDate) and
                        $lastDayOfMonth->toCarbon()->isAfter($paymentDate)
                    ) or (
                        $firstDayOfMonth->toCarbon()->isSameDay($paymentDate) or
                        $lastDayOfMonth->toCarbon()->isSameDay($paymentDate)
                    );
            });
            $data['data'][$key] = [
                'month_name' => $month,
                'title' => 'گزارش اقساط ' . jdate($timestamps[$key])->format('F Y'),
                'installments' => []
            ];
            if ($orderInstallments->isNotEmpty()) {
                $orderInstallments->map(function (OrderInstallments $orderInstallment) use (&$data, $key) {
                    $transaction = $orderInstallment->order->transaction;
                    $user = $transaction->user;
                    $byUser = ($transaction->user_id == $transaction->by_user) ? $user : $transaction->byUser;
                    $transaction->setConnection('mysql');
                    $data['data'][$key]['installments'][] = [
                        'name' => $user->name,
                        'phone' => $user->phone,
                        'email' => $user->email,
                        'by_user' => $byUser->name,
                        'price' => number_format($orderInstallment->price),
                        'payment_date' => jdate(strtotime($orderInstallment->payment_date))->format('Y/m/d'),
                        'transaction_code' => $transaction->transaction_id,
                    ];
                });
            }

        }
        return $data;
    }
}
