<?php

namespace App\Http\Controllers\Api\V2\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\MakeGiftOrdersRequest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderState;
use App\Models\Transaction;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    private Order|Builder|Collection|null $order = null;
    private OrderItem|Builder|Collection|null $orderItem = null;
    private Transaction|Builder|Collection|null $transaction = null;

    public function makeGiftOrders(MakeGiftOrdersRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            foreach ($request->user_ids as $userId) {
                $this->storeTransactions(request: $request, userId: $userId);
                $this->storeOrders(userId: $userId);
                $this->storeOrderItems(request: $request, userId: $userId);
            }
            DB::commit();
            return response()->json(data: ["status" => "success", "message" => "سفارش های رایگان با موفقیت ذخیره شد"], status: 201);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error(
                message: "make-gift-orders:" .
                "Line:" . $e->getLine() . PHP_EOL .
                "Message:" . $e->getMessage() . PHP_EOL .
                "Code:" . $e->getCode() . PHP_EOL .
                "File:" . $e->getFile());
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در ذخیره سفارش های رایگان"], status: 422);
        }
    }

    private function storeTransactions(FormRequest $request, int $userId)
    {
        $this->transaction = new Transaction();
        $this->transaction->user_id = $userId;
        $this->transaction->description = $request->description;
        $this->transaction->price = 0;
        $this->transaction->concern = $this->transaction::GIFT;
        $this->transaction->is_success = true;
        $this->transaction->is_verified = true;
        $this->transaction->type = $this->transaction::INCREASE_TYPE;
        $this->transaction->by_user = $request->by_user;
        $this->transaction->save();
    }

    private function storeOrders(int $userId)
    {
        $this->order = new Order();
        $this->order->user_id = $userId;
        $this->order->transport_price = $this->order::FREE;
        $this->order->total_price = $this->order::FREE;
        $this->order->tax = $this->order::FREE;
        $this->order->order_state_id = OrderState::getOrderState(OrderState::DONE);
        $this->order->payment_method = $this->order::PAYMENT_METHOD_MONEYBAG;
        $this->order->transaction_id = $this->transaction->id;
        $this->order->verified = true;
        $this->order->save();
    }

    private function storeOrderItems(FormRequest $request, int $userId)
    {
        $this->orderItem = new OrderItem();
        $this->orderItem->item_type = $request->item_type;
        $this->orderItem->item_id = $request->item_id;
        $this->orderItem->price = $this->order::FREE;
        $this->orderItem->user_id = $userId;
        $this->orderItem->order_id = $this->order->id;
        $this->orderItem->qty = $request->qty;
        $this->orderItem->verified = true;
        $this->orderItem->save();
    }

    public function anyoneOrderTheProduct(Request $request): JsonResponse
    {
        try {
            $result = OrderItem::query()->verified()->where('item_id', $request->id)->exists();
            return response()->json(['status' => 'success', 'data' => $result]);
        } catch (Exception $e) {
            Log::error($e->getTraceAsString());
            return response()->json(data: ['status' => 'error', 'message' => 'بروز خطا در بررسی سفارشات محصول'], status: 422);
        }
    }
}
