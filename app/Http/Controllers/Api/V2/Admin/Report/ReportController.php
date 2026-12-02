<?php

namespace App\Http\Controllers\Api\V2\Admin\Report;

use App\Exceptions\LogException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\Report\OrderInstallmentResource;
use App\Http\Resources\Transaction\ReportResource;
use App\Models\OrderInstallments;
use App\Models\OrderItem;
use App\Models\Transaction;
use App\Models\TransactionSource;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Exception;
use http\Env\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Morilog\Jalali\Jalalian;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ReportController extends Controller
{
    private Collection $data;
    private array $allOperators = [];
    private ?string $startTime = null;
    private ?string $finishTime = null;

    private array $dateFilter = [];

    public function reports(Request $request): JsonResponse|ReportResource
    {
        try {
            $this->data = collect();
            $hasPermission = Transaction::checkUserAccess($request->user_id);
            if ($request->has('from_date') and $request->from_date)
                $this->setFromDate($request->from_date);

            if ($request->has('to_date') and $request->to_date)
                $this->setFinishTime($request->to_date);

            $this->fetchTotalSales($request->user_id, $hasPermission);
            $this->fetchUnsuccessfulTransactions($request->user_id, $hasPermission);
            $this->fetchTotalTransactions($request->user_id, $hasPermission);
            $this->fetchTotalGroupedTransactions($request->user_id, $hasPermission);
            $this->fetchTotalProductsTransactions($request->user_id, $hasPermission);
            $this->fetchGroupedProductsTransactions($request->user_id, $hasPermission);
            $this->findAllOperators($request->user_id, $hasPermission);
            $this->fetchOperatorTransactions();
            $this->fetchGroupedOperatorTransactions($request->user_id, $hasPermission);
            $this->installmentReport($request->user_id, $hasPermission);
            $this->installmentsFutureReport($request->user_id, $hasPermission);
            $this->fetchSourceTransactions($request->user_id, $hasPermission);

            $this->dailyTransactionReport($request->user_id, $hasPermission, $request->from_date, $request->to_date);

            return new ReportResource($this->data);
        } catch (Exception $e) {
            Log::error(
                message: "report-from-transactions:" .
                "Line:" . $e->getLine() . PHP_EOL .
                "Message:" . $e->getMessage() . PHP_EOL .
                "Code:" . $e->getCode() . PHP_EOL .
                "File:" . $e->getFile());
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در دریافت گزارش از تراکنش ها"], status: 422);
        }
    }

    private function setFromDate(int $fromDate)
    {
        $this->startTime = Carbon::createFromTimestamp($fromDate)->startOfDay()->toDateTimeString();
    }

    private function setFinishTime(int $toDate)
    {
        $this->finishTime = Carbon::createFromTimestamp($toDate)->endOfDay()->toDateTimeString();
    }

    public function dailyTransactionReport($userId, $hasPermission, $fromDate, $toDate)
    {
        if (isset($this->startTime) && isset($this->finishTime)) {
            $startDate = Carbon::createFromTimestamp($fromDate);
            $endDate = Carbon::createFromTimestamp($toDate);
            $dates = [];
            while ($startDate <= $endDate) {
                $transactions = Transaction::query()
                    ->where('is_success', 1)
                    ->where('is_verified', 1)
                    ->where('created_at', '>=', $startDate->startOfDay()->toDateTimeString())
                    ->where('created_at', '<=', $startDate->endOfDay()->toDateTimeString());

                if (!$hasPermission)
                    $transactions = $transactions->where('by_user', $userId);

                $transactions = $transactions->get();
                $dates[] =
                    [
                        'date' => jdate($startDate)->format('Y-m-d'),
                        'count' => $transactions->count(),
                        'sum' => number_format($transactions->sum('price')) ,
                     ];
                $startDate = $startDate->addDay();
            }
            $this->data->put('transactionsDateRangeReport', $dates);
        }else{
            $this->data->put('transactionsDateRangeReport', []);
        }
    }

    public function installmentReport($userId, $hasPermission)
    {

        $installmentObj = OrderInstallments::query()
            ->where('status', 0);

        if (!$hasPermission) {
            $installmentObj = $installmentObj->whereHas('order.transaction', function ($query) use ($userId) {
                $query->where('by_user', $userId);
            });
        }
        if (isset($this->startTime))
            $installmentObj = $installmentObj->where('created_at', '>=', $this->startTime);

        if (isset($this->finishTime))
            $installmentObj = $installmentObj->where('created_at', '<=', $this->finishTime);

        $installmentTotalNum = $installmentObj->count();
        $installmentTotalPrice = $installmentObj->sum('price');

        $installment = [
            'total_installment_number' => $installmentTotalNum,
            'total_installment_price' => $installmentTotalPrice
        ];
        $this->data->put('installmentsReport', $installment);
    }

    public function installmentsFutureReport($userId, $hasPermission)
    {
        $installmentObj = OrderInstallments::query()
            ->where('status', 0);
        if (!$hasPermission) {
            $installmentObj = $installmentObj->whereHas('order.transaction', function ($query) use ($userId) {
                $query->where('by_user', $userId);
            });
        }

        if (isset($this->finishTime))
            $installmentObj = $installmentObj->where('created_at', '>=', $this->finishTime);

        $installmentTotalNum = $installmentObj->count();
        $installmentTotalPrice = number_format($installmentObj->sum('price'));

        $installment = [
            'total_installment_number' => $installmentTotalNum,
            'total_installment_price' => $installmentTotalPrice
        ];
        $this->data->put('installmentsFutureReport', $installment);
    }

    public function fetchSourceTransactions($userId, $hasPermission)
    {
        $sourceTransactions = Transaction::query()
            ->whereNotNull('transaction_source_id')
            ->where('is_success', 1)
            ->where('is_verified', 1)
            ->join('transaction_sources', 'transaction_sources.id', '=', 'transactions.transaction_source_id');

        if (!$hasPermission)
            $sourceTransactions = $sourceTransactions->where('by_user', $userId);

        if (isset($this->startTime))
            $sourceTransactions = $sourceTransactions->where('transactions.created_at', '>=', $this->startTime);

        if (isset($this->finishTime))
            $sourceTransactions = $sourceTransactions->where('transactions.created_at', '<=', $this->finishTime);

        $sourceTransactions = $sourceTransactions->groupBy('transactions.transaction_source_id')
            ->select([DB::raw('sum(price) as sumPrice'), DB::raw('count(*) as cnt'), 'transaction_sources.title as source_title'])
            ->get();

        $this->data->put('sourceTransactions', $sourceTransactions);
    }

    private function fetchTotalSales($userId, $hasPermission)
    {
        $totalSales = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id');
        if (isset($this->startTime))
            $totalSales = $totalSales->where('orders.created_at', '>=', $this->startTime);

        if (isset($this->finishTime))
            $totalSales = $totalSales->where('orders.created_at', '<=', $this->finishTime);
        $totalSales = $totalSales
            ->where('orders.verified', 1);
        if (!$hasPermission) {
            $totalSales = $totalSales->whereHas('order.transaction', function ($query) use ($userId) {
                $query->where('by_user', $userId);
            });
        }
        $totalSales = $totalSales->groupBy('item_type')
            ->select([DB::raw('sum(price) as sumPrice'), DB::raw('sum(order_items.discount) as discount'), DB::raw('count(*) as cnt'), 'item_type'])
            ->get();


        $this->data->put('total_sales', $totalSales);
    }

    private function fetchUnsuccessfulTransactions($userId, $hasPermission)
    {
        $unSuccessfulTransactions = Transaction::query()
            ->where('is_success', 0);
        if (!$hasPermission)
            $unSuccessfulTransactions = $unSuccessfulTransactions->where('by_user', $userId);

        if (isset($this->startTime))
            $unSuccessfulTransactions = $unSuccessfulTransactions->where('created_at', '>=', $this->startTime);

        if (isset($this->finishTime))
            $unSuccessfulTransactions = $unSuccessfulTransactions->where('created_at', '<=', $this->finishTime);

        $unSuccessfulTransactions = $unSuccessfulTransactions->select([DB::raw('sum(price) as sumPrice'), DB::raw('count(*) as cnt')])->first();
        $this->data->put('unsuccessful_transactions', $unSuccessfulTransactions);
    }

    private function fetchTotalTransactions($userId, $hasPermission)
    {
        $totalTransactions = Transaction::query()
            ->where('price', '>', 0)
            ->where('is_success', 1)
            ->where('is_verified', 1);
        if (!$hasPermission)
            $totalTransactions = $totalTransactions->where('by_user', $userId);
        if (isset($this->startTime))
            $totalTransactions = $totalTransactions->where('created_at', '>=', $this->startTime);
        if (isset($this->finishTime))
            $totalTransactions = $totalTransactions->where('created_at', '<=', $this->finishTime);
        $totalTransactions = $totalTransactions->count();
        $this->data->put('total_transactions', $totalTransactions);
    }

    private function fetchTotalGroupedTransactions($userId, $hasPermission)
    {
        $totalGroupedTransactions = Transaction::query()
            ->where('is_success', 1)
            ->where('is_verified', 1)
            ->where('price', ">", 0);

        if (!$hasPermission)
            $totalGroupedTransactions = $totalGroupedTransactions->where('by_user', $userId);

        if (isset($this->startTime))
            $totalGroupedTransactions = $totalGroupedTransactions->where('created_at', '>=', $this->startTime);
        if (isset($this->finishTime))
            $totalGroupedTransactions = $totalGroupedTransactions->where('created_at', '<=', $this->finishTime);
        $totalGroupedTransactions = $totalGroupedTransactions->groupBy('concern')
            ->select([DB::raw('count(*) as cnt'), DB::raw('sum(price) as sumPrice'), 'concern'])
            ->get();
        $this->data->put('total_grouped_transactions', $totalGroupedTransactions);
    }

    private function fetchTotalProductsTransactions($userId, $hasPermission)
    {
        $totalProductsTransactions = OrderItem::query()
            ->where('verified', 1);

        if (!$hasPermission) {
            $totalProductsTransactions = $totalProductsTransactions->whereHas('order.transaction', function ($query) use ($userId) {
                $query->where('by_user', $userId);
            });
        }

        if (isset($this->startTime))
            $totalProductsTransactions = $totalProductsTransactions->where('created_at', '>=', $this->startTime);
        if (isset($this->finishTime))
            $totalProductsTransactions = $totalProductsTransactions->where('created_at', '<=', $this->finishTime);
        $totalProductsTransactions = $totalProductsTransactions->count();
        $this->data->put('total_products_transactions', $totalProductsTransactions);
    }

    private function fetchGroupedProductsTransactions($userId, $hasPermission)
    {
        $groupedProductsTransactions = OrderItem::query()
            ->where('verified', 1);

        if (!$hasPermission) {
            $groupedProductsTransactions = $groupedProductsTransactions->whereHas('order.transaction', function ($query) use ($userId) {
                $query->where('by_user', $userId);
            });
        }
        if (isset($this->startTime))
            $groupedProductsTransactions = $groupedProductsTransactions->where('created_at', '>=', $this->startTime);
        if (isset($this->finishTime))
            $groupedProductsTransactions = $groupedProductsTransactions->where('created_at', '<=', $this->finishTime);

        $groupedProductsTransactions = $groupedProductsTransactions->groupBy('item_id')
            ->select([DB::raw('count(*) as cnt'), DB::raw('sum(price) as sumPrice'), 'item_id'])
            ->get();
        $this->data->put('grouped_products_transactions', $groupedProductsTransactions);
    }

    private function findAllOperators($userId, $hasPermission)
    {

        $operators = User::query()
            ->whereIn('level', ['Operator', 'superAdmin']);
        if (!$hasPermission)
            $operators = $operators->where('id', $userId);

        $this->allOperators = $operators->pluck('id')
            ->toArray();
    }

    private function fetchOperatorTransactions()
    {
        $byUser = $this->allOperators;

        $operatorTransactions = Transaction::query()
            ->where('by_user', $byUser)
            ->where('is_success', 1)
            ->where('is_verified', 1);

        if (isset($this->startTime))
            $operatorTransactions = $operatorTransactions->where('created_at', '>=', $this->startTime);

        if (isset($this->finishTime))
            $operatorTransactions = $operatorTransactions->where('created_at', '<=', $this->finishTime);

        $operatorTransactions = $operatorTransactions->count();
        $this->data->put('operator_transactions', $operatorTransactions);
    }

    private function fetchGroupedOperatorTransactions($userId, $hasPermission)
    {
        $groupedOperatorTransactions = Transaction::query()
            ->whereIn('by_user', $this->allOperators)
            ->where('is_success', 1)
            ->where('is_verified', 1);

        if (isset($this->startTime))
            $groupedOperatorTransactions = $groupedOperatorTransactions->where('created_at', '>=', $this->startTime);
        if (isset($this->finishTime))
            $groupedOperatorTransactions = $groupedOperatorTransactions->where('created_at', '<=', $this->finishTime);

        $groupedOperatorTransactions = $groupedOperatorTransactions
            ->groupBy('by_user')
            ->select([DB::raw('count(*) as cnt'), DB::raw('sum(price) as sumPrice'), 'by_user'])
            ->get();
        $this->data->put('grouped_operator_transactions', $groupedOperatorTransactions);
    }

    public function sourceTransactionsReport(Request $request)
    {
        $report = [];
        $startDate = Carbon::createFromTimestamp($request->startDate)->startOfDay()->toDateTimeString();
        $endDate = Carbon::createFromTimestamp($request->endDate)->endOfDay()->toDateTimeString();
        $sources = TransactionSource::all();
        if ($sources) {
            foreach ($sources as $source) {
                $query = Transaction::query()
                    ->where('transaction_source_id', $source->id)
                    ->where('created_at', '>=', $startDate)
                    ->where('created_at', '<=', $endDate)
                    ->where('is_success', 1)
                    ->where('is_verified', 1);
                $report[] = [
                    'sources' => $source->title,
                    'TransactionNumber' => $query->count(),
                    'TransactionPrice' => number_format($query->sum('price')) . ' ریال ',
                ];
            }
        }
        return response()->json(['data' => $report]);
    }

    public function dateRangeTransactions(Request $request)
    {
        $report = [];
        $startDate = Carbon::createFromTimestamp($request->startDate)->startOfDay()->toDateTimeString();
        $endDate = Carbon::createFromTimestamp($request->endDate)->endOfDay()->toDateTimeString();
        $period = CarbonPeriod::create($startDate, $endDate);
        foreach ($period as $date) {
            $query = Transaction::query()
                ->where('is_success', 1)
                ->where('is_verified', 1)
                ->where('created_at', '>=', $date->startOfDay()->toDateTimeString())
                ->where('created_at', '<=', $date->endOfDay()->toDateTimeString());
            $report[] =
                [
                    'date' => jdate($date)->format('Y-m-d'),
                    'TransactionsNumber' => $query->count(),
                    'TransactionPrice' => $query->sum('price'),
                ];
        }
        return response()->json(['data', $report]);
    }

    public function fetchAllPayableInstallmentsToReport(Request $request): JsonResponse|OrderInstallmentResource
    {
        try {
            $this->setDateFilter($request->date_filter);
            $orderInstallments = OrderInstallments::query()
                ->withWhereHas('order.transaction', function ($query) use ($request) {
                    return ($request->is_accountant)
                        ? $query
                        : $query->where('by_user', $request->operator_id);
                })->where('status', false)
                ->where(function ($query) {
                    if (!empty($this->dateFilter)) {
                        $firstDateFilter = array_pop($this->dateFilter);
                        $query = $query->where('payment_date', '>=', $firstDateFilter['start'])
                            ->where('payment_date', '<=', $firstDateFilter['end']);
                        foreach ($this->dateFilter as $date) {
                            $query = $query->orWhere(fn($query) => $query
                                ->where('payment_date', '>=', $date['start'])
                                ->where('payment_date', '<=', $date['end'])
                            );
                        }
                    }
                    return $query;
                })->whereNull('transaction_id')
                ->with('order.user')
                ->orderBy('payment_date')
                ->get();
            return new OrderInstallmentResource($orderInstallments);
        } catch (Exception $e) {
            LogException::makeLog($e, 'fetch all installments not payed to report by operator:' . $request->operator_id);
            return response()->json(
                data: ['status' => 'error', 'message' => 'بروز خطا در دریافت اقساط پرداخت نشده'],
                status: SymfonyResponse::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    private function setDateFilter(?array $dateFilter = [])
    {
        if (empty($dateFilter))
            return;
        collect($dateFilter)->map(function (string $date) {
            $date = explode('-', $date);
            if (count($date) != 2)
                return;
//            Log::info('date:', $date);
            $month = (new Jalalian($date[0], $date[1], 1));
            $this->dateFilter[] = [
                'start' => $month->toCarbon()->startOfDay()->format('Y-m-d'),
                'end' => (new Jalalian($date[0], $date[1], $month->getMonthDays()))->toCarbon()->endOfDay()->format('Y-m-d')
            ];
        });
//        $this->dateFilter = array_unique($this->dateFilter);
    }
}
