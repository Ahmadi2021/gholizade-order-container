<?php

namespace App\Http\Controllers\Api\V2\User\Order\OrderItem;

use App\Exceptions\LogException;
use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;

class OrderItemController extends Controller
{

    public function getRandomPurchasedOrderItem()
    {
        try {
            $purchasedItemsInfo = [];
            $days = OrderItem::LAST_ORDERS_DAY;
            $amount = OrderItem::AMOUNT_OF_RANDOM_ITEM;
            $orderItems = OrderItem::query()
                ->whereNotNull('order_id');

            $date = Carbon::now()->subDays($days)->startOfDay()->toDateTimeString();

            $purchasedItem = $orderItems->where('price', '>', 0)
                ->where('created_at', '>=', $date)
                ->where('verified', 1)
                ->take($amount)
                ->get();
            if ($purchasedItem->count() < $amount) {
                $remainItemCount = $amount - $purchasedItem->count();
                $freeItem = OrderItem::query()->where('price', 0)
                    ->whereNotIn('id', $purchasedItem->pluck('id'))
                    ->where('created_at', '>=', $date)
                    ->where('verified', 1)
                    ->take($remainItemCount)
                    ->get();
                $orderItems = $purchasedItem->merge($freeItem)->shuffle();

            } else {
                $orderItems = $purchasedItem->shuffle();
            }

            if ($orderItems->isNotEmpty()) {
                foreach ($orderItems as $orderItem) {
                    $purchasedItemsInfo[] = [
                        'name' => $orderItem->orders->user->name,
                        'post' => $orderItem->post?->title,
                        'url' => $orderItem->post?->getUrl(),
                    ];
                }
            }
            return response()->json(['data' => $purchasedItemsInfo]);
        } catch (Exception $exception) {
            LogException::makeLog($exception, 'خطا در دیافت سفارش ها اخیر');
            return response()->json(['status' => 'error', 'message' => 'error-in-getting-random-orderItems'], 422);
        }


    }

    public function getUserWithMaxPurchased(Request $request)
    {
        try {
            $userWithMaxPurchased = [];
            $userIds = $request->user_ids;
            foreach ($userIds as $userId) {
                $maxPurchased = OrderItem::query()
                    ->where('user_id', $userId)
                    ->where('verified', 1)
                    ->where('price', '>', 0)
                    ->max('price') ?? 0;

                $userWithMaxPurchased[$userId] = $maxPurchased;
            }
            return response()->json(['data' => $userWithMaxPurchased]);

        } catch (Exception $exception) {
            LogException::makeLog($exception, 'error getting-usersWithOverpriceProductCost');

        }

    }
}
