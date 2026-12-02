<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProductController;
use App\Http\Resources\CartItemResource;
use App\Jobs\CheckReleasedCartsJob;
use App\Jobs\ProductExistJob;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemService;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;

class CartController extends Controller
{
    private int $stockQuantity = 0;
    private OrderItemService|Builder|Collection|null $service = null;

    /**
     * Check the cart include virtual product or not
     * @param OrderItem $orderItem
     * @param $userId
     * @param $itemId
     * @return bool
     */
    private function virtualCourseExistsInCart(OrderItem $orderItem, $userId, $itemId): bool
    {
        return $orderItem::query()->where('user_id', $userId)->whereNull('order_id')->sameItem(itemID: $itemId, itemType: $orderItem::VIRTUAL)->count() > 0;
    }

    private function virtualCourseExistsInOrders(OrderItem $orderItem, $userId, $itemId): bool
    {
        return $orderItem::query()->where('user_id', $userId)->where('verified', 1)->sameItem(itemID: $itemId, itemType: $orderItem::VIRTUAL)->count() > 0;
    }

    private function virtualCourseOrderedByOperator(OrderItem $orderItem, $userId, $itemId): bool
    {
        return OrderItem::query()->where('user_id', $userId)->whereNotNull('order_id')->sameItem(itemID: $itemId, itemType: $orderItem::VIRTUAL)->count() > 0;
    }

    /**
     * Add item to cart
     * @param Request $request
     * @return JsonResponse
     */
    public function addToCart(Request $request): JsonResponse
    {
        try {
            $orderItem = new OrderItem();
            if ($request->item_type == $orderItem::VIRTUAL) {
                if ($this->virtualCourseExistsInOrders($orderItem, $request->user_id, $request->item_id))
                    return Response::json(['status' => 'error', 'message' => 'این محصول قبلا خریداری شده است.'], 422);
                if ($this->virtualCourseExistsInCart($orderItem, $request->user_id, $request->item_id))
                    return Response::json(['status' => 'error', 'message' => 'این محصول در سبدخرید شما وجود دارد.'], 422);
                if ($this->virtualCourseOrderedByOperator($orderItem, $request->user_id, $request->item_id))
                    return Response::json(['status' => 'error', 'message' => 'یک سفارش در حال پردازش برای این محصول وجود دارد. لطفا منتظر بمانید'], 422);

                $this->stockQuantity = $orderItem::INFINITY;
            } elseif ($request->item_type == $orderItem::WEBINAR) {
                if ($this->webinarExistsInCart($orderItem, $request->user_id, $request->item_id))
                    return Response::json(['status' => 'error', 'message' => 'این محصول در سبدخرید شما وجود دارد.'], 422);
                $this->stockQuantity = $this->getStockQuantity($request->package_id);
            } elseif ($request->item_type == $orderItem::QUIZ) {
                if ($this->quizExistsInCart($orderItem, $request->user_id, $request->item_id))
                    return response()->json(data: ["status" => "error", "message" => "این محصول در سبدخرید شما وجود دارد."], status: 422);
                $this->stockQuantity = $orderItem::INFINITY;
            } elseif ($request->item_type == $orderItem::COMPETITION) {
                if ($this->competitionExistInCart($orderItem, $request->user_id, $request->item_id))
                    return response()->json(data: ["status" => "error", "message" => "این محصول در سبدخرید شما وجود دارد."], status: 422);
                $this->stockQuantity = $orderItem::INFINITY;
            } elseif ($request->item_type == $orderItem::CHECKLIST) {
                if ($this->checklistExistInCart($orderItem, $request->user_id, $request->item_id))
                    return response()->json(data: ["status" => "error", "message" => "این محصول در سبدخرید شما وجود دارد."], status: 422);
                $this->stockQuantity = $orderItem::INFINITY;
            } elseif ($request->item_type == $orderItem::IDEA) {
                if ($this->ideaExistsInCart($orderItem, $request->user_id, $request->item_id))
                    return response()->json(data: ["status" => "error", "message" => "این محصول در سبدخرید شما وجود دارد."], status: 422);
                $this->stockQuantity = $orderItem::INFINITY;
            } elseif ($request->item_type == $orderItem::COACHING_PLAN) {
                $this->stockQuantity = $orderItem::INFINITY;
            } elseif ($request->item_type == $orderItem::BUSINESS_PLAN) {
                if ($this->businessPlanExistsInCart($orderItem, $request->user_id, $request->item_id))
                    return response()->json(data: ["status" => "error", "message" => "این محصول در سبدخرید شما وجود دارد."], status: 422);
                $this->stockQuantity = $orderItem::INFINITY;
            } elseif ($request->item_type == $orderItem::BUSINESS_CANVAS) {
                if ($this->businessCanvasExistsInCart($orderItem, $request->user_id, $request->item_id))
                    return response()->json(data: ["status" => "error", "message" => "این محصول در سبدخرید شما وجود دارد."], status: 422);
                $this->stockQuantity = $orderItem::INFINITY;
            } elseif ($request->item_type == $orderItem::BUSINESS_VALUE) {
                if ($this->businessValueExistsInCart($orderItem, $request->user_id, $request->item_id))
                    return response()->json(data: ["status" => "error", "message" => "این محصول در سبدخرید شما وجود دارد."], status: 422);
                $this->stockQuantity = $orderItem::INFINITY;
            } elseif ($request->item_type == $orderItem::BUSINESS_WHEEL) {
                if ($this->businessWheelExistsInCart($orderItem, $request->user_id, $request->item_id))
                    return response()->json(data: ["status" => "error", "message" => "این محصول در سبدخرید شما وجود دارد."], status: 422);
                $this->stockQuantity = $orderItem::INFINITY;
            } elseif ($request->item_type == $orderItem::PLANNING_SYSTEM) {
                if ($this->planningSystemExistsInCart(orderItem: $orderItem, userId: $request->user_id, itemId: $request->item_id))
                    return response()->json(data: ["status" => "error", "message" => "این محصول در سبد خرید شما وجود دارد."], status: 422);
                $this->stockQuantity = $orderItem::INFINITY;
            } else
                $this->stockQuantity = $this->getStockQuantity($request->package_id);

            if ($this->checkStockQuantity($request->qty)) {
                $item = $this->getOrderItem($orderItem, $request);                          /* item exists in cart priorly */
                if ($item) {
                    $result = $this->updateQuantity($item, $request);
                    if (!$result)
                        return response()->json(data: ["status" => "error", "message" => "متاسفانه، در حال حاضر کالا موجود نمی باشد"], status: 422);
                } else {
                    $orderItem->item_type = $request->item_type;
                    $orderItem->item_id = $request->item_id;
                    $orderItem->qty = $request->qty;
                    if ($request->price == "رایگان") {
                        $orderItem->price = 0;
                        $orderItem->discount = 0;
                    } else {
                        if ($request->discounted_price === null) {
                            $orderItem->price = $request->price;
                            $orderItem->discount = 0;
                        } else {
                            $orderItem->price = $request->discounted_price;
                            $orderItem->discount = $request->price - $request->discounted_price;
                        }
                    }
                    if ($request->has('package_id'))
                        $orderItem->package_id = $request->input('package_id');
                    if ($request->has('category_id'))
                        $orderItem->category_id = $request->input('category_id');
                    $orderItem->user_id = $request->user_id;
                    $orderItem->verified = 0;
                    $orderItem->save();
                    dispatch(new CheckReleasedCartsJob($orderItem))->delay(now()->addDay());
                    if ($request->has("service_items") and is_array($request->input("service_items"))) {
                        $this->storeOrderItemServices(orderItem: $orderItem, serviceItems: $request->input("service_items"));
                    }
                }
                return Response::json(['status' => 'success']);
            } else {
                return response()->json(data: ["status" => "error", "message" => "متاسفانه، در حال حاضر کالا موجود نمی باشد"], status: 422);
            }
        } catch (Exception $exception) {
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getCode() . $exception->getFile());
            return Response::json(['status' => 'error', 'message' => $exception->getMessage()], 422);
        }
    }

    public function getCartItems(Request $request)
    {
        $orderItems = OrderItem::query()->where('verified', 0)
            ->whereNull('order_id')
            ->where('user_id', $request->input('user_id'))->get();
        return CartItemResource::collection($orderItems);
    }


    public function removeCart(Request $request)
    {
        OrderItem::query()
            ->where('id', $request->cart_id)
            ->whereNull('order_id')
            ->notVerified()
            ->delete();
        return Response::json(['status' => 'success']);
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
     * Get user's items by item id and type that not verified
     * @param OrderItem $orderItem
     * @param Request $request
     * @return OrderItem|null
     */
    private function getOrderItem(OrderItem $orderItem, Request $request): OrderItem|null
    {
        if ($request->has('package_id'))
            return $orderItem->newQuery()->sameItemPackage($request->item_id, $request->item_type, $request->package_id)->notVerified()->whereUser($request->user_id)->whereNull("order_id")->first() ?? null;
        return $orderItem->newQuery()->sameItem($request->item_id, $request->item_type)->notVerified()->whereUser($request->user_id)->whereNull("order_id")->first() ?? null;
    }

    /**
     * Check the cart included webinar product or not
     * @param OrderItem $orderItem
     * @param int $user_id
     * @param int $item_id
     * @return bool
     */
    private function webinarExistsInCart(OrderItem $orderItem, int $user_id, int $item_id): bool
    {
        return $orderItem->newQuery()->webinar()->whereItemID($item_id)->whereUser($user_id)->exists();
    }


    /**
     * Update quantity if the product available in stock
     * @param OrderItem $item
     * @param Request $request
     * @return bool
     */
    private function updateQuantity(OrderItem &$item, Request $request): bool
    {
        $item->qty += $request->qty;
        if ($this->checkStockQuantity(quantity: $item->qty))
            return $item->save();
        return false;
    }

    /**
     * Check the cart included the quiz or not
     * @param OrderItem $orderItem
     * @param mixed $user_id
     * @param mixed $item_id
     * @return bool
     */
    private function quizExistsInCart(OrderItem $orderItem, mixed $user_id, mixed $item_id): bool
    {
        return $orderItem->newQuery()->quiz()->whereItemID($item_id)->whereUser($user_id)->whereNull("order_id")->exists();
    }

    private function competitionExistInCart(OrderItem $orderItem, mixed $user_id, mixed $item_id)
    {
        return $orderItem->newQuery()->competition()->whereItemID($item_id)->whereUser($user_id)->whereNull("order_id")->exists();
    }

    /**
     * Check the checklist exists in the user's cart or not
     * @param OrderItem $orderItem
     * @param int $userID
     * @param int $itemID
     * @return bool
     */
    private function checklistExistInCart(OrderItem $orderItem, int $userID, int $itemID): bool
    {
        return $orderItem->newQuery()->checklist()->whereItemID($itemID)->whereUser($userID)->whereNull("order_id")->exists();
    }

    /**
     * Check the idea exists in the user's cart or not
     * @param OrderItem $orderItem
     * @param mixed $user_id
     * @param mixed $item_id
     * @return bool
     */
    private function ideaExistsInCart(OrderItem $orderItem, mixed $user_id, mixed $item_id): bool
    {
        return $orderItem->newQuery()->idea()->whereItemID($item_id)->whereUser($user_id)->exists();
    }

    /**
     * Check the coaching-plan exists in the user's cart or not
     * @param OrderItem $orderItem
     * @param int $userID
     * @param int $itemID
     * @return bool
     */
    private function coachingPlanExistsInCart(OrderItem $orderItem, int $userID, int $itemID): bool
    {
        return $orderItem->newQuery()->coachingPlan()->whereItemID($itemID)->whereUser($userID)->whereNull("order_id")->exists();
    }

    /**
     * Check the business-plan exists in the user's cart or not
     * @param OrderItem $orderItem
     * @param int $userID
     * @param int $itemID
     * @return bool
     */
    private function businessPlanExistsInCart(OrderItem $orderItem, int $userID, int $itemID): bool
    {
        return $orderItem->newQuery()->businessPlan()->whereItemID($itemID)->whereUser($userID)->whereNull("order_id")->exists();
    }

    /**
     * Check the business-canvas exists in the user's cart or not
     * @param OrderItem $orderItem
     * @param mixed $userId
     * @param mixed $itemId
     * @return mixed
     */
    private function businessCanvasExistsInCart(OrderItem $orderItem, mixed $userId, mixed $itemId): bool
    {
        return $orderItem->newQuery()->businessCanvas()->whereItemID($itemId)->whereUser($userId)->whereNull("order_id")->exists();
    }

    /**
     * Check the business-value exists in the user's cart or not
     * @param OrderItem $orderItem
     * @param mixed $userId
     * @param mixed $itemId
     * @return mixed
     */
    private function businessValueExistsInCart(OrderItem $orderItem, mixed $userId, mixed $itemId): bool
    {
        return $orderItem->newQuery()->businessValue()->whereItemID($itemId)->whereUser($userId)->whereNull("order_id")->exists();
    }

    /**
     * Check the business-wheel exists in the user's cart or not
     * @param OrderItem $orderItem
     * @param mixed $userId
     * @param mixed $itemId
     * @return mixed
     */
    private function businessWheelExistsInCart(OrderItem $orderItem, mixed $userId, mixed $itemId): bool
    {
        return $orderItem->newQuery()->businessWheel()->whereItemID($itemId)->whereUser($userId)->whereNull("order_id")->exists();
    }

    private function planningSystemExistsInCart(OrderItem $orderItem, int $userId, int $itemId): bool
    {
        return $orderItem->newQuery()->whereUser($userId)->sameItem(itemID: $itemId, itemType: $orderItem::PLANNING_SYSTEM)->whereNull("order_id")->exists();
    }

    private function storeOrderItemServices(OrderItem $orderItem, array $serviceItems)
    {
        if (!empty($serviceItems)) {
            foreach ($serviceItems as $item) {
                $servicePrice = $orderItem::getServicePrice(serviceItemId: $item);
                $this->service = new OrderItemService();
                $this->service->order_item_id = $orderItem->id;
                $this->service->price = (!empty($servicePrice)) ? $servicePrice["price"] : 0;
                $this->service->service_item_id = $item;
                $this->service->service_type = $orderItem->item_type;
                $this->service->save();
                if (array_key_exists("discount", $servicePrice)) {
                    $orderItem->discount += $servicePrice["discount"];
                    $orderItem->save();
                }
            }
        }
    }
}

