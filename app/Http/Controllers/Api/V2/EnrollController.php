<?php

namespace App\Http\Controllers\Api\V2;

use App\Exceptions\LogException;
use App\Http\Requests\Enroll\ProfileLandingRequest;
use App\Jobs\LoggingCampaignJob;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderState;
use App\Models\Transaction;
use Exception;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnrollController extends Controller
{
    private Transaction|Builder|Collection|null $transaction = null;
    private Order|Builder|Collection|null $order = null;
    private OrderItem|Builder|Collection|null $orderItem = null;

    public function enrollProfileLanding(ProfileLandingRequest $request): JsonResponse
    {
        try {
            if ($this->userEnrolledBefore($request))
                return response()->json(
                    data: ['status' => 'success', 'message' => 'ویرایش پروفایل از قبل انجام شده است'],
                    status: Response::HTTP_UNPROCESSABLE_ENTITY
                );
            DB::beginTransaction();
            $this->makeTransaction($request);
            $this->makeOrder($request);
            $this->makeOrderItems($request);
            DB::commit();
            return response()->json(
                data: ['status' => 'success', 'message' => 'عملیات با موفقیت انجام شد'],
                status: Response::HTTP_CREATED
            );
        } catch (Exception $e) {
            DB::rollBack();
            LogException::makeLog($e, 'enroll profile landing by user:' . $request->input('user_id'));
            return response()->json(
                data: ['status' => 'error', 'message' => 'بروز خطا در ویرایش پروفایل'],
                status: Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    private function userEnrolledBefore(FormRequest $request): bool
    {
        return OrderItem::query()
            ->where('user_id', $request->input('user_id'))
            ->where('item_type', OrderItem::PROFILE_LANDING)
            ->where('item_id', $request->input('item_id'))
            ->where('verified', true)
            ->whereNotNull('order_id')
            ->exists();
    }

    private function makeTransaction(FormRequest $request)
    {
        $this->transaction = new Transaction();
        $this->transaction->price = Order::FREE;
        $this->transaction->user_id = $request->input('user_id');
        $this->transaction->description = Transaction::$landingProfileDescription;
        $this->transaction->by_user = $request->input('user_id');
        $this->transaction->concern = Transaction::CASH;
        $this->transaction->type = Transaction::INCREASE_TYPE;
        $this->transaction->is_verified = true;
        $this->transaction->is_success = true;
        $this->transaction->save();
    }

    private function makeOrder(FormRequest $request)
    {
        $this->order = new Order();
        $this->order->transaction_id = $this->transaction->id;
        $this->order->user_id = $request->input('user_id');
        $this->order->transport_price = Order::FREE;
        $this->order->verified = true;
        $this->order->total_price = Order::FREE;
        $this->order->tax = Order::FREE;
        $this->order->order_state_id = OrderState::DONE;
        $this->order->discount = Order::FREE;
        $this->order->payment_method = Order::PAYMENT_METHOD_CASH;
        $this->order->save();
    }

    private function makeOrderItems(ProfileLandingRequest $request)
    {
        $this->orderItem = new OrderItem();
        $this->orderItem->order_id = $this->order->id;
        $this->orderItem->item_id = $request->input('item_id');
        $this->orderItem->item_type = OrderItem::PROFILE_LANDING;
        $this->orderItem->price = Order::FREE;
        $this->orderItem->discount = Order::FREE;
        $this->orderItem->user_id = $request->input('user_id');
        $this->orderItem->verified = true;
        $this->orderItem->save();
    }
}
