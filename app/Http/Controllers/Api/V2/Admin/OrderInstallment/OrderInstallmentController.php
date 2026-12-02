<?php

namespace App\Http\Controllers\Api\V2\Admin\OrderInstallment;

use App\Http\Controllers\Controller;
use App\Models\OrderInstallments;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Morilog\Jalali\Jalalian;

class OrderInstallmentController extends Controller
{
    public function report()
    {
        $report = [];
        $currentYear = jdate()->format('Y');
        for ($month = 1; $month <= 12; $month++) {
            $startDate = new Jalalian($currentYear, $month, 1);
            $endDate = $startDate->addMonths(1)->subDay(1);

            $startEnDate = $startDate->toCarbon()->toDateString();
            $endEnDate = $endDate->toCarbon()->toDateString();
            $query = OrderInstallments::where('payment_date', '>=', $startEnDate)
                ->where('payment_date', '<=', $endEnDate);
            $report[] =
                [
                    'month' => $startDate->format('%B'),
                    'installmentNumber' => $query->count(),
                    'installmentTotalPrice' => number_format($query->sum('price')) . ' ریال ',
                ];
        }
        return response()->json(['data' => $report]);
    }

    public function getVirtualCourseInstallments($postId)
    {
        $installments = $this->getInstallments($postId);

        if ($installments['is_installment'] == 1) {
            $installmentsArr = [];
            $afterDays = 0;

            foreach ($installments['installments']['installmentsPriceDays'] as $key=>$item) {
                    $afterDays += $item['day'];
                    $installmentsArr[] = [
                        'day' => now()->addDays($afterDays)->startOfDay()->timestamp ,
                        'price' => $item['price']
                    ];

            }
            return response()->json(['data' => $installmentsArr]);
        }
        return response()->json(['message' => 'این محصول قابلیت خرید اقساطی ندارد'],422);
    }

    public function getInstallments($itemId)
    {
        $response = Http::acceptJson()
            ->baseUrl(config('services.ContentContainer.domainV2'))
            ->get('/admin/post/installment/' . $itemId);
        if (!$response->successful()) {
            Log::error('get installments', $response->json());
            return false;
        }
        return $response->json();
    }



}
