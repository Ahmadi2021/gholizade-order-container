<?php

namespace App\Http\Resources\Admin\Transaction;

use App\Models\OrderInstallments;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Log;
use Morilog\Jalali\CalendarUtils;
use Morilog\Jalali\Jalalian;

class UserInstallmentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        if ($this->resource->isEmpty())
            return [];
        $data = [];
        $months = [];
        $timestamps = [];
        $firstInstallment = $this->resource->first()->payment_date;
        $lastInstallment = $this->resource->last()->payment_date;
        $jalaliFirstInstalment = jdate(strtotime($firstInstallment))->getMonth();
        $jalaliLastInstalment = jdate(strtotime($lastInstallment))->getMonth();
        $diffInMonth = abs($jalaliLastInstalment - $jalaliFirstInstalment);
        foreach (range(0, (int)$diffInMonth) as $date) {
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
            if ($orderInstallments->isEmpty())
                continue;

            $data[$key] = [
                'month_name' => $month,
                'installments' => []
            ];

            $orderInstallments->map(function (OrderInstallments $orderInstallment) use (&$data, $key) {
                $data[$key]['installments'][] = [
                    'id' => $orderInstallment->id,
                    'price' => number_format($orderInstallment->price),
                    'status' => $orderInstallment->persianStatus(),
                    'transaction_code' => $orderInstallment->transaction_code,
                    'payment_date' => jdate(strtotime($orderInstallment->payment_date))->format('Y/m/d'),
                ];
            });

        }
        return $data;
    }
}
