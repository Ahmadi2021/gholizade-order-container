<?php

namespace App\Http\Controllers\Api\v1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProductController;
use App\Http\Requests\Transaction\CheckTransactionRequest;
use App\Http\Requests\Transaction\GetPendingTransactionRequest;
use App\Http\Requests\Transaction\ReportInfoRequest;
use App\Http\Requests\Transaction\RollbackRequest;
use App\Http\Requests\Transaction\StoreTransactionRequest;
use App\Http\Requests\Transaction\UpdateTransactionRequest;
use App\Http\Resources\ChartResource;
use App\Http\Resources\Transaction\IndexResource;
use App\Http\Resources\Transaction\ReportInfoResource;
use App\Http\Resources\Transaction\ReportSummeryInfoResource;
use App\Http\Resources\Transaction\TransactionCollection;
use App\Http\Resources\Transaction\TransactionDetailResource;
use App\Jobs\AddToCampaignByOperatorJob;
use App\Jobs\EnrollUserBusinessCanvasJob;
use App\Jobs\EnrollUserBusinessPlanJob;
use App\Jobs\EnrollUserBusinessValueJob;
use App\Jobs\EnrollUserBusinessWheelJob;
use App\Jobs\EnrollUserCoachingPlanJob;
use App\Jobs\EnrollUserPlanningSystem;
use App\Jobs\IssuanceUserTicketJob;
use App\Jobs\LoggingCampaignJob;
use App\Jobs\RemoveFromCampaignByOperatorJob;
use App\Jobs\RemoveFromStockJob;
use App\Jobs\StoreOrderedIdeaQuantityJob;
use App\Jobs\UserChecklistJob;
use App\Jobs\UserCompetitionJob;
use App\Jobs\UserQuizJob;
use App\Models\Order;
use App\Models\OrderInstallments;
use App\Models\OrderItem;
use App\Models\OrderState;
use App\Models\Transaction;
use App\Models\User;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;

class TransactionController extends Controller
{
    private Transaction|Builder|Collection|null $transaction = null;
    private Transaction|Builder|Collection|null $installmentTrans = null;
    private Order|Builder|Collection|null $order = null;
    private OrderItem|Builder|Collection|null $orderItem = null;
    private bool $hasPermission = false;
    private int $stockQuantity;
    private int $userId;
    private int $value;
    private int $startLimitation = 1;
    private int $endLimitation = 30;
    private string $cacheKey;
    private \Illuminate\Support\Collection $data;
    private const FROM_DATE = "from_date", TO_DATE = "to_date";

    public function index(Request $request)
    {
        $transactions = Transaction::query()->verified()->where('description', '<>', 'تکمیل پروفایل');
        if (!Transaction::checkUserAccess($request->input("user_id")))
            $transactions = $transactions->where('by_user', $request->input('user_id'));
        $transactions = $transactions->with(['user', 'byUser', 'order', 'order.orderItems']);

        if ($request->has('filters')) {
            foreach ($request->filters as $column => $filter) {
                if (is_array($filter) and count($filter)) {
                    if ($column === self::FROM_DATE)
                        $transactions = $this->filterByDate(transactions: $transactions, date: $filter[0], type: self::FROM_DATE);

                    elseif ($column === self::TO_DATE)
                        $transactions = $this->filterByDate(transactions: $transactions, date: $filter[0], type: self::TO_DATE);

                    elseif ($column === "price") {
                        $transactions = $this->filterByPricing($transactions, $filter);
                    } elseif ($column === 'is_installment') {
                        $transactions = $this->filterByInstallment($transactions, $filter);
                    } else {
                        if ($column === "user") {
                            $column = "user_id";
                            $filter = $this->findUser($filter);
                        } elseif ($column === 'phone') {
                            $userIds = User::query()->where('phone', 'like', '%' . $filter[0] . '%')->pluck('id')->toArray();
                            $transactions->whereIn('user_id', $userIds);
                            continue;
                        }
                        $transactions = $transactions->whereIn($column, $filter);
                    }
                }
            }
        }
        if ($request->has('order')) {
            $order = ($request->order == 'ascend') ? 'asc' : 'desc';
            $transactions = $transactions->orderBy($request->input('columnKey'), $order);
        } else {
            $transactions = $transactions->orderBy("created_at", "desc");
        }

        $transactions = $transactions->paginate($request->input('pagination.pageSize') ?? 20);
        return new TransactionCollection($transactions);
    }

    public function show(Transaction $transaction, Request $request)
    {
        if (!Transaction::checkUserAccess($request->user_id) && ($request->user_id != $transaction->by_user))
            return response()->json(['status' => 'error', 'message' => 'دسترسی غیر مجاز '], 403);
        return TransactionDetailResource::make($transaction);
    }

    public function reportFromIndex(Request $request): AnonymousResourceCollection|JsonResponse
    {
        try {
            $transactions = Transaction::query()
                ->verified()
                ->where('description', '<>', 'تکمیل پروفایل')
                ->with(['user', 'byUser', 'order', 'order.orderItems']);
            if ($request->has('filters')) {
                foreach ($request->filters as $column => $filter) {
                    if (is_array($filter) and count($filter)) {
                        if ($column === self::FROM_DATE)
                            $transactions = $this->filterByDate(transactions: $transactions, date: $filter[0], type: self::FROM_DATE);

                        elseif ($column === self::TO_DATE)
                            $transactions = $this->filterByDate(transactions: $transactions, date: $filter[0], type: self::TO_DATE);

                        elseif ($column === "price") {
                            $transactions = $this->filterByPricing($transactions, $filter);
                        } else {
                            if ($column === "user") {
                                $column = "user_id";
                                $filter = $this->findUser($filter);
                            }
                            $transactions = $transactions->whereIn($column, $filter);
                        }
                    }
                }
            }
            if ($request->has('order')) {
                $order = ($request->order == 'ascend') ? 'asc' : 'desc';
                $transactions = $transactions->orderBy($request->input('columnKey'), $order);
            } else {
                $transactions = $transactions->orderBy("created_at", "desc");
            }
            return IndexResource::collection($transactions->get());
        } catch (Exception $exception) {
            Log::error($exception->getTraceAsString());
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getCode() . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در دریافت تراکنش ها"], status: 422);
        }
    }

    /**
     * Storing a transaction with order
     * @param StoreTransactionRequest $request
     * @return JsonResponse
     */
    public function store(StoreTransactionRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $this->hasPermission = Transaction::checkUserAccess($request->by_user_id);
//          if (!$this->hasPermission)
//              return response()->json(['message' => 'خطا! دسترسی نامعتبر'], 422);
            $oldTransactionId = $this->checkIsTransactionDuplicate($request);

            if (!empty($oldTransactionId)) {
                $oldTransaction = Transaction::query()->find($oldTransactionId);
                $name = $oldTransaction->byUser->name;
                return response()->json(['message' => 'این تراکنش قبلا توسط ' . $name .
                    ' در تاریخ ' . jdate($oldTransaction->created_at)->format('Y/m/d H:i') .
                    ' با شناسه ' . $oldTransaction->id . ' ثبت گردید '], 422);
            }
            $this->checkMoneyBagTransaction($request->type, $request->price, $request->user_id);

            $this->storeOrder($request);
            DB::commit();
            return Response::json(['status' => 'success']);
        } catch (Exception $exception) {
            DB::rollBack();
            Log::error($exception->getTraceAsString());
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getCode() . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در ذخیره تراکنش"], status: 422);
        }
    }

    private function checkIsTransactionDuplicate(Request $request): int|null
    {
        // duplicated transaction
        $transactionIds = $this->findTransactionIds($request->user_id);
        if ($transactionIds->count() == 0)
            return null;

        $itemIds = [];
        foreach ($request->products as $product) {
            $products = explode('-', $product);
            $itemIds[] = $products[0];
        }
        $orderIds = Order::query()
            ->whereIn('transaction_id', $transactionIds)
            ->pluck('id');
        foreach ($orderIds as $orderId) {
            $orderItemExists = OrderItem::query()
                ->where('order_id', $orderId)
                ->whereIn('item_id', $itemIds)
                ->exists();
            if ($orderItemExists) {
                $order = Order::query()->find($orderId);
                return $order->transaction_id;
            }
        }
        return null;


    }

    public function update(Transaction $transaction, UpdateTransactionRequest $request)
    {
        try {
            DB::beginTransaction();
            $this->hasPermission = Transaction::checkUserAccess($request->operator_id);
            if (!$this->hasPermission and $transaction->by_user != $request->operator_id)
                return response()->json(['message' => 'دسترسی غیر مجاز'], 403);

            $this->order = Order::query()->where('transaction_id', $transaction->id)->where('user_id', $request->user_id)->first();

            if ($this->order->is_installment != $request->is_installment)
                return response()->json(['status' => 'error', 'message' => 'امکان تغییر وضعیت اقساطی وجود ندارد!'], 422);

            if ($request->is_installment == 1 && count($request->installments) > 0) {
                $firstInstallment = OrderInstallments::query()->where('transaction_id', $transaction->id)->first();
                if ($firstInstallment) {
                    foreach ($request->installments as $installment) {
                        if ($installment['id'] == $firstInstallment->id && $installment['status'] == 0)
                            return response()->json(['status' => 'error', 'message' => 'وضعیت قسط اول حتما می بایست پرداخت شده باشد! '], 422);
                    }
                }
            }

            $this->updateTransaction($request, $transaction);
            if ($this->hasPermission)
                $this->checkMoneyBagTransaction($request->type, $request->price, $request->user_id);
            $this->updateOrder($request);
            DB::commit();
            return Response::json(['status' => 'success']);
        } catch (Exception $exception) {
            DB::rollBack();
            Log::error($exception->getTraceAsString());
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getCode() . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در ویرایش تراکنش"], status: 422);
        }
    }

    private function checkMoneyBagTransaction(string $type, ?string $price, string $user_id)
    {
        if ($type === Transaction::MONEYBAG) {
            $price = (int)str_replace(",", "", $price);
            $user_id = (int)$user_id;
            $this->increaseUserCredit($price, $user_id);
        }
    }

    /**
     * Storing a rollback transaction by admin or operator
     * @param RollbackRequest $request
     * @return JsonResponse
     */
    public function rollback(RollbackRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $this->hasPermission = Transaction::checkUserAccess($request->by_user_id);
            $this->storeRollbackTransaction($request);
            $this->removeOrderItems($request);
            DB::commit();
            return Response::json(['status' => 'success']);
        } catch (Exception $exception) {
            DB::rollBack();
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getCode() . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در استرداد تراکنش"], status: 422);
        }
    }

    /**
     * Get all transactions has not been verified yet
     * @param GetPendingTransactionRequest $request
     * @return TransactionCollection|JsonResponse
     */
    public function getAllNotVerified(GetPendingTransactionRequest $request): TransactionCollection|JsonResponse
    {
        try {
            if (Transaction::checkUserAccess($request->input("user_id")))
                $this->transaction = Transaction::query()->pending()->where('description','<>','تکمیل پروفایل')->with(['user', 'order.orderItems']);
            else
                $this->transaction = Transaction::query()->pending()->where('description','<>','تکمیل پروفایل')->where('by_user', $request->input('user_id'))->with(['user', 'order.orderItems']);
            if ($request->has('filters'))
                foreach ($request->input('filters') as $column => $filter) {
                    if ($column == 'id')
                        $this->transaction = $this->transaction->whereIn('id', $filter);
                    else {
                        if ($column === "user") {
                            $userIds = User::query()->where('phone', 'like', '%' . $filter[0] . '%')->pluck('id')->toArray();
                            $this->transaction = $this->transaction->whereIn('user_id', $userIds);
                        }
                    }
                }
            return new TransactionCollection($this->transaction->paginate($request->input('pagination.pageSize') ?? 10));
        } catch (Exception $exception) {
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getCode() . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در دریافت تراکنش های تایید نشده"], status: 422);
        }
    }

    public function getAllRejectedTransactions(GetPendingTransactionRequest $request): JsonResponse|TransactionCollection
    {
        try {
            $this->transaction = (Transaction::checkUserAccess($request->input('user_id')))
                ? Transaction::onlyTrashed()->where('description','<>','تکمیل پروفایل')->with(['user', 'order.orderItems'])
                : Transaction::onlyTrashed()->where('description','<>','تکمیل پروفایل')->where('by_user', $request->input('user_id'))->with(['user', 'order.orderItems']);
            if ($request->has('filters'))
                foreach ($request->input('filters') as $column => $filter) {
                    if ($column == 'id')
                        $this->transaction = $this->transaction->whereIn('id', $filter);
                    else {
                        if ($column === "user") {
                            $userIds = User::query()->where('phone', 'like', '%' . $filter[0] . '%')->pluck('id')->toArray();
                            $this->transaction = $this->transaction->whereIn('user_id', $userIds);
                        }
                    }
                }
            return new TransactionCollection($this->transaction->paginate($request->input('pagination.pageSize') ?? 10));
        } catch (Exception $exception) {
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getCode() . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در دریافت تراکنش های رد شده"], status: 422);
        }
    }

    /**
     * Verifying the transaction by admin
     * who has accountant permission
     * @param CheckTransactionRequest $request
     * @return JsonResponse
     */
    public function verify(CheckTransactionRequest $request): JsonResponse
    {
        try {
            $this->transaction = Transaction::query()->withTrashed()->find($request->id);
            if ($this->transaction->is_verified === true)
                return response()->json(data: ["status" => "error", "message" => "این تراکنش قبلا تایید شده است"], status: 422);
            $this->changeTransactionVerification(verification: true);
            $this->checkMoneyBagTransaction($this->transaction->concern, $this->transaction->price, $this->transaction->user_id);
            $this->changeOrderVerification(verification: true);
            $this->changeOrderItemsVerification(verification: true);

            return response()->json(data: ["status" => "success", "message" => "تراکنش با موفقیت تایید شد"]);
        } catch (Exception $exception) {
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getCode() . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در تایید تراکنش"], status: 422);
        }
    }

    /**
     * Deleting the transaction by admin
     * who has accountant permission
     * @param CheckTransactionRequest $request
     * @return JsonResponse
     */
    public function reject(CheckTransactionRequest $request): JsonResponse
    {
        try {
            $this->transaction = Transaction::query()->with(["order"])->find($request->id);
            if (is_null($this->transaction))
                return response()->json(data: ["status" => "error", "message" => "تراکنش یافت نشد"], status: 422);
            if ($this->transaction->is_verified)
                return response()->json(data: ["status" => "error", "message" => "امکان لغو تراکنش وجود ندارد"], status: 422);
            $this->changeOrderVerification(verification: false);
            $this->changeOrderItemsVerification(verification: false);
            $this->changeTransactionVerification(verification: false);
            if (
                $this->transaction->order()->exists() and
                $this->transaction->order->is_installment and
                $this->transaction->order->orderInstallments()->exists()
            )
                $this->deleteOrderInstallments();
            $this->transaction->delete();
            return response()->json(data: ["status" => "success", "message" => "تراکنش با موفقیت حذف شد"]);
        } catch (Exception $exception) {
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getCode() . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در حذف تراکنش"], status: 422);
        }
    }

    /**
     * Restoring the transaction by admin
     * who has accountant permission
     * @param CheckTransactionRequest $request
     * @return JsonResponse
     */
    public function restore(CheckTransactionRequest $request): JsonResponse
    {
        try {
            $this->transaction = Transaction::query()->withTrashed()->with(["order"])->find($request->id);

            $this->changeOrderVerification(verification: true);
            $this->changeOrderItemsVerification(verification: true);
            $this->changeTransactionVerification(verification: true);
            $this->transaction->restore();
            return response()->json(data: ["status" => "success", "message" => "تراکنش با موفقیت بازگردانی شد"]);
        } catch (Exception $exception) {
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getCode() . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در بازگردانی تراکنش"], status: 422);
        }
    }

    /**
     * Storing transaction properties
     * @param StoreTransactionRequest $request
     * @return void
     */
    private function storeTransaction(StoreTransactionRequest $request): void
    {
        // Store Transaction
        $this->transaction = new Transaction();
        $this->transaction->user_id = $request->user_id;
        $this->transaction->price = str_replace(',', '', $request->price);
        $this->transaction->is_success = $request->isSuccess;
        $this->transaction->transaction_id = $request->transactionId;
        $this->transaction->description = $request->description;
        $this->transaction->concern = $request->type;
        $this->transaction->type = Transaction::INCREASE_TYPE;
        $this->transaction->by_user = $request->by_user_id;
        $this->transaction->is_verified = $this->hasPermission;
        $this->transaction->transaction_source_id = $request->transaction_source_id;
        $this->transaction->real_name = $request->real_name;
        $this->transaction->note = $request->note;
        $this->transaction->last_four_digit_card_number = $request->last_four_digit_card_number;
        $this->transaction->last_six_digit_tracking_code = $request->last_six_digit_tracking_code;
        $this->transaction->deposit_date = date('Y-m-d H:i:s', $request->deposit_date);

        $this->transaction->save();

        $this->updateUser($request, $this->transaction->user_id);
    }

    private function updateUser(Request $request, $user_id)
    {
        $updateUserRequest = Http::baseUrl(config('services.UserContainer.domain'))->post('Admin/updateUserBuyBehaviour', [
            'user_id' => $user_id,
            'tag_id' => $request->tag_id,
            'in_order_id' => $request->in_order_id,
            'type_id' => $request->type_id
        ]);

        if (!$updateUserRequest->successful())
            Log::error('update user by behaviour', $updateUserRequest->json());
    }

    public function findTransactionIds($userId): \Illuminate\Support\Collection
    {
        return Transaction::query()
            ->where('user_id', $userId)
            ->where('is_success', 1)
            ->pluck('id');
    }

    /**
     * Update transaction properties
     * @param UpdateTransactionRequest $request
     * @return void
     */
    private function updateTransaction(UpdateTransactionRequest $request, Transaction $transaction): void
    {
        $depositeDate = $request->deposit_date / 1000;
        $this->transaction = $transaction;
        $this->transaction->user_id = $request->user_id;
        $this->transaction->price = str_replace(',', '', $request->price);
        $this->transaction->is_success = $request->isSuccess;
        $this->transaction->transaction_id = $request->transactionId;
        $this->transaction->description = $request->description;
        $this->transaction->note = $request->note;
        $this->transaction->concern = $request->type;
        $this->transaction->type = Transaction::INCREASE_TYPE;
        $this->transaction->by_user = $request->by_user_id;
        $this->transaction->is_verified = false;
        $this->transaction->transaction_source_id = $request->transaction_source_id;
        $this->transaction->real_name = $request->real_name;
        $this->transaction->last_four_digit_card_number = $request->last_four_digit_card_number;
        $this->transaction->last_six_digit_tracking_code = $request->last_six_digit_tracking_code;
        $this->transaction->deposit_date = date('Y-m-d H:i:s', ($depositeDate));
        $this->transaction->save();
    }

    /**
     * Storing an order by admin or operator
     * @param StoreTransactionRequest $request
     * @return void
     * @throws RequestException
     */
    private function storeOrder(StoreTransactionRequest $request): void
    {
        if (!empty($request->products)) {
            $this->userId = $request->user_id;
            $this->storeOrderProperties($request);

            if ($request->is_installment) {
                $this->storeInstallment($request);
                $this->storeOrderItems($request->products, 1);
            } else {
                $this->order->total_price = str_replace(',', '', $request->price);
                $this->storeOrderItems($request->products, 0);
                $this->storeTransaction($request);
                $this->order->transaction_id = $this->transaction->id;
                $this->order->save();
            }
        } else {
            $this->storeTransaction($request);
        }
    }

    /**
     * @throws RequestException
     */
    private function storeInstallment($request): void
    {
        $isFirstPaymentTransaction = false;
        foreach ($request->installments as $key => $item) {
            $numPrice = intval(str_replace(',', '', $item['price']));
            $installment = new OrderInstallments();
            $installment->price = $numPrice;
            $installment->payment_date = Carbon::parse($item['payment_date'] / 1000)->toDateString();
            $installment->transaction_code = $item['transaction_code'];
            $installment->status = ($this->hasPermission ? $item['status'] : false);
            $installment->order_id = $this->order->id;
            $productNames = "";
            foreach ($request->products as $product) {
                $item_id = null;
                $package_id = null;
                if ($this->hasProductPackage($product)) {
                    $productSpecific = explode("-", $product);
                    $package_id = (int)$productSpecific[1];
                    $productInfo = $this->getProductPackageInfo($package_id);
                } else {
                    $item_id = $product;
                    $productInfo = $this->getProductInfo($item_id);
                }
                if ($this->productExists(itemType: $productInfo["item_type"], packageId: $package_id)) {
                    $productNames .= $productInfo["title"] . ', ';
                }
            }
            if ($item['status'] == 1) {
                $prevDescription = $request->description;
                $request = $request->merge(
                    [
                        'price' => $numPrice,
                        'transactionId' => $item['transaction_code'],
                        'description' => 'قسط شماره ' . ($key + 1) . PHP_EOL . $productNames . PHP_EOL . $request->description,
                    ]);
                $request = $request->merge(['description' => $prevDescription]);
                $this->storeTransaction($request);
                $installment->transaction_id = $this->transaction->id;
                if (!$isFirstPaymentTransaction) {
                    $this->order->transaction_id = $this->transaction->id;
                    $this->order->save();
                    $isFirstPaymentTransaction = true;
                }
            } else {
                $installment->transaction_id = null;
            }
            $installment->save();
        }
        $price = $this->order->orderInstallments()->sum('price');
        $this->order->total_price = $price;
        $this->order->save();
    }

    /**
     * Updating an order by admin or operator
     * @param UpdateTransactionRequest $request
     * @return void
     * @throws RequestException
     */
    private function updateOrder(UpdateTransactionRequest $request): void
    {
        if (!empty($request->products)) {
            $this->userId = $request->user_id;
            $this->updateOrderProperties($request);
            if ($request->is_installment == 1)
                $this->updateOrderInstallment($request);
            $is_installment = $this->transaction->order->is_installment;
            $this->deleteOrderItems();
            $this->storeOrderItems($request->products, $is_installment);
        }
    }

    private function updateOrderInstallment($request)
    {
        foreach ($request->installments as $key => $item) {
            $installment = OrderInstallments::find($item['id']);
            $installment->price = str_replace(',', '', $item['price']);
            $installment->payment_date = Carbon::parse($item['payment_date'] / 1000)->toDateString();
            $installment->transaction_code = $item['transaction_code'];
            if ($item['status'] == 1 && $installment->status == 0) {
                $request = $request->merge([
                    'price' => $item['price'],
                    'transactionId' => $item['transaction_code'],
                    'paymentDate' => $item['payment_date'],
                    'description' => 'قسط شماره ' . ($key + 1) . 'شماره سفارش' . $this->order->id
                ]);
                $this->storeInstallmentTransaction($request);
                $installment->transaction_id = $this->installmentTrans->id;
                $installment->status = 1;
            } elseif ($installment->status == 1) {
                if ($item['status'] == 0) {
                    $installment->transaction?->delete();
                    $installment->transaction_id = null;
                    $installment->status = 0;
                } else {
                    $transaction = $installment->transaction;
                    $transaction->deposit_date = Carbon::parse($item['payment_date'] / 1000)->toDateString();
                    $transaction->price = str_replace(',', '', $item['price']);
                    $transaction->transaction_id = $item['transaction_code'];
                    $transaction->save();
                }
            }
            $installment->save();
        }
    }

    private function storeInstallmentTransaction($request): void
    {
        $mainTransaction = $this->transaction;
        $this->installmentTrans = new Transaction();
        $this->installmentTrans->user_id = $mainTransaction->user_id;
        $this->installmentTrans->price = str_replace(',', '', $request->price);
        $this->installmentTrans->is_success = $mainTransaction->is_success;
        $this->installmentTrans->transaction_id = $request->transactionId;
        $this->installmentTrans->description = $request->description;
        $this->installmentTrans->concern = $mainTransaction->concern;
        $this->installmentTrans->type = $mainTransaction->type;
        $this->installmentTrans->by_user = $mainTransaction->by_user;
        $this->installmentTrans->is_verified = 1;
        $this->installmentTrans->transaction_source_id = $mainTransaction->transaction_source_id;
        $this->installmentTrans->real_name = $mainTransaction->real_name;
        $this->installmentTrans->note = null;
        $this->installmentTrans->last_four_digit_card_number = $mainTransaction->last_four_digit_card_number;
        $this->installmentTrans->last_six_digit_tracking_code = $mainTransaction->last_six_digit_tracking_code;
        $this->installmentTrans->deposit_date = Carbon::parse($request->paymentDate / 1000)->toDateString();
        $this->installmentTrans->save();
    }

    /**
     * Storing order properties
     * @param FormRequest $request
     * @return void
     */
    private function storeOrderProperties(FormRequest $request): void
    {
        $this->order = new Order();
        $this->order->user_id = $request->user_id;
        $this->order->discount = Order::FREE;
        $this->order->payment_method = Order::PAYMENT_METHOD_CASH;
        $this->order->transaction_id = null;
        $this->order->verified = $this->hasPermission;
        $this->order->total_price = 0;
        $this->order->transport_price = Order::FREE;
        $this->order->order_state_id = OrderState::DONE;
        $this->order->is_installment = $request->is_installment;
        $this->order->save();
    }

    private function updateOrderProperties(FormRequest $request): void
    {
        //   $this->order = Order::query()->where('transaction_id', $this->transaction->id)->where('user_id', $request->user_id)->first();
        $this->order->user_id = $request->user_id;
        $this->order->discount = Order::FREE;
        $this->order->payment_method = Order::PAYMENT_METHOD_CASH;
        $this->order->transaction_id = $this->transaction->id;
        $this->order->total_price = $this->transaction->price;
        $this->order->transport_price = Order::FREE;
        $this->order->order_state_id = OrderState::DONE;
        $this->order->is_installment = $request->is_installment;
        $this->order->save();
    }


    /**
     * Change order verification
     * @param bool $verification
     * @return void
     */
    private function changeOrderVerification(bool $verification): void
    {
        $this->transaction->order?->update(["verified" => $verification]);
    }

    private function orderContainsTheProduct(Order $order, mixed $orderItems): void
    {
        if ($order->verified) {
            $orderItems->map(function ($item) {
                switch ($item->item_type) {
                    case OrderItem::BUSINESS_PLAN:
                    {
                        EnrollUserBusinessPlanJob::dispatch(itemID: $item->item_id, userID: $item->user_id, orderItem: $item, operator: $this->transaction->by_user);
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::BUSINESS_PLAN, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::COACHING_PLAN:
                    {
                        EnrollUserCoachingPlanJob::dispatch(itemID: $item->item_id, userID: $item->user_id, categoryId: $item->category_id, orderItem: $item, operator: $this->transaction->by_user);
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::COACHING_PLAN, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::IDEA:
                    {
                        StoreOrderedIdeaQuantityJob::dispatch(itemID: $item->item_id);
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::IDEA, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::QUIZ:
                    {
                        dispatch(new UserQuizJob(userID: $item->user_id, itemID: $item->item_id, orderItem: $item, operator: $this->transaction->by_user));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::QUIZ, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::COMPETITION:
                    {
                        dispatch(new UserCompetitionJob(userID: $item->user_id, itemID: $item->item_id, orderItem: $item, operator: $this->transaction->by_user));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::COMPETITION, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::CHECKLIST:
                    {
                        dispatch(new UserChecklistJob(userID: $item->user_id, itemID: $item->item_id, orderItem: $item, operator: $this->transaction->by_user));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::CHECKLIST, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::SEMINAR:
                    {
                        dispatch(new IssuanceUserTicketJob(userID: $item->user_id, itemID: $item->item_id, orderItem: $item, packageId: $item->package_id, operator: $this->transaction->by_user));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::SEMINAR, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::BUSINESS_CANVAS:
                    {
                        dispatch(new EnrollUserBusinessCanvasJob(itemId: $item->item_id, userId: $item->user_id, orderItem: $item, operator: $this->transaction->by_user));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::BUSINESS_CANVAS, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::BUSINESS_VALUE:
                    {
                        dispatch(new EnrollUserBusinessValueJob(itemId: $item->item_id, userId: $item->user_id, orderItem: $item, operator: $this->transaction->by_user));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::BUSINESS_VALUE, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::BUSINESS_WHEEL:
                    {
                        dispatch(new EnrollUserBusinessWheelJob(itemId: $item->item_id, userId: $item->user_id, orderItem: $item, operator: $this->transaction->by_user));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::BUSINESS_WHEEL, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::PLANNING_SYSTEM:
                    {
                        dispatch(new EnrollUserPlanningSystem(itemId: $item->item_id, packageId: $item->package_id, userId: $item->user_id, orderItem: $item, services: $item->services, operator: $this->transaction->by_user));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::PLANNING_SYSTEM, eventType: "buy", eventValue: true));
                        break;
                    }
                    default:
                        return null;
                }
            });
        }
    }

    /**
     * Change order items verification
     * @param bool $verification
     * @return void
     */
    private function changeOrderItemsVerification(bool $verification): void
    {
        if ($this->transaction->orderItems->isNotEmpty()) {
            $this->transaction->orderItems->each(fn($item) => $item->update(["verified" => $verification]));
        }
        if ((!is_null($this->transaction->order) and $this->transaction->order->orderItems->isNotEmpty())) {
            $this->transaction->order->orderItems->each(fn($item) => $item->update(["verified" => $verification]));
            $this->orderContainsTheProduct($this->transaction->order, $this->transaction->order->orderItems);
        }
    }

    /**
     * Change transaction verification
     * @param bool $verification
     * @return void
     */
    private function changeTransactionVerification(bool $verification): void
    {
        $this->transaction->update(["is_verified" => $verification]);
        if ($this->transaction->orderInstallment()->exists()) {
            $this->transaction->orderInstallment()->update(['status' => $verification]);
            if ($verification)
                $this->setCheckoutIfAllInstallmentsPayed();
        }
        if ($this->transaction->type == Transaction::DECREASE_TYPE and $this->transaction->concern == Transaction::REFUND) {
            $this->deleteOrderItems();
        }
    }

    private function setCheckoutIfAllInstallmentsPayed(): void
    {
        $installment = $this->transaction->orderInstallment;
        $orderId = $installment->order_id;
        if (OrderInstallments::query()->where('order_id', $orderId)->where('status', 0)->exists())
            return;
        $order = $installment->order;
        foreach ($order->orderItems as $orderItem) {
            $orderItem->is_checkout = 1;
            $orderItem->save();
        }
    }

    /**
     * Storing order items
     * @param array $products
     * @param $isInstallment
     * @return void
     * @throws RequestException
     */
    private function storeOrderItems(array $products, $isInstallment): void
    {
        if (empty($products))
            return;

        $this->stockQuantity = OrderItem::INFINITY;
        $checkout = 1;
        if ($this->order->orderInstallments()->where('status', 0)->exists() && $isInstallment == 1)
            $checkout = 0;

        foreach ($products as $product) {
            $item_id = null;
            $package_id = null;
            if ($this->hasProductPackage($product)) {
                $productSpecific = explode("-", $product);
                $item_id = (int)$productSpecific[0];
                $package_id = (int)$productSpecific[1];
                $productInfo = $this->getProductPackageInfo($package_id);
                if ($this->productExists(itemType: $productInfo["item_type"], packageId: $package_id)) {
                    $orderPropertiesData = [
                        'item_id' => $item_id,
                        'package_id' => $package_id,
                        'price' => $this->order->total_price,
                        'discount' => 0,
                        'item_type' => $productInfo['item_type'],
                        'is_installment' => $isInstallment,
                        'is_checkout' => $checkout
                    ];
                    if ($this->storeOrderItemProperties($orderPropertiesData)) {
                        dispatch(new RemoveFromStockJob(itemID: $package_id, quantity: 1));
                        dispatch(new AddToCampaignByOperatorJob(userIds: [$this->userId], itemID: $item_id, itemType: $productInfo["item_type"],));
                    }
                }
            } else {
                $item_id = $product;
                $productInfo = $this->getProductInfo($item_id);
                if ($this->productExists(itemType: $productInfo["item_type"], packageId: $package_id)) {
                    $orderPropertiesData = [
                        'item_id' => $item_id,
                        'package_id' => $package_id,
                        'price' => $this->order->total_price,
                        'discount' => 0,
                        'item_type' => $productInfo['item_type'],
                        'is_installment' => $isInstallment,
                        'is_checkout' => $checkout
                    ];

                    if ($this->storeOrderItemProperties($orderPropertiesData)) {
                        dispatch(new AddToCampaignByOperatorJob(userIds: [$this->userId], itemID: $item_id, itemType: $productInfo["item_type"],));
                    }
                }
            }

        }

    }

    private function getProductInfo(int $productId)
    {
        $productData = Http::acceptJson()->baseUrl(config('services.ContentContainer.domain'))
            ->post('getProductInfoById', ['post_id' => $productId])->json()['data'];
        return $productData;
    }

    private function getProductPackageInfo(int $packageId)
    {
        $productData = Http::acceptJson()->baseUrl(config('services.ContentContainer.domain'))
            ->post('getProductInfoByPackageId', ['package_id' => $packageId])->json()['data'];
        return $productData;
    }

    /**
     * Get price
     * @param array $product
     * @return int
     */
    private function getPrice(array $product): int
    {
        if ($product["price"] == "رایگان")
            return 0;
        elseif (!is_null($product["discounted_price"]))
            return $product["discounted_price"];
        else
            return $product["price"];
    }

    /**
     * Get discount
     * @param array $product
     * @return int
     */
    private function getDiscount(array $product): int
    {
        if ($product["price"] == "رایگان" or is_null($product["discounted_price"]))
            return 0;
        else
            return ($product["price"]) - ($product["discounted_price"]);
    }

    /**
     * Get item quantity in stock from content container
     * @param null $packageId
     * @return int
     * @throws RequestException
     */
    private function getStockQuantity($packageId = null): int
    {
        $response = ProductController::getQuantity($packageId);
        if ($response->successful())
            return $response->object()->data->qty;
        return $this->stockQuantity;
    }

    /**
     * Check item quantity of request less than stock
     * @param int $quantity
     * @return bool
     */
    private function checkStockQuantity(int $quantity): bool
    {
        return $this->stockQuantity >= $quantity;
    }

    /**
     * Storing order item properties
     * @param array $product
     * @return bool
     */
    private function storeOrderItemProperties(array $product): bool
    {
        OrderItem::query()
            ->where('user_id', $this->userId)
            ->where('verified', false)
            ->whereNull('order_id')
            ->where('item_id', $product['item_id'])
            ->where('item_type', $product['item_type'])
            ->where('package_id', $product['package_id'])
            ->delete();
        $this->orderItem = new OrderItem();
        $this->orderItem->item_id = $product["item_id"];
        $this->orderItem->item_type = $product["item_type"];
        $this->orderItem->package_id = $product["package_id"];
        $this->orderItem->price = str_replace(",", "", $product['price']);
        $this->orderItem->discount = $product['discount'];
        $this->orderItem->user_id = $this->userId;
        $this->orderItem->order_id = $this->order->id;
        $this->orderItem->qty = 1;
        $this->orderItem->verified = $this->hasPermission;
        $this->orderItem->is_installment = $product['is_installment'];
        $this->orderItem->is_checkout = $product['is_checkout'];
        return $this->orderItem->save();
    }

    /**
     * Checking the product exists or not
     * @throws RequestException
     */
    private function productExists(string $itemType, $packageId): bool
    {
        $this->stockQuantity = OrderItem::INFINITY;
        if (!in_array($itemType, OrderItem::$dontCheckStock))
            $this->stockQuantity = $this->getStockQuantity($packageId);
        return $this->checkStockQuantity(quantity: 1);
    }

    /**
     * Storing transaction properties on the rollback transaction
     * @param RollbackRequest $request
     * @return void
     */
    private function storeRollbackTransaction(RollbackRequest $request): void
    {
        $this->transaction = new Transaction();
        $this->transaction->user_id = $request->user_id;
        $this->transaction->price = str_replace(',', '', $request->price);
        $this->transaction->is_success = true;
        $this->transaction->transaction_id = $request->transaction_id;
        $this->transaction->description = $request->description;
        $this->transaction->concern = Transaction::REFUND;
        $this->transaction->type = Transaction::DECREASE_TYPE;
        $this->transaction->by_user = $request->by_user_id;
        $this->transaction->is_verified = $this->hasPermission;
        $this->transaction->save();
    }

    /**
     * Deleting an order-item record
     * if transaction has been verified
     * also filling the pivot table
     * @param FormRequest $request
     * @return void
     */
    private function removeOrderItems(FormRequest $request): void
    {
        $this->orderItem = OrderItem::query()->whereIn("id", $request->ids)->whereUser($request->user_id)->get();
        if ($this->orderItem->isNotEmpty()) {
            $hasPivotValues = $this->orderItem->first()->transactions()->exists();
            if ($hasPivotValues)
                DB::rollBack();//transaction
            else
                $this->transaction->orderItems()->attach($this->orderItem->pluck("id")->toArray());
            if ($this->hasPermission) {
                $this->verifyPreviousTransaction($request);
                $this->orderItem->each(fn($item) => $item->delete());
            }
        }
    }


    /**
     * Detaching order-items of the transaction
     * and then delete them
     * @return void
     */
    private function deleteOrderItems(): void
    {
        $orderItemIds = $this->transaction->orderItems()->pluck('order_items.id')->toArray();
        if ($orderItemIds)
            $this->transaction->orderItems->detach($orderItemIds);
        $this->transaction->order->orderItems->each(function ($item) {
            if ($item->package_id)
                dispatch(new RemoveFromStockJob(itemID: $item->package_id, quantity: -1));
            dispatch(new RemoveFromCampaignByOperatorJob(userIds: [$this->userId], itemID: $item->item_id, itemType: $item->item_type,));
            $item->delete();
        });
    }

    /**
     * Verifying previous transactions
     * @param FormRequest $request
     * @return void
     */
    private function verifyPreviousTransaction(FormRequest $request): void
    {
        $this->transaction = Transaction::query()->withConcern(Transaction::REFUND)
            ->pending()
            ->with("orderItems")
            ->whereHas("orderItems", fn(Builder $query) => $query
                ->whereIn("order_items.id", $request->ids))
            ->first();
        if (!is_null($this->transaction))
            $this->transaction->update(["is_verified" => true]);
    }

    /**
     * Get all transaction to creating a report in Excel file
     * @param ReportInfoRequest $request
     * @return AnonymousResourceCollection
     */
    public function getInfo(ReportInfoRequest $request): AnonymousResourceCollection
    {
        $format = "Y-m-d H:i:s";
        $this->transaction = Transaction::query()
            ->verified()
            ->whereBetween(
                column: "updated_at",
                values: [
                    date($format, $request->input("from") / 1000),
                    date($format, $request->input("to") / 1000)
                ]
            )->orderByDesc("updated_at")
            ->get();
        return ReportInfoResource::collection($this->transaction);
    }

    public function getAllPendingCount(): JsonResponse
    {
        try {
            $quantity = Transaction::query()->pending()->count();
            return response()->json(data: ["status" => "success", "message" => "تعداد تراکنش های در انتظار تایید با موفقیت دریافت شد", "data" => $quantity]);
        } catch (Exception $exception) {
            Log::error(message: "Line:" . $exception->getLine() . PHP_EOL . "Message:" . $exception->getMessage() . PHP_EOL . "Code:" . $exception->getCode() . PHP_EOL . "File:" . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در دریافت تعداد تراکنش های درانتظار"], status: 422);
        }
    }

    public function getLastTransactions(): JsonResponse|AnonymousResourceCollection
    {
        try {
            $this->transaction = Transaction::query()->latest()->completed()->take(10)->get();
            return ReportSummeryInfoResource::collection($this->transaction);
        } catch (Exception $exception) {
            Log::error(message: "Line:" . $exception->getLine() . PHP_EOL . "Message:" . $exception->getMessage() . PHP_EOL . "Code:" . $exception->getCode() . PHP_EOL . "File:" . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در دریافت آخرین  تراکنش ها"], status: 422);
        }
    }

    public function getLastMonthTransactions(Request $request): JsonResponse|AnonymousResourceCollection
    {
        try {
            $this->data = collect();
            $this->getLastMonthTransactionsCount($request->nth);
            if (is_null($request->nth) or $request->nth <= 1)
                $this->data->push([
                    "x" => jdate(strtotime(now()->toDateString()))->format("Y/m/d"),
                    "y" => $this->getTodayTransactions()
                ]);
            return ChartResource::collection($this->data);
        } catch (Exception $exception) {
            Log::error(message: "Line:" . $exception->getLine() . PHP_EOL . "Message:" . $exception->getMessage() . PHP_EOL . "Code:" . $exception->getCode() . PHP_EOL . "File:" . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در دریافت تراکنش های ماه گذشته"], status: 422);
        }
    }

    public function getLastMonthTransactionPrice(Request $request): JsonResponse|AnonymousResourceCollection
    {
        try {
            $this->data = collect();
            $this->getLastMonthTotalPrice($request->nth);
            if (is_null($request->nth) or $request->nth <= 1)
                $this->data->push([
                    "x" => jdate(strtotime(now()->toDateString()))->format("Y/m/d"),
                    "y" => $this->getTodayTotalPrice()
                ]);
            return ChartResource::collection($this->data);
        } catch (Exception $exception) {
            Log::error(message: "Line:" . $exception->getLine() . PHP_EOL . "Message:" . $exception->getMessage() . PHP_EOL . "Code:" . $exception->getCode() . PHP_EOL . "File:" . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در دریافت مجموع مبلغ تراکنش های ماه گذشته"], status: 422);
        }
    }

    private function increaseUserCredit(int $price, int $user_id): void
    {
        Http::acceptJson()->baseUrl(config('services.UserContainer.domain'))->post('/Admin/increaseCredit', [
            'user_id' => $user_id,
            'price' => $price
        ]);
    }

    private function filterByPricing($transactions, array $filter)
    {
        return match (implode(',', $filter)) {
            Transaction::FREE => $transactions->where("price", 0),
            Transaction::MONETARY => $transactions->where("price", ">", 0),
            default => $transactions
        };
    }

    private function filterByInstallment($transactions, array $filter)
    {
        return match (implode(',', $filter)) {
            Transaction::INSTALLMENT => $transactions->whereHas('order', function ($query) {
                $query->where('is_installment', 1);
            }),
            Transaction::WITHOUT_INSTALLMENT => $transactions->whereHas('order', function ($query) {
                $query->where('is_installment', 0);
            }),
            default => $transactions
        };
    }

    private function getTodayTransactions()
    {
        return Transaction::query()
            ->latest()
            ->where("created_at", ">=", now()->startOfDay()->toDateTimeString())
            ->completed()
//            ->increaseType()
            ->count();
    }

    private function getLastMonthTransactionsCount(?int $nth = 1)
    {
        $start = $this->getStartLimitation($nth);
        $end = $this->getEndLimitation($nth);
        for ($day = $end; $day >= $start; $day--) {
            $this->cacheKey = "transactions_" . now()->subDays($day)->format("Y_m_d");
            if (Cache::has($this->cacheKey))
                $this->value = Cache::get(key: $this->cacheKey);
            else {
                $this->value = Transaction::query()
                    ->latest()
                    ->where("created_at", ">=", now()->subDays($day)->startOfDay()->toDateTimeString())
                    ->where("created_at", "<=", now()->subDays($day)->endOfDay()->toDateTimeString())
                    ->completed()
//                    ->increaseType()
                    ->count();
                Cache::put(key: $this->cacheKey, value: $this->value);
            }
            $this->data->push(["x" => jdate(strtotime(now()->subDays($day)->toDateTimeString()))->format('Y/m/d'), "y" => $this->value]);
        }
    }

    private function getLastMonthTotalPrice(?int $nth = 1)
    {
        $start = $this->getStartLimitation($nth);
        $end = $this->getEndLimitation($nth);
        for ($day = $end; $day >= $start; $day--) {
            $this->cacheKey = "total_price_" . now()->subDays($day)->format("Y_m_d");
            if (Cache::has(key: $this->cacheKey))
                $this->value = Cache::get(key: $this->cacheKey);
            else {
                $this->value = Transaction::query()
                    ->latest()
                    ->where("created_at", ">=", now()->subDays($day)->startOfDay()->toDateTimeString())
                    ->where("created_at", "<=", now()->subDays($day)->endOfDay()->toDateTimeString())
                    ->where('price', '<>', 0)
                    ->completed()
//                    ->increaseType()
                    ->sum("price");
                Cache::put(key: $this->cacheKey, value: $this->value);
            }
            $this->data->push(["x" => jdate(strtotime(now()->subDays($day)->toDateTimeString()))->format('Y/m/d'), "y" => $this->value]);
        }
    }

    private function getTodayTotalPrice()
    {
        return Transaction::query()
            ->latest()
            ->where("created_at", ">=", now()->startOfDay()->toDateTimeString())
            ->completed()
//            ->increaseType()
            ->sum("price");
    }

    /**
     * @param int|null $nth
     * @return int
     */
    public function getEndLimitation(?int $nth): int
    {
        if ($nth < 1 or is_null($nth))
            $nth = 1;
        return 30 * $nth;
    }

    /**
     * @param int|null $nth
     * @return int
     */
    public function getStartLimitation(?int $nth): int
    {
        if ($nth < 1 or is_null($nth))
            $nth = 1;
        return 1 + (($nth - 1) * 30);
    }

    private function findUser(array $filter): array
    {
        $response = Http::acceptJson()
            ->baseUrl(config("services.UserContainer.domain"))
            ->post(url: "/findUser", data: ["name" => $filter[0]]);
        if (!$response->successful()) {
            Log::error("find-user:" . PHP_EOL, $response->json());
            return [];
        }
        return collect($response->json()["data"])->pluck("id")->toArray();
    }

    private function filterByDate($transactions, ?string $date, string $type)
    {
        if (is_null($date))
            return $transactions;
        $date = Carbon::createFromTimestamp($date)->{($type === self::FROM_DATE) ? "startOfDay" : "endOfDay"}()->toDateTimeString();
        return match ($type) {
            self::FROM_DATE => $transactions->where('created_at', ">=", $date),
            self::TO_DATE => $transactions->where('created_at', "<=", $date),
            default => $transactions
        };
    }

    private function hasProductPackage(string $product)
    {
        return preg_match('/[0-9]+-[0-9]+$/', $product);
    }

    private function deleteOrderInstallments()
    {
        $this->transaction->order->orderInstallments()->delete();
    }
}
