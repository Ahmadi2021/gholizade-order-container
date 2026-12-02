<?php

namespace App\Http\Controllers\Api\v1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProductController;
use App\Http\Requests\Order\EnrollProductRequest;
use App\Http\Resources\AddressDetailResource;
use App\Http\Resources\CustomerInfoResource;
use App\Http\Resources\FactorDetailResource;
use App\Http\Resources\OrderInstallmentResource;
use App\Http\Resources\OrderItemResource;
use App\Http\Resources\OrderItemShortResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\ShippedRequiredOrderResource;
use App\Http\Resources\UserOrdersResource;
use App\Http\Resources\UserResource;
use App\Http\Resources\VerifiedOrdersCollection;
use App\Jobs\AddToCampaignByOperatorJob;
use App\Jobs\EnrollUserBusinessCanvasJob;
use App\Jobs\EnrollUserBusinessPlanJob;
use App\Jobs\EnrollUserBusinessValueJob;
use App\Jobs\EnrollUserBusinessWheelJob;
use App\Jobs\EnrollUserCoachingPlanJob;
use App\Jobs\EnrollUserPlanningSystem;
use App\Jobs\HandleReserveOrderJob;
use App\Jobs\IssuanceUserTicketJob;
use App\Jobs\LoggingCampaignJob;
use App\Jobs\RemoveFromStockJob;
use App\Jobs\RemoveItemFromCartJob;
use App\Jobs\RemovePackageFromCartJob;
use App\Jobs\RemoveServiceItemFromCartJob;
use App\Jobs\ReturnToStockJob;
use App\Jobs\StoreOrderedIdeaQuantityJob;
use App\Jobs\UserChecklistJob;
use App\Jobs\UserCompetitionJob;
use App\Jobs\UserQuizJob;
use App\Models\Bank;
use App\Models\DiscountProducts;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemService;
use App\Models\OrderState;
use App\Models\Transaction;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;

class OrderController extends Controller
{
    private Order|Builder|Collection|null $order = null;
    private array $product = [];
    private array $buyer = [];
    private OrderItem|Builder|Collection|null $orderItem = null;
    private OrderItemService|Builder|Collection|null $serviceItem = null;
    private Transaction|Builder|Collection|null $transaction = null;
    private null|int $price = null;
    private null|int $discount = null;
    private int $userCount = 0;
    private int $returnToStock = 0;
    private int $failedProfile = 0;

    public function verifiedOrders(Request $request): VerifiedOrdersCollection
    {
        $orders = Order::query()->verified()->with('user');
        if ($request->has('filters')) {
            foreach ($request->filters as $column => $filter) {
                if (is_array($filter) and count($filter)) {
                    if ($column == "user") {
                        {
                            $column = "user_id";
                            $filter = $this->findUser($filter);
                        }
                        $orders = $orders->whereIn($column, $filter);
                    }
                }
            }
        }
        if ($request->has('order')) {
            $order = $request->order == 'ascend' ? 'asc' : 'desc';
            $orders = $orders->orderBy($request->input('columnKey'), $order);
        }

        $orders = $orders->paginate($request->input('pagination.pageSize'));
        return new VerifiedOrdersCollection($orders);
    }

    public function detail(Request $request)
    {
        $order = Order::query()->find($request->order_id);
        $installments = [];
        if($order->is_installment)
            $installments = $order->orderInstallments;
        return Response::json([
            'data' => [
               'items' => OrderItemResource::collection($order->orderItems),
                'user' => new UserResource($order),
               'address' => new AddressDetailResource($order),
                'factor' => new FactorDetailResource($order),
                'installments' => (!empty($installments)) ? OrderInstallmentResource::collection($installments) : [],

            ]
        ]);
    }

    public function update(Request $request)
    {
        $order = Order::query()->find($request->order_id);
        $order->order_state_id = $request->state_id;
        $order->postal_tracking_code = $request->postal_tracking_code;
        $order->save();

        return Response::json([
            'status' => 'success',
            'message' => 'عملیات با موفقیت انجام شد'
        ]);
    }

    /**
     * Enroll a product for the user by operator
     * @param EnrollProductRequest $request
     * @return JsonResponse
     */
    public function enrollProduct(EnrollProductRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $productPrice = ($request->has("price"))
                ? [
                    "price" => $request->price,
                    "discount" => $request->discount
                ] : $this->getProductPrice($request);
            $this->price = $productPrice["price"];
            $this->discount = $productPrice["discount"];
            if (is_null($this->price))
                return response()->json(data: ["status" => "error", "message" => "قیمت محصول نامشخص"], status: 422);
            if ($this->storeOrder($request)) {
                //$this->addToCrm(itemId: $request->item_id, itemType: $request->item_type, addToCrm: $request->add_to_crm);
            } else
                return response()->json(data: ["status" => "error", "message" => "موجودی محصول برای " . count($request->user_ids) . " کاربر کافی نیست"], status: 422);
            DB::commit();
            return response()->json(data: ["status" => "success", "message" => "ثبت محصول برای " . $this->userCount . " نفر با موفقیت انجام شد"], status: 201);
        } catch (Exception $exception) {
            DB::rollBack();
            if (!empty($this->returnToStock) and $request->package_id)
                dispatch(job: new ReturnToStockJob(packageId: $request->package_id, qty: $this->returnToStock));
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'بروز خطا در ثبت محصول برای کاربران'], status: 422);
        }
    }

    /**
     * Get product details from content container
     * by id and type of item
     * @param int $itemID
     * @param string $itemType
     * @return array
     */
    private function getProductDetails(int $itemID, string $itemType): array
    {
        $data = ["item_id" => $itemID];
        $url = $this->getUrlRequest(itemType: $itemType, itemID: $itemID);
        if ($url !== "") {
            $response = Http::acceptJson()
                ->baseUrl(config("services.ContentContainer.domain"))
                ->post(url: $url, data: $data);
            if (!$response->successful()) {
                Log::error($response->status());
                return [];
            }
            return $response->json()["data"];
        }
        return [];
    }

    /**
     * Get url to fetch data from content container
     * @param string $itemType
     * @param int $itemID
     * @return string
     */
    private function getUrlRequest(string $itemType, int $itemID): string
    {
        return match ($itemType) {
            OrderItem::IDEA => "/Admin/ideas/" . $itemID,
            OrderItem::VIRTUAL => "/courseDetail",
            OrderItem::WEBINAR => "/webinarDetail",
            OrderItem::SEMINAR => "/seminarDetail",
            OrderItem::PHYSICAL => "/physicalProductDetail",
            OrderItem::FREE_COURSE => "/getPostInfo",
            OrderItem::COMPETITION => "/Admin/competitions/" . $itemID,
            OrderItem::CHECKLIST => "/Admin/checklists/" . $itemID,
            OrderItem::BUSINESS_PLAN => "/Admin/business/plans/" . $itemID,
            OrderItem::COACHING_PLAN => "/Admin/coaching/plans/" . $itemID,
            OrderItem::QUIZ => "/Admin/quizzes/" . $itemID,
            default => "",
        };
    }

    /**
     * Storing order, item and transaction
     * @param EnrollProductRequest $request
     * @return bool
     * @throws RequestException
     */
    private function storeOrder(EnrollProductRequest $request): bool
    {
        $returnToStock = 0;
        if ($request->package_id) {
            $stock = $this->checkStock($request->item_type, $request->package_id);
            if ($stock == 0 or $stock < count($request->user_ids))
                return false;
        }

        if (isset($stock) and $stock != 0) {
            dispatch(new RemoveFromStockJob(itemID: $request->package_id, quantity: count($request->user_ids)));
        }
        foreach ($request->user_ids as $userID) {
            if (isset($stock) and !is_null($request->package_id)) {
                $stock -= 1;
                $this->returnToStock++;
            }
            if ($this->checkUserHasNotCourse(userID: $userID, itemID: $request->item_id, itemType: $request->item_type)) {
                $this->storeTransactionProperties(userID: $userID, description: $request->description, transactionType: $request->transaction_type, byUserId: $request->by_user_id);
                $this->storeOrderProperties(userID: $userID);
                $this->storeOrderItemProperties($request->except(["user_ids"]), userID: $userID);
                if ($request->has('service_items') and is_array($request->service_items))
                    $this->storeOrderItemServices($request->service_items);
                $this->dispatchJobs(itemID: $request->item_id, itemType: $request->item_type, userID: $userID, packageId: $request->package_id, operator: $request->by_user_id);
                $this->userCount += 1;
                $this->buyer[] = $userID;
            } elseif (isset($stock) and !is_null($request->package_id))
                $returnToStock++;
        }
        if (!empty($returnToStock))
            dispatch(job: new ReturnToStockJob(packageId: $request->package_id, qty: $returnToStock));
        return true;
    }

    /**
     * Storing the order
     * @param int $userID
     * @return void
     */
    private function storeOrderProperties(int $userID): void
    {
        $order = new Order();
        $order->user_id = $userID;
        $order->transport_price = Order::FREE;
        $order->total_price = $this->price;
        $order->order_state_id = OrderState::DONE;
        $order->payment_method = $this->transaction->concern;
        $order->verified = 1;
        $order->transaction_id = $this->transaction->id;
        $order->save();
        $this->order = $order;
    }

    /**
     * Storing the item of the order
     * @param array $request
     * @param int $userID
     * @return void
     */
    private function storeOrderItemProperties(array $request, int $userID): void
    {
        $orderItem = new OrderItem();
        $orderItem->item_type = $request["item_type"];
        $orderItem->item_id = $request["item_id"];
        $orderItem->price = $this->price;
        $orderItem->discount = $this->discount;
        $orderItem->user_id = $userID;
        $orderItem->order_id = $this->order->id;
        $orderItem->package_id = $request["package_id"];
        $orderItem->qty = 1;
        $orderItem->verified = 1;
        $orderItem->save();
        $this->orderItem = $orderItem;
    }

    /**
     * Storing the transaction of the order
     * @param int $userID
     * @param string $description
     * @param string $transactionType
     * @param int $byUserId
     * @return void
     */
    private function storeTransactionProperties(int $userID, string $description, string $transactionType, int $byUserId): void
    {
        $transaction = new Transaction();
        $transaction->user_id = $userID;
        $transaction->description = $description;
        $transaction->price = $this->price;
        $transaction->concern = $transactionType;
        $transaction->is_success = true;
        $transaction->type = "increase";
        $transaction->by_user = $byUserId;
        $transaction->is_verified = true;
        $transaction->save();
        $this->transaction = $transaction;
    }

    /**
     * Check the user has not this product priorly
     * @param int $userID
     * @param int $itemID
     * @param string $itemType
     * @return bool
     */
    private function checkUserHasNotCourse(int $userID, int $itemID, string $itemType): bool
    {
        $this->orderItem = OrderItem::query()->whereUser($userID)->whereItemID($itemID)->whereItemType($itemType)->verified()->first();
        return is_null($this->orderItem);
    }

    /**
     * Dispatching required job according to item-type
     * @param int $itemID
     * @param string $itemType
     * @param int $userID
     * @param int|null $packageId
     * @param int $operator
     * @return void
     */
    private function dispatchJobs(int $itemID, string $itemType, int $userID, int $packageId = null, int $operator): void
    {
        match ($itemType) {
            OrderItem::BUSINESS_PLAN => EnrollUserBusinessPlanJob::dispatch(itemID: $itemID, userID: $userID, orderItem: $this->orderItem, operator: $operator),
            OrderItem::COACHING_PLAN => EnrollUserCoachingPlanJob::dispatch(itemID: $itemID, userID: $userID, categoryId: $this->orderItem->category_id, orderItem: $this->orderItem, operator: $operator),
            OrderItem::IDEA => StoreOrderedIdeaQuantityJob::dispatch(itemID: $itemID),
            OrderItem::QUIZ => dispatch(new UserQuizJob(userID: $userID, itemID: $itemID, orderItem: $this->orderItem, operator: $operator)),
            OrderItem::COMPETITION => dispatch(new UserCompetitionJob(userID: $userID, itemID: $itemID, orderItem: $this->orderItem, operator: $operator)),
            OrderItem::CHECKLIST => dispatch(new UserChecklistJob(userID: $userID, itemID: $itemID, orderItem: $this->orderItem, operator: $operator)),
            OrderItem::SEMINAR => dispatch(new IssuanceUserTicketJob(userID: $userID, itemID: $itemID, orderItem: $this->orderItem, packageId: $packageId, operator: $operator)),
            OrderItem::PLANNING_SYSTEM => dispatch(new EnrollUserPlanningSystem(itemId: $itemID, packageId: $packageId, userId: $userID, orderItem: $this->orderItem, services: $this->orderItem->services, operator: $operator)),
            OrderItem::BUSINESS_CANVAS => dispatch(job: new EnrollUserBusinessCanvasJob(itemId: $itemID, userId: $userID, orderItem: $this->orderItem, operator: $operator)),
            OrderItem::BUSINESS_VALUE => dispatch(job: new EnrollUserBusinessValueJob(itemId: $itemID, userId: $userID, orderItem: $this->orderItem, operator: $operator)),
            OrderItem::BUSINESS_WHEEL => dispatch(job: new EnrollUserBusinessWheelJob(itemId: $itemID, userId: $userID, orderItem: $this->orderItem, operator: $operator)),
            default => null
        };
    }

    /**
     * Get the stock quantity of the product
     * from content container
     * for the product has package
     * @param string $itemType
     * @param int|null $packageId
     * @return int
     * @throws RequestException
     */
    private function checkStock(string $itemType, ?int $packageId = null): int
    {
        if (is_null($packageId))
            return 0;
        if (in_array($itemType, [OrderItem::SEMINAR, OrderItem::WEBINAR, OrderItem::PHYSICAL])) {
            $response = ProductController::getQuantity($packageId);
            if (!$response->successful()) {
                Log::error("get-product-stock:" . PHP_EOL, $response->json());
                return 0;
            }
            return $response->json()["data"]["qty"];
        } else
            return OrderItem::INFINITY;
    }

    /**
     *
     * @param Request $request
     * @return JsonResponse|AnonymousResourceCollection
     */
    public function getCustomerOrders(Request $request): JsonResponse|AnonymousResourceCollection
    {
        try {
            $this->orderItem = OrderItem::query()
                ->notBlog()
                ->whereUser($request->user_id)
                ->verified()
                ->get();
            if ($this->orderItem->isEmpty())
                return response()->json(data: [], status: 204);
            return OrderItemResource::collection($this->orderItem);
        }catch (Exception $exception) {
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'بروز خطا در دریافت محصولات خریداری شده کاربر'], status: 422);
        }
    }

    /**
     * Get ordered list of customers
     * has not been sent yet
     * @return JsonResponse|AnonymousResourceCollection
     */
    public function getOrdersList(): JsonResponse|AnonymousResourceCollection
    {
        try {
            $this->order = Order::query()->verified()->physicalOrder()->notDone();
            return OrderResource::collection($this->order->paginate(10));
        } catch (Exception $exception) {
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'بروز خطا در دریافت لیست سفارشات کاربران'], status: 422);
        }
    }

    /**
     * Get orders list without items that
     * do not need to send
     * @param Request $request
     * @return JsonResponse|AnonymousResourceCollection
     */
    public function getOrdersListNeedToSend(Request $request): JsonResponse|AnonymousResourceCollection
    {
        try {
            $this->order = Order::query()
                ->with(["state", "orderItems"])
                ->whereHas('state', fn($query) => $query->inProgress())
                ->verified()->physicalOrder();
            if ($request->has('order')) {
                $order = $request->order == 'ascend' ? 'asc' : 'desc';
                $this->order = $this->order->orderBy($request->input('columnKey'), $order);
            }
            return ShippedRequiredOrderResource::collection($this->order->paginate($request->input('pagination.pageSize') ?? 50));
        } catch (Exception $exception) {
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'بروز خطا در دریافت لیست سفارشات نیازمند ارسال'], status: 422);
        }
    }

    /**
     * Get the user-ids was ordered an item-id
     * @param Request $request
     * @return JsonResponse
     */
    public function getUsers(Request $request): JsonResponse
    {
        try {
            $orderItems = OrderItem::query()->verified()->notBlog()->whereItemID($request->item_id)->select(["user_id", "updated_at"])->get();
            if ($orderItems->isEmpty())
                return response()->json(data: [], status: 204);
            return response()->json(data: [
                "user_ids" => $orderItems->pluck('user_id')->toArray(),
                "updated_at" => $orderItems->pluck('updated_at')->toArray(),
            ]);
        } catch (Exception $exception) {
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'بروز خطا در دریافت شناسه کاربران'], status: 422);
        }
    }

    /**
     * Get user's id and date of updated the order-item
     * @param Request $request
     * @return JsonResponse|AnonymousResourceCollection
     */
    public function getCustomers(Request $request): JsonResponse|AnonymousResourceCollection
    {
        try {
            $data = OrderItem::query()->verified()->notBlog()->whereItemID($request->item_id)->select(["user_id", "updated_at"]);
            return CustomerInfoResource::collection($data->paginate(50));
        } catch (Exception $exception) {
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'بروز خطا در دریافت شناسه کاربران'], status: 422);
        }
    }

    public function fetchUserPayedOrders(Request $request): ResourceCollection
    {
        $orders = OrderItem::query()->verified()->where('user_id', $request->user_id)->get();
        return UserOrdersResource::collection($orders);
    }

    public function removeDeletedItemFromCart(Request $request): JsonResponse
    {
        try {
            if ($request->has("item_id") and is_array($request->input("item_id")) and !empty($request->input("item_id")))
                dispatch(job: new RemoveItemFromCartJob($request->input("item_id")));
            return response()->json(data: ["status" => "success", "message" => "آیتم ها با موفقیت از سبد خرید کاربران حذف شد"]);
        } catch (Exception $exception) {
            Log::error(message: "Line:" . $exception->getLine() . PHP_EOL . "Message:" . $exception->getMessage() . PHP_EOL . "Code:" . $exception->getCode() . PHP_EOL . "File:" . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در حذف آیتم از سبد خرید"], status: 422);
        }
    }

    public function removeDeletedPackageFromCart(Request $request): JsonResponse
    {
        try {
            if ($request->has("package_id") and is_integer($request->input("package_id")))
                dispatch(job: new RemovePackageFromCartJob($request->input("package_id")));
            return response()->json(data: ["status" => "success", "message" => "پکیج با موفقیت از سبد خرید کاربران حذف شد"]);
        } catch (Exception $exception) {
            Log::error(message: "Line:" . $exception->getLine() . PHP_EOL . "Message:" . $exception->getMessage() . PHP_EOL . "Code:" . $exception->getCode() . PHP_EOL . "File:" . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در حذف پکیج از سبد های خرید"], status: 422);
        }
    }

    public function removeDeletedServiceItemFromCart(Request $request): JsonResponse
    {
        try {
            if ($request->item_id and $request->service_items and is_numeric($request->item_id) and !empty($request->service_items)) {
                dispatch(job: new RemoveServiceItemFromCartJob(itemId: $request->item_id, serviceItems: $request->service_items));
            }
            return response()->json(data: ["status" => "success", "message" => "آیتم ها باموفقیت از سبد خرید کاربران حذف شد"]);
        } catch (Exception $exception) {
            Log::error(message: "Line:" . $exception->getLine() . PHP_EOL . "Message:" . $exception->getMessage() . PHP_EOL . "Code:" . $exception->getCode() . PHP_EOL . "File:" . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در حذف آیتم از سبد خرید"], status: 422);
        }
    }

    /**
     * Total orders should be shipped
     *
     */
    public function getTotalOrdersHasNotSent(): JsonResponse
    {
        try {
            $quantity = Order::query()
                ->with("state")
                ->verified()
                ->physicalOrder()
                ->whereHas("state", fn($query) => $query->notCompleted())
                ->count();
            return response()->json(data: ["status" => "success", "message" => "تعداد کل سفارشات در انتظار ارسال با موفقیت دریافت شد", "data" => $quantity]);
        } catch (Exception $exception) {
            Log::error(message: "Line:" . $exception->getLine() . PHP_EOL . "Message:" . $exception->getMessage() . PHP_EOL . "Code:" . $exception->getCode() . PHP_EOL . "File:" . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در دریافت تعداد سفارشات در انتظار"], status: 422);
        }
    }

    public function getServiceItemPrice(Request $request): JsonResponse
    {
        try {
            $orderItemService = OrderItemService::query()->where("service_item_id", $request->input("service_item_id"))->first();
            $price = (is_null($orderItemService)) ? "نامشخص" : number_format($orderItemService->price);
            return response()->json(data: ["status" => "success", "data" => $price]);
        } catch (Exception $exception) {
            Log::error(message: "get-order-item-service-price:" . PHP_EOL . "Line:" . $exception->getLine() . PHP_EOL . "Message:" . $exception->getMessage() . PHP_EOL . "Code:" . $exception->getCode() . PHP_EOL . "File:" . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در دریافت سرویس"], status: 422);
        }
    }


    private function getProductPrice(EnrollProductRequest $request): array
    {
        if ($request->has("price") and $request->price)
            return str_replace(",", "", $request->price);
        $data = [
            "item_id" => $request->item_id,
            "package_id" => $request->package_id,
            "service_items" => $request->service_items,
        ];
        $response = Http::acceptJson()
            ->baseUrl(config("services.ContentContainer.domainV2"))
            ->post(url: "/admin/post/get/today/price", data: $data);
        if (!$response->successful()) {
            Log::error("get-today-post-price-with-discount:" . PHP_EOL, $response->json());
            return [];
        }
        return $response->json()["data"];
    }

    private function storeOrderItemServices(array $serviceItems)
    {
        if (!empty($serviceItems)) {
            foreach ($serviceItems as $item) {
                $servicePrice = $this->orderItem::getServicePrice(serviceItemId: $item);
                $this->serviceItem = new OrderItemService();
                $this->serviceItem->order_item_id = $this->orderItem->id;
                $this->serviceItem->price = (!empty($servicePrice)) ? $servicePrice["price"] : 0;
                $this->serviceItem->service_item_id = $item;
                $this->serviceItem->service_type = $this->orderItem->item_type;
                $this->serviceItem->save();
            }
        }
    }

    private function addToCrm(int $itemId, string $itemType, bool $addToCrm = null)
    {
        if (is_null($addToCrm))
            dispatch(new AddToCampaignByOperatorJob(userIds: $this->buyer, itemID: $itemId, itemType: $itemType,));
        else
            ($addToCrm) ? dispatch(new AddToCampaignByOperatorJob(userIds: $this->buyer, itemID: $itemId, itemType: $itemType,)) : null;

    }

    private function findUser(array $filter): array
    {
        $response = Http::acceptJson()
            ->baseUrl(config("services.UserContainer.domain"))
            ->post(url: "/findUser", data: ["name" => $filter[0]]);
        if (!$response->successful()) {
            Log::error("find-user:" . PHP_EOL, $response->json());
            return [];
        }
        return collect($response->json()["data"])->pluck("id")->toArray();
    }
    public function getTelegramCourse(Request $request)
    {
        $user_id = $request->id;
        $orderItems = OrderItem::query()
            ->where('item_type', OrderItem::TELEGRAM_COURSE)
            ->where('user_id', $user_id)
            ->where('verified', true)
            ->get();
        return OrderItemShortResource::collection($orderItems);
    }
}
