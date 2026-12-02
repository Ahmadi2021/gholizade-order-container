<?php

namespace App\Http\Controllers\Api\V2\Admin\Order;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderState;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EnrollController extends Controller
{
    private Transaction $transaction;
    private $order;

    public function enrollOnForm(Request $request): JsonResponse
    {
        DB::beginTransaction();
        try {
            $this->storeTransaction($request);
            $this->storeOrder($request);
            $this->storeOrderItem($request);
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error($exception->getMessage());
            return response()->json(data: ['message' => 'خطا‌!‌درانجام عملیات', 'status' => 'error'], status: 422);
        }
        DB::commit();
        return response()->json(data: ['order_id' => $this->order->id]);
    }

    private function storeTransaction($request): void
    {
        $this->transaction = new Transaction();
        $this->transaction->user_id = $request->input('user_id');
        $this->transaction->description = "ثبت نام در فرم ";
        $this->transaction->price = 0;
        $this->transaction->concern = Transaction::GATEWAY;
        $this->transaction->is_success = 1;
        $this->transaction->is_verified = 1;
        $this->transaction->type = Transaction::DECREASE_TYPE;
        $this->transaction->by_user = $request->input('user_id');
        $this->transaction->save();
    }

    private function storeOrder($request): void
    {
        $this->order = new Order();
        $this->order->user_id = $request->input('user_id');
        $this->order->transport_price = 0;
        $this->order->total_price = 0;
        $this->order->tax = 0;
        $this->order->order_state_id = OrderState::DONE;
        $this->order->discount = 0;
        $this->order->reagent = 0;
        $this->order->payment_method = Order::PAYMENT_METHOD_MONEYBAG;
        $this->order->transaction_id = $this->transaction->id;
        $this->order->verified = 1;
        $this->order->is_installment = 0;
        $this->order->save();
    }

    private function storeOrderItem(Request $request): void
    {
        $orderItem = new OrderItem();
        $orderItem->user_id = $request->user_id;
        $orderItem->item_type = 'form_builder';
        $orderItem->item_id = $request->item_id;
        $orderItem->price = 0;
        $orderItem->discount = 0;
        $orderItem->order_id = $this->order->id;
        $orderItem->qty = 1;
        $orderItem->verified = 1;
        $orderItem->is_checkout = 1;
        $orderItem->is_installment = 0;
        $orderItem->save();
    }
}
