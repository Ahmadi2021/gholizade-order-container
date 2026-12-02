<?php

namespace App\Http\Controllers\Api\V2\User\Order;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\installment\IndividualInstallmentPayRequest;
use App\Jobs\HandleReserveOrderJob;
use App\Models\Bank;
use App\Models\Order;
use App\Models\OrderInstallments;
use App\Models\Transaction;
use App\Services\Mellat;
use App\Services\Saman;
use App\Services\Zarinpal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class InstallmentIndividualPaymentController extends Controller
{
    private $installment;

    public function individualPay(IndividualInstallmentPayRequest $request)
    {
        $userId = $request->user_id;
        $installment = OrderInstallments::query()
            ->where('id', $request->order_installment_id)
            ->whereHas('order', function ($query) use ($userId) {
                $query->where('user_id', $userId);
            })
            ->first();
        if (!$installment)
            return response()->json(['status', 'error', 'message', 'قسط دریافت نشد'], 422);
        $this->installment = $installment;
        if ($this->installment->status == 1)
            return response()->json(['status' => 'error', 'message' => 'این قسط قبلا پرداخت شده است']);

        if ($request->payment_method == Order::PAYMENT_METHOD_MONEYBAG)
            return response()->json(['status' => 'error', 'message' => 'این روش پرداخت  راه اندازی نشده']);

        $bank = Bank::query()
            ->where('name', $request->payment_method)
            ->where('status', 'active')
            ->first();
        if (!$bank)
            return response()->json(['status' => 'error', 'message' => 'روش پرداخت  نامعتبر است']);

        $location = $this->getGatewayUrl($bank, $request->user_id, $this->installment->price, $this->installment->id);

        return response()->json(data: [
            "status" => "success",
            "message" => "درخواست پرداخت شما با موفقیت ذخیره شد",
            'data' => ['address' => $location],
            'order_installment_id' => $this->installment->id,
            'moneybag' => 0,
            'price' => $this->installment->price,
            'gateway' => $bank->name,

        ], status: 201);
    }

    public function verifyIndividualPay(Request $request)
    {
        $this->installment = OrderInstallments::query()->find($request->order_installment_id);
        if (!$this->installment)
            return response()->json(['status' => 'error', 'message' => 'قسط یافت نشد'], 422);
        if ($request->gateway == 'ZARINPAL') {
            $zarinpal = new Zarinpal($request->user_id, Order::INDIVIDUAL_INSTALLMENT_PAY, $this->installment->id);
            $result = $zarinpal->verifyPayment(['Authority' => $request->Authority, 'amount' => $request->price * 10]);
            if ($result['status'] == 'success') {
                $installment = $this->setInstallmentAsVerified($request->order_installment_id);
                $this->setCheckoutIfAllInstallmentsPayed($installment);
                $this->storeTransactionLog($request->user_id, $installment, $result['status'], 'gateway');
            } else {
                return Response::json(['status' => 'error', 'message' => $result['message']]);
            }
        }
        if ($request->gateway === "SAMAN") {
            $saman = new Saman($request->user_id, Order::INDIVIDUAL_INSTALLMENT_PAY, $this->installment->id);
            $result = $saman->verifyPayment(['Authority' => $request->Authority, 'amount' => $request->price * 10, 'Status' => $request->Status, 'RefNum' => $request->RefNum]);
            if ($result['status'] == 'success') {
                $installment = $this->setInstallmentAsVerified($request->order_installment_id);
                $this->setCheckoutIfAllInstallmentsPayed($installment);
                $this->storeTransactionLog($request->user_id, $installment, $result['status'], 'gateway');
                return Response::json($result);
            } else {
                return Response::json(['status' => 'error', 'message' => $result['message']]);
            }
        }

        if ($request->gateway === "MELLAT") {
            $mellat = new Mellat($request->user_id, Order::INDIVIDUAL_INSTALLMENT_PAY, $this->installment->id);

            $fields = [
                "orderId" => $this->installment->id,
                'SaleReferenceId' => $request->SaleReferenceId,
                'refId' => $request->RefId
            ];

            $result = $mellat->verifyPayment($fields);

            if ($result['status'] == 'success') {
                $installment = $this->setInstallmentAsVerified($request->order_installment_id);
                $this->setCheckoutIfAllInstallmentsPayed($installment);
                $this->storeTransactionLog($request->user_id, $installment, $result['status'], 'gateway');
                return Response::json($result);
            } else {
                return Response::json(['status' => 'error', 'message' => $result['message']]);
            }
        }

    }

    public function setInstallmentAsVerified($id): OrderInstallments
    {
        $installment = OrderInstallments::query()->find($id);
        $installment->status = 1;
        $installment->save();

        return $installment;
    }


    private function storeTransactionLog($user_id, $installment, $status, $paymentMethod)
    {
        $installmentNum = OrderInstallments::query()
                ->where('order_id', $installment->order_id)
                ->pluck('id')
                ->search($installment->id) + 1;
        $transaction = new Transaction();
        $transaction->user_id = $user_id;
        $transaction->price = $installment->price;
        $transaction->description = "پرداخت قسط " . $installmentNum . ' سفارش شماره ' . $installment->order_id;
        $transaction->is_success = $status == 'success';
        $transaction->is_verified = 1;
        $transaction->concern = $paymentMethod;
        $transaction->type = "increase";
        $transaction->by_user = $user_id;
        $transaction->save();
        if ($paymentMethod == "reduce_moneybag") {
            $transaction->type = "decrease";
            $transaction->save();
        }
        $installment->transaction_id = $transaction->id;
        $installment->save();
        return $transaction;
    }


    public function getGatewayUrl(Bank $bank, $user_id, $price, $order_id)
    {
        if ($bank->name == "ZARINPAL") {
            $gateway = new Zarinpal($user_id, Order::INDIVIDUAL_INSTALLMENT_PAY, $order_id);
        }
        if ($bank->name === 'SAMAN') {
            $gateway = new Saman($user_id, Order::INDIVIDUAL_INSTALLMENT_PAY, $order_id);
        }
        if ($bank->name === 'MELLAT') {
            $gateway = new Mellat($user_id, Order::INDIVIDUAL_INSTALLMENT_PAY, $order_id);
        }

        $gateway->setPrice($price * 10);
        $result = $gateway->sendRequest();
        if ($result['status'] == 'success')
            return $result['address'];
    }

    private function setCheckoutIfAllInstallmentsPayed(OrderInstallments $installment)
    {
        $orderId = $installment->order_id;
        if (OrderInstallments::query()->where('order_id', $orderId)->where('status', 0)->exists())
            return;
        $order = $installment->order;
        foreach ($order->orderItems as $orderItem) {
            $orderItem->is_checkout = 1;
            $orderItem->save();
        }
    }
}
