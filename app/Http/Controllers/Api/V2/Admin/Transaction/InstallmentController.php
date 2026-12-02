<?php

namespace App\Http\Controllers\Api\V2\Admin\Transaction;

use App\Exceptions\LogException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Transaction\Installment\StorePaymentRequest;
use App\Http\Requests\Admin\Transaction\Installment\TransactionInstallmentsRequest;
use App\Http\Requests\Admin\Transaction\Installment\UserInstallmentRequest;
use App\Http\Requests\Order\installment\InstallmentDateRangeReportRequest;
use App\Http\Resources\Admin\Transaction\InstallmentResource;
use App\Http\Resources\Admin\Transaction\UserInstallmentResource;
use App\Http\Resources\Order\Installment\InstallmentDateRangeReportResource;
use App\Http\Resources\Order\Installment\InstallmentMonthlyReportResource;
use App\Models\OrderInstallments;
use App\Models\Transaction;
use Carbon\Carbon;
use Exception;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Morilog\Jalali\Jalalian;
use Symfony\Component\HttpFoundation\Response;

class InstallmentController extends Controller
{
    private Transaction|Builder|Collection|null $transaction = null;
    private OrderInstallments|Builder|Collection|null $orderInstallments = null;

    public function fetchTransactionInstallments(TransactionInstallmentsRequest $request): JsonResponse|InstallmentResource
    {
        try {
            $transaction = Transaction::query()
                ->withWhereHas('order', fn($query) => $query
                    ->has('orderInstallments')
                    ->where('orders.is_installment', true)
                )->find($request->input('transaction_id'));
            if (is_null($transaction))
                return response()->json(
                    data: ['status' => 'error', 'message' => 'تراکنش یافت نشد'],
                    status: Response::HTTP_UNPROCESSABLE_ENTITY
                );
            if (($transaction->by_user != $request->input('user_id')) and !Transaction::checkUserAccess($request->input('user_id')))
                return response()->json(
                    data: ['status' => 'error', 'message' => 'دسترسی شما غیر مجاز است'],
                    status: Response::HTTP_FORBIDDEN
                );

            return new InstallmentResource($transaction);
        } catch (Exception $e) {
            LogException::makeLog($e, 'transaction installment by operator:' . $request->user_id);
            return response()->json(
                data: ['status' => 'error', 'message' => 'بروز خطا در دریافت اقساط مربوط به تراکنش'],
                status: Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function fetchUserInstallments(UserInstallmentRequest $request): JsonResponse|UserInstallmentResource
    {
        try {
            $isAccountant = Transaction::checkUserAccess($request->input('operator_id'));
            $userInstallments = OrderInstallments::query()
                ->whereHas('order', fn($query) => $query->where('verified', 1))
                ->withWhereHas('order.transaction', fn($query) => $query
                    ->where('transactions.user_id', $request->input('user_id'))
                    ->where(fn($query) => $isAccountant
                        ? $query
                        : $query->where('transactions.by_user', $request->input('operator_id')))
                )->orderBy('payment_date')
                ->get();
            Log::info('user-installment' . $userInstallments->count());
            return new UserInstallmentResource($userInstallments);
        } catch (Exception $e) {
            LogException::makeLog($e, 'user installments by operator:' . $request->input('operator_id'));
            return response()->json(
                data: ['status' => 'error', 'message' => 'بروز خطا در دریافت اقساط کاربر'],
                status: Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function storePaymentInstallment(StorePaymentRequest $request): JsonResponse
    {
        try {
            $this->findOrderInstallment($request);
            if (is_null($this->orderInstallments))
                return response()->json(
                    data: ['status' => 'error', 'message' => 'قسط انتخاب شده نامعتبر است'],
                    status: Response::HTTP_UNPROCESSABLE_ENTITY
                );

            if (!(
                ($request->is_accountant) or
                ($this->orderInstallments->order->transaction->by_user == $request->operator_id)
            ))
                return response()->json(
                    data: ['status' => 'error', 'message' => 'مجوز دسترسی نامعتبر است'],
                    status: Response::HTTP_FORBIDDEN
                );

            if ($this->orderInstallments->transaction()->exists())
                return response()->json(
                    data: ['status' => 'success', 'message' => 'پرداخت قسط از قبل ذخیره شده است'],
                    status: Response::HTTP_UNPROCESSABLE_ENTITY
                );
            DB::beginTransaction();
            $this->storeTransaction($request);
            $this->updateOrderInstallment($request);
            DB::commit();
            return ($request->is_accountant)
                ? response()->json(
                    data: ['status' => 'success', 'message' => 'اطلاعات باموفقیت ذخیره شد'],
                    status: Response::HTTP_CREATED
                ) : response()->json(
                    data: ['status' => 'success', 'message' => 'اطلاعات باموفقیت ذخیره شد. پس از بررسی نهایی، تایید خواهد شد'],
                    status: Response::HTTP_CREATED
                );
        } catch (Exception $e) {
            DB::rollBack();
            LogException::makeLog($e, 'store payment installment by operator:' . $request->input('operator_id'));
            return response()->json(
                data: ['status' => 'error', 'message' => 'بروز خطا در ذخیره پرداخت قسط کاربر'],
                status: Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    private function storeTransaction(FormRequest $request)
    {
        $orderInstallments = $this->orderInstallments->order->orderInstallments()->pluck('order_installments.id');
        $installmentNumber = $orderInstallments->sort()->search($this->orderInstallments->id);

        $this->transaction = new Transaction();
        $this->transaction->by_user = $request->operator_id;
        $this->transaction->user_id = $this->orderInstallments->order->user_id;
        $this->transaction->is_success = true;
        $this->transaction->is_verified = $request->is_accountant;
        $this->transaction->price = $this->orderInstallments->price;
        $this->transaction->concern = $request->input('concern');
        $this->transaction->description = $request->input('description') . Transaction::installmentTransactionDescription((string)($installmentNumber + 1));
        $this->transaction->type = Transaction::INCREASE_TYPE;
        $this->transaction->deposit_date = now()->setTimestamp($request->input('deposit_date'))->toDateString();
        $this->transaction->transaction_id = $request->input('transaction_code');
        $this->transaction->save();
    }

    private function findOrderInstallment(FormRequest $request)
    {
        $this->orderInstallments = OrderInstallments::query()
            ->with(['order.transaction'])
            ->find($request->input('order_installment_id'));
    }

    private function updateOrderInstallment(FormRequest $request)
    {
        $this->orderInstallments->transaction_id = $this->transaction->id;
        $this->orderInstallments->status = $request->is_accountant;
        $this->orderInstallments->transaction_code = $request->transaction_code;
        $this->orderInstallments->save();

        if ($request->is_accountant)
            $this->setCheckoutIfAllInstallmentsPayed();

    }

    private function setCheckoutIfAllInstallmentsPayed(): void
    {
        $installment = $this->orderInstallments;
        $orderId = $installment->order_id;
        if (OrderInstallments::query()->where('order_id', $orderId)->where('status', 0)->exists())
            return;
        $order = $installment->order;
        foreach ($order->orderItems as $orderItem) {
            $orderItem->is_checkout = 1;
            $orderItem->save();
        }
    }


    public function installmentMonthlyReport(Request $request)
    {
        $installmentMonthlyReport = [];
        $hasPermission = Transaction::checkUserAccess($request->user_id);
        $userId = $request->user_id;
        for ($i = 1; $i <= 12; $i++) {
            $startOfMonth = (new Jalalian($request->year, $i, 1))->toCarbon()->startOfDay();
            $endOfMonth = (new Jalalian($request->year, $i, 1))->addMonths()->subDays(1)->toCarbon()->endOfDay();
            $monthName = (new Jalalian($request->year, $i, 1))->format('F');
            $report = OrderInstallments::query()
                ->where('status', 0)
                ->where('payment_date', '>=', $startOfMonth)
                ->where('payment_date', '<=', $endOfMonth);
            if (!$hasPermission) {
                $report = $report->whereHas('order', function ($query) use ($userId) {
                    $query->where('by_user', $userId);
                });
            }
            $report = $report->select([DB::raw('sum(price) as sumPrice'), DB::raw('count(*) as cnt')])
                ->first();

            $installmentMonthlyReport[] = [
                'monthName' => $monthName,
                'price' => $report->sumPrice,
                'count' => $report->cnt,
            ];
        }
        return InstallmentMonthlyReportResource::collection($installmentMonthlyReport);

    }

    public function installmentDateRangeReport(InstallmentDateRangeReportRequest $request)
    {
        $userId = $request->user_id;
        $filter = $request->filters;
        $hasAccountantPermission = Transaction::checkUserAccess($userId);
        $hasInstallmentPermission = Transaction::installmentPermission($userId);
        $startDate = Carbon::parse((int)$request->start_date)->startOfDay()->toDateTimeString();
        $endDate = Carbon::parse((int)$request->finish_date)->endOfDay()->toDateTimeString();

        $installments = OrderInstallments::query()
            ->with('order')
            ->where('payment_date', '>=', $startDate)
            ->where('payment_date', '<=', $endDate);
        $installments = $installments->whereHas('order', function ($query) {
            $query->where('verified', 1);
        });

        if ($request->has('filters') && !empty($filter)) {
            if (!empty($filter['status']))
                $installments = $installments->whereIn('status', $filter['status']);
            if (!empty($filter['by_user']) and count($filter['by_user']) == 1)
                $installments = $installments->whereHas('order.transaction', function ($query) use ($filter) {
                    if ($filter['by_user'][0] == 'self')
                        return $query->whereColumn('by_user', '=', 'user_id');
                    else
                        return $query->whereColumn('by_user', '<>', 'user_id');
                });
            if (!empty($filter['name'])) {
                $installments = $installments->whereHas('order', function (Builder $query) use ($filter) {
                    return $query
                        ->join('usercontainer.users', 'usercontainer.users.id', '=', 'orders.user_id')
                        ->where('name', 'like', '%' . $filter['name'][0] . '%');
                });
            }
            if (!empty($filter['phone'])) {
                $installments = $installments->whereHas('order', function (Builder $query) use ($filter) {
                    return $query
                        ->join('usercontainer.users', 'usercontainer.users.id', '=', 'orders.user_id')
                        ->where('phone', 'like', '%' . $filter['phone'][0] . '%');
                });
            }
        }
        if (!$hasAccountantPermission && !$hasInstallmentPermission) {
            $installments = $installments->whereHas('order.transaction', function ($query) use ($userId) {
                $query->where('by_user', $userId);
            });
        }
        if ($request->has('order') and $request->input('order')) {
            $order = ($request->order == 'ascend') ? 'asc' : 'desc';
            $installments = $installments->orderBy($request->input('columnKey'), $order);
        } else {
            $installments = $installments->orderBy("payment_date");
        }
        $installments = $installments->paginate($request->input('pagination.pageSize') ?? 50);
        return InstallmentDateRangeReportResource::collection($installments);

    }
}
