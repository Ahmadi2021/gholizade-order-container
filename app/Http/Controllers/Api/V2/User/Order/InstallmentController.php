<?php

namespace App\Http\Controllers\Api\V2\User\Order;

use App\Exceptions\LogException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\installment\IndividualInstallmentPayRequest;
use App\Http\Requests\Order\installment\InstallmentOrderStoreRequest;
use App\Http\Resources\Order\Installment\UserInstallmentResource;
use App\Jobs\HandleReserveOrderJob;
use App\Jobs\LoggingCampaignJob;
use App\Jobs\ReduceMoneybagJob;
use App\Jobs\RemoveCampaignerJob;
use App\Models\Bank;
use App\Models\Order;
use App\Models\OrderInstallments;
use App\Models\OrderItem;
use App\Models\OrderRate;
use App\Models\OrderState;
use App\Models\Transaction;
use App\Services\Mellat;
use App\Services\Saman;
use App\Services\Zarinpal;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Morilog\Jalali\CalendarUtils;
use Morilog\Jalali\Jalalian;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class InstallmentController extends Controller
{

    private Order|Builder|EloquentCollection|null $order;

    private int $moneybag;
    private $orderPrice;
    private $firstInstallmentPrice;



    public function getPostInstallments($postId)
    {
        $installments = $this->getInstallments($postId);
        if ($installments['is_installment'] === false)
            return response()->json(['message' => 'این محصول قابلیت خرید اقساطی ندارد', 'status' => 'error'], 422);
        $installmentsArr = [];
        $afterDays = 0;
        foreach ($installments['installments']['installmentsPriceDays'] as $key => $item) {
            $afterDays += $item['day'];
            $installmentsArr[] = [
                'day' => Jalalian::now()->addDays($afterDays)->toDateString(),
                'price' => number_format($item['price'])
            ];
        }
        return response()->json(['data' => $installmentsArr, 'status' => 'success']);
    }

    public function getDirectPostInstallments($postId)
    {
        $installments = $this->getDirectInstallments($postId);
        if ($installments['is_installment'] === false)
            return response()->json(['message' => 'این محصول قابلیت خرید اقساطی ندارد', 'status' => 'error'], 422);
        $installmentsArr = [];
        $afterDays = 0;
        foreach ($installments['installments']['installmentsPriceDays'] as $key => $item) {
            $afterDays += $item['day'];
            $installmentsArr[] = [
                'day' => Jalalian::now()->addDays($afterDays)->toDateString(),
                'price' => number_format($item['price'])
            ];
        }
        return response()->json(['data' => $installmentsArr, 'status' => 'success']);
    }

    public function getInstallments($itemId)
    {
        $response = Http::acceptJson()
            ->baseUrl(config('services.ContentContainer.domainV2'))
            ->get('/admin/post/installment/' . $itemId);

        if (!$response->successful()) {
            Log::error('get installments', $response->json());
            return ['is_installment' => false];
        }

        return $response->json()['data'];
    }

    public function getDirectInstallments($itemId)
    {
        $response = Http::acceptJson()
            ->baseUrl(config('services.ContentContainer.domainV2'))
            ->get('/post/installment/' . $itemId);

        if (!$response->successful()) {
            Log::error('get installments', $response->json());
            return ['is_installment' => false];
        }

        return $response->json()['data'];
    }

    public function checkItemAlreadyPurchased($userId, $postId)
    {
        return OrderItem::query()
            ->where('user_id', $userId)
            ->where('item_id', $postId)
            ->where('verified', 1)
            ->exists();
    }

    public function storeInstallmentOrder(InstallmentOrderStoreRequest $request)
    {
        if ($this->checkItemAlreadyPurchased($request->user_id, $request->post_id))
            return response()->json(['status' => 'error', 'message' => 'این محصول از قبل خریداری شده']);

        $installmentsObj = $this->getPostInstallments($request->post_id);

        $installments = $this->changeToJsonDecode($installmentsObj);
        if ($installments->original->status === 'error')
            return response()->json(['message' => 'این محصول قابلیت خرید اقساطی ندارد', 'status' => 'error'], 422);
        $installments = $installments->original->data;
        $firstInstallmentTax = ($this->getTax() * $this->removeComma($installments[0]->price)) / 100;
        $this->firstInstallmentPrice = $this->removeComma($installments[0]->price) + $firstInstallmentTax;

        try {
            DB::beginTransaction();
            $order = new Order();
            $order->user_id = $request->user_id;
            $order->is_installment = 1;
            $order->discount = 0;
            $order->transport_price = 0;
            $order->order_state_id = OrderState::DONE;

            $this->orderPrice = $this->getTotalPrice($installments);
            $order->total_price = $this->orderPrice;
            $order->tax = ($this->getTax() * $this->orderPrice) / 100;

            if (!$request->payment_method)
                $request->payment_method = Bank::query()->where('status', 'active')->where('name', Order::PAYMENT_METHOD_MONEYBAG)->first()->name;

            if ($request->payment_method == Order::PAYMENT_METHOD_MONEYBAG)
                $bank = Bank::query()->where('status', 'active')->where('name', 'MONEY BAG')->first();
            else
                $bank = Bank::query()->where('name', $request->payment_method)->first();


            if (!$bank)
                return Response::json(['status' => 'error', 'message' => 'بانک انتخاب شده صحیح نیست'], 422);
            $order->payment_method = $bank->name;

//            if ($bank->need_verification) {
//                $order->verified = Order::NOT_VERIFIED;
//                $order->save();
//                return response()->json(data: ["status" => "success", "message" => "سفارش موقتا ثبت شد. در صورتی که نیاز به ارسال مشخصات پرداخت می باشد از طریق پروفایل کاربری، قسمت پشتیبانی اطلاعات لازم را بارگزاری کنید."], status: 201);
//            }

            $order->verified = Order::NOT_VERIFIED;
            $result = $order->save();
            $this->order = $order;

            //Store OrderItem
            $orderItem = $this->storeOrderItem($request->post_id);

            if ($request->payment_method == Order::PAYMENT_METHOD_MONEYBAG) {

                if ($this->checkUserHasEnoughCredit($request, $order, $orderItem)) {
                    $this->storeInstallments($installments, $order->id, $order->user_id, 1, 'success', Order::PAYMENT_METHOD_MONEYBAG);
                    $this->storeProductCampaign(order: $order, orderItem: $orderItem);
                    $this->editUserRate($order->user_id);
                    DB::commit();
                    return response()->json(data: ["status" => "success", "message" => "سفارش با موفقیت ثبت شد", 'address' => env('FRONT_APP_URL', 'http://next.local') . '/profile/accounting'], status: 202);
                } elseif ($this->moneybag == 0)
                    return Response::json(['status' => 'error', 'message' => 'موجودی کیف پول خالی است!'], 422);

                $this->firstInstallmentPrice = $this->moneybagDifference();
            }

            if ($result) {
                $location = $this->getGatewayUrl($bank->name, $request->user_id, $this->firstInstallmentPrice, $this->order->id);
                DB::commit();
                return response()->json(data: [
                    "status" => "success",
                    "message" => "سفارش با موفقیت ثبت شد",
                    'address' => $location,
                    'order_id' => $order->id,
                    'moneybag' => ($request->payment_method == Order::PAYMENT_METHOD_MONEYBAG) ? $this->moneybag : 0,
                    'price' => $this->firstInstallmentPrice,
                    'gateway' => $bank->name,
                    'installments' => $installments,

                ], status: 201);
            }


        } catch (Exception $e) {
            DB::rollBack();
            Log::error(message: "store-product-order:" . PHP_EOL . "Line:" . $e->getLine() . PHP_EOL . "Message:" . $e->getMessage() . PHP_EOL . "Code:" . $e->getCode() . PHP_EOL . "File:" . $e->getFile());
            return response()->json(data: ["status" => "error", "massage" => "بروز خطا در ثبت سفارش ", "data" => null], status: 422);
        }

    }

    public function removeComma($price)
    {
        return str_replace(',', '', $price);

    }

    public function changeToJsonDecode($installmentsObj)
    {
        $encodeInstallment = json_encode($installmentsObj);
        return json_decode($encodeInstallment);
    }

    public function storeOrderItem($postId)
    {
        $post = $this->getProductInfo($postId);
//        if(!$post)
//            return response()->json(['message'=> 'محصول دریافت نشد','status' => 'error'], 422);
        $orderItem = new OrderItem();
        $orderItem->order_id = $this->order->id;
        $orderItem->user_id = $this->order->user_id;
        $orderItem->price = $this->orderPrice;
        $orderItem->item_id = $post['id'];
        $orderItem->is_installment = 1;
        $orderItem->is_checkout = 0;
        $orderItem->item_type = $post['item_type'];
        $orderItem->verified = false;
        $orderItem->save();
        return $orderItem;

    }

    private function getTotalPrice($installments)
    {
        $totalPrice = 0;
        if (!empty($installments)) {
            foreach ($installments as $installment) {
                $totalPrice += str_replace(',', '', $installment->price);
            }
        }
        return $totalPrice;
    }


    private function getProductInfo($itemId)
    {
        $baseUrl = config('services.ContentContainer.domain');
        $response = Http::post($baseUrl . "/getPostInfo", [
            'item_id' => $itemId
        ]);
        if (!$response->successful()) {
            return false;
        }
        return $response->json(['data']);
    }

    public function getTax()
    {
        $baseUrl = config('services.ContentContainer.domain');
        $response = Http::post($baseUrl . "/getOption", ['option_name' => Order::TAX]);
        if (!$response->successful()) {
            return false;
        }
        return $response->json(['data']);
    }

    public function getGatewayUrl(Bank $bank, $user_id, $price, $order_id)
    {
        if ($bank->name == "ZARINPAL") {
            $gateway = new Zarinpal($user_id, Transaction::DIRECT_INSTALLMENT_ORDER, $order_id);
        }
        if ($bank->name === 'SAMAN') {
            $gateway = new Saman($user_id, Transaction::DIRECT_INSTALLMENT_ORDER, $order_id);
        }
        if ($bank->name === 'MELLAT') {
            $gateway = new Mellat($user_id, Transaction::DIRECT_INSTALLMENT_ORDER, $order_id);
        }

        $gateway->setPrice($price * 10);
        $result = $gateway->sendRequest();
        if ($result['status'] == 'success')
            return $result['address'];
    }


    private function checkUserHasEnoughCredit($request, Order &$order, OrderItem|Collection $orderItem): bool
    {
        if ($this->checkBalanceMoneyBag($request->user_id)) {
            $order->verified = Order::VERIFIED;
            $order->save();
            $this->order = $order;
            $this->setOrderIDAndVerified($order, $orderItem);
            return true;

        }
        return false;
    }


    private function checkBalanceMoneyBag(int $user_id): bool
    {
        $moneybag = $this->getUserMoneyBagBalance($user_id);
        if ($moneybag !== false) {
            $this->moneybag = $moneybag->balance;
            return $this->moneybag >= ($this->firstInstallmentPrice);
        }
        return false;
    }


    public function getUserMoneyBagBalance($userID): mixed
    {
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/moneybag/balance", data: ["user_id" => $userID]);
        if (!$response->successful())
            Log::error($response->status(), [$response->body()]);
        return $response->ok() ? $response->object() : false;
    }

    private function setOrderIDAndVerified(Order $order, OrderItem|EloquentCollection $orderItem): void
    {
        $orderItem->order_id = $order->id;
        $orderItem->verified = OrderItem::VERIFIED;
        $orderItem->save();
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

    private function moneybagDifference(): float|int
    {
        return $this->firstInstallmentPrice - $this->moneybag;
    }

    private function storeProductCampaign(?Order $order, mixed $orderItem)
    {
        if ($order->verified && ($orderItem->item_type == OrderItem::VIRTUAL)) {
            dispatch(new LoggingCampaignJob(userID: $orderItem->user_id, postID: $orderItem->item_id, postType: OrderItem::VIRTUAL, eventType: "buy", eventValue: true));
        }
    }

    // Verify Payment
    public function verifyPayment(Request $request)
    {
        $this->order = Order::query()->find($request->order_id);
        if (is_null($this->order))
            return Response::json(['status' => 'error', 'message' => 'خطا! تراکنش یافت نشد'], 422);

        if ($this->order->payment_method == Order::PAYMENT_METHOD_MONEYBAG) {
            $moneybag = $this->getUserMoneyBagBalance($request->user_id);
            if (($moneybag === false) || ($moneybag->balance < $request->moneybag)) {
                dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag, $request->installments));
                return Response::json(['status' => 'error', 'message' => 'خطا! مبلغ کیف پول شما کمتر از مبلغ مورد نیاز برای انجام این تراکنش می باشد'], 422);
            }
        }
        if ($request->gateway == 'ZARINPAL') {
            $zarinpal = new Zarinpal($request->user_id, Transaction::DIRECT_INSTALLMENT_ORDER, $request->order_id);
            $result = $zarinpal->verifyPayment(['Authority' => $request->Authority, 'amount' => $request->price * 10]);
            $ref_id = ($result['ref_id'] ?? null);
            if ($result['status'] == 'success') {
                $this->verifyOrder($request->order_id);
                $this->storeInstallments($this->changeToJsonDecode($request->installments), $request->order_id, $request->user_id, $ref_id, 'success', "gateway");
                $this->editUserRate($request->user_id);
                if ($this->order->payment_method == Order::PAYMENT_METHOD_MONEYBAG)
                    dispatch(new ReduceMoneybagJob($request->user_id, $request->moneybag, $request->order_id));

                dispatch(new RemoveCampaignerJob($request->user_id));
                $this->storeProductCampaign(order: $this->order, orderItem: $this->order->orderItems);
                return Response::json($result);
            } else {
                dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag, $request->installments));
                return Response::json(['status' => 'error', 'message' => $result['message']]);
            }
        }

        if ($request->gateway === "SAMAN") {
            $saman = new Saman($request->user_id, Transaction::DIRECT_INSTALLMENT_ORDER, $request->order_id);
            $result = $saman->verifyPayment(['Authority' => $request->Authority, 'amount' => $request->price * 10, 'Status' => $request->Status, 'RefNum' => $request->RefNum]);
            $ref_id = ($result['ref_id'] ?? null);
            if ($result['status'] == 'success') {
                $this->verifyOrder($request->order_id);
                $this->storeInstallments($this->changeToJsonDecode($request->installments), $request->order_id, $request->user_id, $ref_id, 'success', "gateway");
                $this->editUserRate($request->user_id);
                if ($this->order->payment_method == Order::PAYMENT_METHOD_MONEYBAG)
                    dispatch(new ReduceMoneybagJob($request->user_id, $request->moneybag, $request->order_id));
                dispatch(new RemoveCampaignerJob($request->user_id));
                $this->storeProductCampaign(order: $this->order, orderItem: $this->order->orderItems);
                return Response::json($result);
            } else {
                dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag, $request->installments));
                return Response::json(['status' => 'error', 'message' => $result['message']]);
            }
        }
        if ($request->gateway === "MELLAT") {
            $mellat = new Mellat($request->user_id, Transaction::DIRECT_INSTALLMENT_ORDER, $request->order_id);
            if ($request->ResCode != 0) {
                dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag, $request->installments));
                return Response::json(['status' => 'error', 'message' => $mellat->getErrorMessage($request->ResCode)]);
            }
            $fields = ["orderId" => $request->order_id, 'SaleReferenceId' => $request->SaleReferenceId, 'refId' => $request->RefId];

            $result = $mellat->verifyPayment($fields);
            $ref_id = ($result['ref_id'] ?? null);
            if ($result['status'] == 'success') {
                $this->verifyOrder($request->order_id);
                $this->storeInstallments($this->changeToJsonDecode($request->installments), $request->order_id, $request->user_id, $ref_id, 'success', "gateway");
                $this->editUserRate($request->user_id);
                if ($this->order->payment_method == Order::PAYMENT_METHOD_MONEYBAG)
                    dispatch(new ReduceMoneybagJob($request->user_id, $request->moneybag, $request->order_id));
                dispatch(new RemoveCampaignerJob($request->user_id));
                $this->storeProductCampaign(order: $this->order, orderItem: $this->order->orderItems);
                return Response::json($result);
            } else {
                dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag, $request->installments));
                return Response::json(['status' => 'error', 'message' => $result['message']]);
            }
        }

    }


    private function verifyOrder($order_id)
    {
        $order = Order::query()->find($order_id);
        $order->verified = 1;
        $order->save();

        foreach ($order->orderItems as $item) {
            $item->verified = 1;
            $item->save();
        }
        $this->editUserRate($order->user_id);
    }

    private function storeTransactionLog($user_id, $price, $order, $status, $paymentMethod, $ref_id = "")
    {
        $transaction = new Transaction();
        $transaction->user_id = $user_id;
        $transaction->price = $price;
        $transaction->description = "پرداخت قسط اول " . $order;
        $transaction->is_success = $status == 'success';
        $transaction->is_verified = 1;
        $transaction->concern = $paymentMethod;
        $transaction->transaction_id = $ref_id;
        $transaction->type = "increase";
        $transaction->by_user = $user_id;
        $transaction->save();
        if ($paymentMethod == "reduce_moneybag") {
            $transaction->type = "decrease";
            $transaction->save();
        }
        $this->order->update(["transaction_id" => $transaction->id]);
        return $transaction;
    }

    public function storeInstallments($installments, $orderId, $userId, $ref_id, $status, $paymentMethod)
    {
        $first = true;
        foreach ($installments as $key => $item) {
            $tax = ($this->getTax() * $this->removeComma($item->price)) / 100;
            $installment = new OrderInstallments();
            $installment->price = $this->removeComma($item->price) + $tax;
            $installment->payment_date = CalendarUtils::createCarbonFromFormat('Y/m/d', $item->day)->toDateString();
            $installment->transaction_code = $ref_id;
            $installment->order_id = $orderId;
            if ($first) {
                $installment->status = 1;
                $transaction = $this->storeTransactionLog($userId, $installment->price, $orderId, $status, $paymentMethod, $ref_id);
                $installment->transaction_id = $transaction->id;
                dispatch(new ReduceMoneybagJob($userId, $installment->price, $orderId));
                $first = false;
            } else {
                $installment->status = 0;
                $installment->transaction_id = null;
            }
            $installment->save();
        }

    }

    public function fetchAllInstallments(Request $request): JsonResponse|AnonymousResourceCollection
    {
        try {
            $userInstallments = OrderInstallments::query()
                ->join('orders', 'order_installments.order_id', '=', 'orders.id')
                ->where('orders.user_id', $request->input('user_id'))
                ->where('orders.verified', 1)
                ->where('orders.is_installment', 1)
                ->orderBy('order_installments.payment_date')
                ->select(['order_installments.*'])
                ->get()
            ;
            return UserInstallmentResource::collection($userInstallments);
        } catch (Exception $e) {
            LogException::makeLog($e, 'fetch user installments by user:' . $request->input('user_id'));
            return response()->json(
                data: ['status' => 'error', 'message' => 'بروز خطا در دریافت اقساط'],
                status: SymfonyResponse::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

}
