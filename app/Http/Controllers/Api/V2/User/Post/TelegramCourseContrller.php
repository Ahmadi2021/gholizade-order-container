<?php

namespace App\Http\Controllers\Api\V2\User\Post;

use App\Exceptions\LogException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\TelegramCourse\TelegramCourseEnrollRequest;
use App\Jobs\LoggingCampaignJob;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderState;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TelegramCourseContrller extends Controller
{

    public function telegramCourseEnroll(TelegramCourseEnrollRequest $request)
    {
        try {
            DB::beginTransaction();

            $orderItem = OrderItem::query()
                ->where('user_id', $request->user_id)
                ->where('item_id', $request->post_id)
                ->exists();
            if ($orderItem)
                return response()->json(['status' => 'error' ,'message' => 'این محصول قبلا خریداری شده'], 422);
            $this->storeTelegramCourseTransaction($request);
            $this->storeTelegramCourseOrder($request);
            $this->storeTelegramCourseOrderItem($request);
            dispatch(new LoggingCampaignJob(userID: $request->user_id, postID: $request->post_id, postType: OrderItem::TELEGRAM_COURSE, eventType: "buy", eventValue: true));
            DB::commit();
            return response()->json(['status' => 'success','message'=>'با موفقیت ایجاد شد'], 200);
        } catch (Exception $exception) {
            DB::rollBack();
            LogException::makeLog($exception, 'error in  telegram course enroll store');
        }
    }

    private function storeTelegramCourseOrder($request)
    {
        $this->order = new Order();
        $this->order->user_id = $request->user_id;
        $this->order->total_price = 0;
        $this->order->tax = 0;
        $this->order->discount = 0;
        $this->order->order_state_id = OrderState::DONE;
        $this->order->transport_price = 0;
        $this->order->payment_method = Transaction::MONEYBAG;
        $this->order->verified = true;
        $this->order->transaction_id = $this->transaction->id;
        $this->order->save();
    }

    private function storeTelegramCourseTransaction($request)
    {
        $this->transaction = new Transaction();
        $this->transaction->user_id = $request->user_id;
        $this->transaction->description = 'ثبت نام دوره تلگرامی';
        $this->transaction->price = 0;
        $this->transaction->concern = Transaction::CASH;
        $this->transaction->is_success = 1;
        $this->transaction->is_verified = 1;
        $this->transaction->by_user = $request->user_id;
        $this->transaction->type = Transaction::DECREASE_TYPE;
        $this->transaction->save();
    }

    private function storeTelegramCourseOrderItem($request)
    {
        $this->orderItem = new OrderItem();
        $this->orderItem->item_type = Order::TELEGRAM_COURSE;
        $this->orderItem->item_id = $request->post_id;
        $this->orderItem->discount = 0;
        $this->orderItem->price = 0;
        $this->orderItem->user_id = $request->user_id;
        $this->orderItem->order_id = $this->order->id;
        $this->orderItem->qty = 1;
        $this->orderItem->verified = true;
        $this->orderItem->is_checkout = true;
        $this->orderItem->is_installment = false;
        $this->orderItem->save();
    }
}
