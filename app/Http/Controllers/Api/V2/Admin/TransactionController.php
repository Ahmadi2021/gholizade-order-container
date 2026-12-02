<?php

namespace App\Http\Controllers\Api\V2\Admin;

use App\Exceptions\LogException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\StoreRequest;
use App\Http\Resources\Transaction\Campaign\CustomerTransactionResource;
use App\Http\Resources\Transaction\GetPayableInstallmentsResource;
use App\Models\Order;
use App\Models\OrderInstallments;
use App\Models\Transaction;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class TransactionController extends Controller
{
    public function storeTransactions(StoreRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            foreach ($request->user_ids as $userId) {
                $transaction = new Transaction();
                $transaction->user_id = $userId;
                $transaction->description = $request->description;
                $transaction->price = str_replace(',', '', $request->price);
                $transaction->concern = $request->concern;
                $transaction->is_success = true;
                $transaction->is_verified = true;
                $transaction->type = $request->type;
                $transaction->by_user = $request->by_user;
                $transaction->save();
            }
            DB::commit();
            return response()->json(data: ["status" => "success", "message" => "تراکنش کاربران با موفقیت ذخیره شد"], status: 201);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error(
                message: "store-moneybag-transactions:" .
                "Line:" . $e->getLine() . PHP_EOL .
                "Message:" . $e->getMessage() . PHP_EOL .
                "Code:" . $e->getCode() . PHP_EOL .
                "File:" . $e->getFile());
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در ذخیره تراکنش کاربران"], status: 422);
        }
    }

    public function getPayableInstallments(Request $request): JsonResponse|AnonymousResourceCollection
    {
        try {
            $installments = OrderInstallments::query()
                ->join('orders', 'order_installments.order_id', '=', 'orders.id')
                ->join('transactions', 'orders.transaction_id', '=', 'transactions.id')
                ->where(fn($query) => $request->is_accountant
                    ? $query
                    : $query->where('transactions.by_user', $request->operator_id)
                )->where('order_installments.status', 0)
                ->where('orders.is_installment', 1)
                ->where('order_installments.payment_date', '<=', now()->addDays(5)->startOfDay()->toDateString())
                ->orderBy('order_installments.payment_date')
                ->select(['order_installments.*'])
                ->paginate($request->input('pagination.pageSize') ?? 50);
            return GetPayableInstallmentsResource::collection($installments);
        } catch (Exception $e) {
            LogException::makeLog($e, 'fetch payable installments by operator:' . $request->operator_id);
            return response()->json(
                data: ['status' => 'error', 'message' => 'بروز خطا در دریافت اقساط پرداخت نشده'],
                status: Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function supportTypeCampaignGetTransactions($userId)
    {
        $transactions =Transaction::query()
            ->whereNotNull('note')
            ->where('user_id', $userId)
            ->where('is_success', true)
            ->where('is_verified', true)
            ->orderBy('id','desc')
            ->get();
       return CustomerTransactionResource::collection($transactions);

    }
}
