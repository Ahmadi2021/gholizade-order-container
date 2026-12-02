<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\OrderItem;
use App\Models\OrderState;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function getMyInProgressProducts(Request $request): AnonymousResourceCollection
    {
        $inProgressStates = OrderState::query()->where('in_progress', 1)->pluck('id')->toArray();
        $orders = OrderItem::query()
            ->select('order_items.*')
            ->where('item_type', 'physical_product')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.verified', 1)
            ->where('order_items.user_id', $request->user_id)
            ->whereIn('orders.order_state_id', $inProgressStates)
            ->latest()
            ->get();
        return ProductResource::collection($orders);
    }

    public function getMyReadyProducts(Request $request): AnonymousResourceCollection
    {
        $inProgressStates = OrderState::query()->where('ready', 1)->pluck('id')->toArray();
        $orders = OrderItem::query()
            ->select('order_items.*')
            ->where('item_type', 'physical_product')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.verified', 1)
            ->where('order_items.user_id', $request->user_id)
            ->whereIn('orders.order_state_id', $inProgressStates)
            ->latest()
            ->get();
        return ProductResource::collection($orders);
    }
}
