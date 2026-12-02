<?php

namespace App\Http\Controllers\Api\V2;

use App\Exceptions\LogException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreProductOrderRequest;
use App\Http\Requests\Order\TelegramCourse\TelegramCourseEnrollRequest;
use App\Http\Requests\Order\VerifyRequest;
use App\Jobs\FailedTransactionJob;
use App\Jobs\HandleReserveOrderJob;
use App\Jobs\LoggingCampaignJob;
use App\Jobs\ReduceMoneybagJob;
use App\Jobs\RemoveFromStockJob;
use App\Jobs\ReturnToMoneyBagJob;
use App\Jobs\ReturnToStockJob;
use App\Models\Bank;
use App\Models\Discount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemService;
use App\Models\OrderRate;
use App\Models\OrderState;
use App\Models\Transaction;
use App\Services\Mellat;
use App\Services\Saman;
use App\Services\Zarinpal;
use App\Traits\ProductTrait;
use App\Traits\SendNotificationTrait;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class OrderProductController extends Controller
{
    use ProductTrait, SendNotificationTrait;

    private Mellat|Saman|Zarinpal|string|null $gateway = null;
    private Order|Builder|Collection|null $order = null;
    private OrderItem|Builder|Collection|null $orderItem = null;
    private OrderItemService|Builder|Collection|null $orderItemService = null;
    private Transaction|Builder|Collection|null $transaction = null;

    private Bank|Builder|Collection|null $bank = null;
    private array $product = [];
    private int $profileId = 0;
    private int $paymentPrice = 0;
    private int $returnToStock = 0;
    private bool $orderComplete = false;
    private array|string|null $gatewayResult = null;

    public function storeOrder(StoreProductOrderRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            OrderItem::cleanCart($request);
            $this->product = $this->findProduct($request);
            $this->setUserId(userId: $request->user_id);
            if (empty($this->product))
                return response()->json(data: [
                    "status" => "error",
                    "message" => "متاسفانه در حال حاضر، امکان سفارش محصول " . $this->title . " وجود ندارد"
                ], status: 422);

            if ($request->package_id and in_array($this->getItemType(), OrderItem::PostPackage())) {
                $this->findStock(packageId: $request->package_id);
                if (!$this->checkStock(qty: $request->qty))
                    //TODO NOTIFY-superAdmin from insufficient stock
                    return response()->json(data: [
                        "status" => "error",
                        "message" => "در حال حاضر، موجودی محصول برای تعداد سفارش شما کافی نیست!"
                    ], status: 422);
            }

            $this->setOrder($request);

            if ($request->discount_code and !empty($request->discount_code)) {
                $this->calculateDiscount(order: $this->order, discountCode: $request->discount_code);
                if ($this->discountObject and $this->getDiscountValue() !== 0)
                    $this->addDiscountToOrder(tax: (int)$request->tax);
            }

            $this->addTaxToFactorPrice();

            $this->makeTransaction($request);

            if ($this->orderComplete) {
                $profile = $this->orderItem->makeProfile();
                DB::commit();
                $this->editUserRate($request->user_id);
                return response()->json(data: [
                    "status" => "success",
                    "message" => "سفارش با موفقیت ثبت شد",
                    'address' => env('FRONT_APP_URL', 'http://next.local') . '/profile/accounting',
                    "profile" => $profile,
                    "gateway" => Transaction::MONEYBAG,
                ]);
            }
            if ($request->payment_method)
                $this->findAvailableBank(paymentMethod: $request->payment_method);
            else
                $this->bank = Bank::getFirstBank();

            if (is_null($this->bank)) {
                DB::rollBack();
                return response()->json(data: [
                    "status" => "error",
                    "message" => "بانک انتخاب شده صحیح نیست"
                ], status: 422);
            }

            if ($this->bank->need_verification) {
                DB::commit();
                return response()->json(data: [
                    "status" => "success",
                    "message" => "سفارش موقتا ثبت شد. در صورتی که نیاز به ارسال مشخصات پرداخت می باشد از طریق پروفایل کاربری، قسمت پشتیبانی اطلاعات لازم را بارگزاری کنید."
                ]);
            }

            if (!$this->getGatewayUrl($request)) {
                DB::commit();
                return response()->json(data: ["status" => "error", "message" => "بروز خطا در اتصال به درگاه بانکی"], status: 422);
            }
            if (array_key_exists("status", $this->gatewayResult) and ($this->gatewayResult["status"] == "success")) {
                $this->removeFromStock();
                dispatch(new HandleReserveOrderJob(orderId: (int)$this->order->id))->delay($this->order::DELAY);
//                if (empty($this->profileId)) {
//                    $this->notifyUser(user: $request->user_id, title: Order::FAILED_ENROLL_PRODUCT_MESSAGE);
//                    dispatch(job: new ReturnToMoneyBagJob(userId: $request->user_id, amount: $this->order->total_price, orderItem: $this->orderItem));
//                    if (!empty($this->returnToStock))
//                        dispatch(job: new ReturnToStockJob(packageId: $this->orderItem->package_id, qty: $this->orderItem->qty));
//                    dispatch(job: new FailedTransactionJob(orderItem: $this->orderItem));
//                }
                DB::commit();
                return response()->json(data: [
                    "status" => "success",
                    "message" => "سفارش با موفقیت ثبت شد",
                    'address' => $this->gatewayResult["address"],
                    'order_id' => $this->order->id,
                    'moneybag' => ($request->payment_method == Order::PAYMENT_METHOD_MONEYBAG) ? $this->getUserMoneyBag() : 0,
                    'price' => $this->paymentPrice,
                    'gateway' => $this->bank->name,
                ], status: 201);
            } else {
                if ($this->order->discountObject()->exists())
                    $this->discount->changeUsage(qty: -1);
                DB::commit();
                return response()->json(data: ["status" => "error", "message" => "ثبت سفارش ناموفق"], status: 422);
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::error(message: "store-product-order:" . PHP_EOL . "Line:" . $e->getLine() . PHP_EOL . "Message:" . $e->getMessage() . PHP_EOL . "Code:" . $e->getCode() . PHP_EOL . "File:" . $e->getFile());
            return response()->json(data: ["status" => "error", "massage" => "بروز خطا در ثبت سفارش " . $this->product["title"], "data" => null], status: 422);
        }
    }

    public function verifyOrder(VerifyRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $this->order = Order::query()->find($request->order_id);
            if (is_null($this->order))
                return response()->json(data: ["status" => "error", "message" => 'خطا! تراکنش یافت نشد'], status: 422);

            if ($this->order->payment_method == Order::PAYMENT_METHOD_MONEYBAG) {
                $this->setUserId(userId: $request->user_id);
                $this->verifyingMoneyBag();
                if ($this->getUserMoneyBag() < $request->moneybag) {
                    dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag));
                    DB::commit();
                    return Response::json(['status' => 'error', 'message' => 'خطا! مبلغ کیف پول شما کمتر از مبلغ مورد نیاز برای انجام این تراکنش می باشد'], 422);
                }
            }

            if ($request->gateway == Bank::ZARINPAL_NAME) {
                $this->gateway = new Zarinpal(user: $request->user_id, type: Transaction::DIRECT_ORDER, factorId: $request->order_id);
                $this->gatewayResult = $this->gateway->verifyPayment(
                    [
                        'Authority' => $request->Authority,
                        'amount' => $request->price * 10
                    ]);
            }

            if ($request->gateway === Bank::SAMAN_NAME) {
                $this->gateway = new Saman(user: $request->user_id, type: Transaction::DIRECT_ORDER, factorId: $request->order_id);
                $this->gatewayResult = $this->gateway->verifyPayment(
                    [
                        'Authority' => $request->Authority,
                        'amount' => $request->price * 10,
                        'Status' => $request->Status,
                        'RefNum' => $request->RefNum
                    ]);
            }
            if ($request->gateway === Bank::MELLAT_NAME) {
                $this->gateway = new Mellat(user: $request->user_id, type: Transaction::DIRECT_ORDER, factorId: $request->order_id);
                if ($request->ResCode != 0) {
                    dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag));
                    return Response::json(['status' => 'error', 'message' => $this->gateway->getErrorMessage($request->ResCode)]);
                }
                $fields = ["orderId" => $request->order_id, 'SaleReferenceId' => $request->SaleReferenceId, 'refId' => $request->RefId];
                $this->gatewayResult = $this->gateway->verifyPayment($fields);
            }
            if (isset($this->gatewayResult)) {
                $ref_id = ($this->gatewayResult['ref_id'] ?? null);
                if ($this->gatewayResult['status'] == 'success') {
                    $this->verifyingOrder();
                    $this->transaction = Transaction::makeLog(data: [
                        "user_id" => $request->user_id,
                        "price" => $request->price,
                        "order_id" => $this->order->id,
                        "status" => $this->gatewayResult["status"],
                        "payment_method" => Transaction::GATEWAY,
                        "ref_id" => $ref_id,
                    ]);
                    $this->order->update(["transaction_id" => $this->transaction->id]);
                    dispatch(new ReduceMoneybagJob($request->user_id, $request->moneybag, $request->order_id));
                    $profile = $this->order->orderItems()->first()?->makeProfile();
                    DB::commit();
                    $this->editUserRate($request->user_id);
                    return response()->json(data: array_merge(["status" => "success", "profile" => $profile], $this->gatewayResult));
                } else {
                    dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag));
                    return Response::json(['status' => 'error', 'message' => $this->gatewayResult['message']]);
                }
            }
            return response()->json(status: SymfonyResponse::HTTP_NO_CONTENT);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error(message: "verify-order:" . PHP_EOL . "Line:" . $e->getLine() . PHP_EOL . "Message:" . $e->getMessage() . PHP_EOL . "Code:" . $e->getCode() . PHP_EOL . "File:" . $e->getFile());
            return response()->json(data: ["status" => "error", "massage" => "بروز خطا در تایید سفارش " . $this->product["title"], "data" => null], status: 422);
        }
    }

    private function setOrder(FormRequest $request)
    {
        $this->storeOrderItem($request);
        if ($request->service_items and is_array($request->service_items))
            $this->storeServiceItems(serviceItems: $this->product["service_items"]);
        $this->storeOrderAttributes($request);
    }

    private function storeOrderAttributes(FormRequest $request)
    {
        $this->order = new Order();
        $this->order->reagent = $this->getReagent();
        $this->order->user_id = $request->user_id;
        $this->order->total_price = $this->orderItem::getTotalPrice(orderItems: collect()->add($this->orderItem));
        $this->order->tax = $this->calculateTax(totalPrice: $this->order->total_price, tax: (int)$request->tax);
        $this->order->discount_id = null;
        $this->order->discount = 0;
        $this->order->order_state_id = OrderState::getStateBeforePayment();
        $this->order->transport_price = $this->getTransportPrice();
        $this->order->payment_method = $request->payment_method ?? Bank::getFirstBank()->getAttribute('name');
        $this->order->verified = false;
        $this->order->save();

        $this->paymentPrice = $this->order->total_price;

        $this->orderItem->order_id = $this->order->id;
        $this->orderItem->save();
    }

    private function storeOrderItem(FormRequest $request)
    {
        $this->orderItem = new OrderItem();
        $this->orderItem->item_type = $request->item_type;
        $this->orderItem->item_id = $request->item_id;
        $this->orderItem->package_id = $request->package_id;
        $this->orderItem->category_id = $request->category_id;
        $this->orderItem->discount = (array_key_exists("discount", $this->product["complete_price"]))
            ? $this->product["complete_price"]["discount"] : 0;
        $this->orderItem->price = $this->product["complete_price"]["price"];//- $this->orderItem->discount
        $this->orderItem->user_id = $request->user_id;
        $this->orderItem->order_id = null;
        $this->orderItem->qty = $request->qty ?? 1;
        $this->orderItem->verified = false;
        $this->orderItem->save();
    }

    private function storeServiceItems(array $serviceItems)
    {
        if (!empty($serviceItems))
            foreach ($serviceItems as $serviceItem) {
                $this->orderItemService = new OrderItemService();
                $this->orderItemService->order_item_id = $this->orderItem->id;
                $this->orderItemService->service_item_id = $serviceItem["id"];
                $this->orderItemService->service_type = $this->orderItem->item_type;
                $this->orderItemService->price = $serviceItem["price"] ?? 0;
                $this->orderItemService->save();
                if (array_key_exists("discount", $serviceItem) and !empty($serviceItem["discount"])) {
                    $this->orderItem->discount += $serviceItem["discount"];
                    $this->orderItem->save();
                }
            }
    }

    private function storeTransaction(array $data)
    {
        $this->transaction = new Transaction();
        $this->transaction->user_id = $this->getUserId();
        $this->transaction->description = $data["description"];
        $this->transaction->price = $this->order->total_price;
        $this->transaction->concern = $this->transaction::getRelatedConcern(paymentMethod: $data["payment_method"]);
        $this->transaction->is_success = false;
        $this->transaction->verified = false;
        $this->transaction->by_user = $this->getUserId();
        $this->transaction->type = $this->transaction::INCREASE_TYPE;
        $this->transaction->save();
        $this->order->update(['transaction_id' => $this->transaction->id]);
    }

    private function makeTransaction(StoreProductOrderRequest $request)
    {
        if ($request->payment_method == Order::PAYMENT_METHOD_MONEYBAG) {
            $this->verifyingMoneyBag();
            if ($this->balanceIsSufficient()) {
                $this->transaction = new Transaction();
                if ($this->transaction->paymentWithMoneybag(paymentPrice: $this->paymentPrice, userId: $this->getUserId())) {
                    $this->completeOrder();
                    $this->removeFromStock();
                    $this->orderComplete = true;
                }
            }
        }
    }

    private function storeMoneyBagTransaction()
    {

        $data = [
            "payment_method" => Order::PAYMENT_METHOD_MONEYBAG,
            "type" => Transaction::DECREASE_TYPE,
            "description" => "پرداخت سفارش " . $this->order->id,
        ];
        $this->storeTransaction(data: $data);
    }

    private function storeGatewayTransaction()
    {
        $data = [
            "type" => Transaction::INCREASE_TYPE,
            "payment_method" => Transaction::GATEWAY,
            "description" => "پرداخت سفارش " . $this->order->id,
        ];
        $this->storeTransaction(data: $data);
    }

    private function addDiscountToOrder(int $tax)
    {
        $this->order->discount = $this->getDiscountValue();
        $this->order->discount_id = $this->discountObject->id;
        $this->order->save();

        $this->order->tax = $this->calculateTax(totalPrice: ($this->order->total_price - $this->order->discount), tax: $tax);

        $this->paymentPrice = ($this->order->total_price - $this->order->discount);
        $this->discountObject->changeUsage(qty: +1);
    }

    private function balanceIsSufficient(): bool
    {
        return $this->order->total_price <= $this->getUserMoneyBag();
    }

    private function completeOrder()
    {
        $this->order->verified = true;
        $this->order->save();

        $this->orderItem->verified = true;
        $this->orderItem->order_id = $this->order->id;
        $this->orderItem->save();
        $this->transaction = Transaction::makeLog(data: [
            "user_id" => $this->getUserId(),
            "ref_id" => null,
            "price" => $this->paymentPrice,
            "order_id" => $this->order->id,
            "status" => "success",
            "payment_method" => Transaction::REDUCE_MONEYBAG,
        ]);
        $this->order->update(["transaction_id" => $this->transaction->id]);
    }

    private function removeFromStock()
    {
        if ($this->order->package_id and isset($this->stock) and $this->stock > 0) {
            dispatch(job: new RemoveFromStockJob(itemID: $this->orderItem->item_id, quantity: $this->orderItem->qty));
            $this->returnToStock += $this->orderItem->qty;
        }
    }

    private function findAvailableBank(string $paymentMethod)
    {
        if ($paymentMethod == Order::PAYMENT_METHOD_MONEYBAG)
            $this->bank = Bank::getFirstBank();
        else
            $this->bank = Bank::findBankByName(name: $paymentMethod);
    }

    private function getGatewayUrl(StoreProductOrderRequest $request): bool
    {
        if ($request->payment_method == Order::PAYMENT_METHOD_MONEYBAG) {
            $this->paymentPrice -= $this->getUserMoneyBag();
        }

        $this->gateway = match ($this->bank->name) {
            Bank::ZARINPAL_NAME => new Zarinpal(user: $this->getUserId(), type: Transaction::DIRECT_ORDER, factorId: $this->order->id),
            Bank::SAMAN_NAME => new Saman(user: $this->getUserId(), type: Transaction::DIRECT_ORDER, factorId: $this->order->id),
            Bank::MELLAT_NAME => new Mellat(user: $this->getUserId(), type: Transaction::DIRECT_ORDER, factorId: $this->order->id),
            default => ""
        };
        if (empty($this->gateway))
            return false;
        $this->gateway->setPrice(price: $this->paymentPrice * 10);//RIAL
        $this->gatewayResult = $this->gateway->sendRequest();
        return true;
    }

    private function addTaxToFactorPrice()
    {
        $this->paymentPrice += $this->order->tax;
        $this->order->total_price += $this->order->tax;
    }

    public function verifyingOrder()
    {
        $this->order->verified = true;
        $this->order->save();
        $this->order->orderItems()
            ->eachById(fn($orderItem) => $orderItem
                ->update(["verified" => true])
            );
    }

    public function editUserRate($userId)
    {
        $userRateIds = [];
        $rates = OrderRate::query()
            ->orderBy('order_count', 'asc')
            ->get();
        $totalScore = OrderItem::query()
            ->where('user_id', $userId)
            ->where('verified', 1)
            //    ->where('price', '>', 0)
            ->get()
            ->sum(fn($orderItem) => $orderItem->post->score ?? 0);
        $rateId = null;
        foreach ($rates as $rate) {
            if ($totalScore == $rate->order_count) {
                $rateId = $rate->id;
                break;
            } else if ($totalScore < $rate->order_count) {
                break;
            }
            $rateId = $rate->id;
        }
        $userRateIds[] =
            [
                'user_id' => $userId,
                'order_rate_id' => $rateId,
            ];
        $this->storeUserRateIds($userRateIds);
    }

    public function storeUserRateIds($userRateIds)
    {
        $response = Http::acceptJson()
            ->baseUrl(config('services.UserContainer.domainV2'))
            ->post('/rate/edit/users', ['userRateIds' => $userRateIds]);
        if (!$response->successful())
            return false;
        return $response->json();
    }

}
