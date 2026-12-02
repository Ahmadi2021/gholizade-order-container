<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Discount\ValidateDiscountCodeRequest;
use App\Models\Discount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemService;
use App\Traits\ProductTrait;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class DiscountController extends Controller
{
    use ProductTrait;

    private Order|Builder|Collection|null $order = null;
    private OrderItem|Builder|Collection|null $orderItem = null;
    private Discount|Builder|Collection|null $discount = null;
    private OrderItemService|Builder|Collection|null $orderItemService = null;
    private string $responseMessage;
    private int $orderTotalPrice = 0;
    private string $statusType = "error";
    private int $responseStatusCode = Response::HTTP_UNPROCESSABLE_ENTITY;
    private array $product = [];
    private FormRequest $request;

    public function validateDiscountCode(ValidateDiscountCodeRequest $request): JsonResponse
    {
        try {
            $this->request = $request;
            $this->discount = Discount::query()->findByCode($request->discount_code)->first();
            $this->responseMessage = $this->validateDiscount();
            if ($this->responseStatusCode === Response::HTTP_OK and $this->statusType === "success")
                $this->setDiscountValue(discountValue: $this->calculateDiscountValue());
            return response()->json(
                data: [
                    "status" => $this->statusType,
                    "message" => $this->responseMessage,
                    "data" => [
                        "discount_value" => $this->getDiscountValue()
                    ]
                ],
                status: $this->responseStatusCode
            );
        } catch (Exception $e) {
            Log::error(message: "store-product-order:" . PHP_EOL . "Line:" . $e->getLine() . PHP_EOL . "Message:" . $e->getMessage() . PHP_EOL . "Code:" . $e->getCode() . PHP_EOL . "File:" . $e->getFile());
            return response()->json(data: ["status" => "error", "massage" => "درحال حاضر امکان استعلام کد تخفیف وجود ندارد", "data" => null], status: 422);
        }
    }

    private function validateDiscount(): string
    {
        if (is_null($this->discount))
            return "کد تخفیف نامعتبر";
        $this->product = $this->findProduct($this->request);
        $this->orderTotalPrice = $this->getOrderTotalPrice();
        return match (true) {
            (!$this->discount->checkExpireDate()) => "کد تخفیف منقضی شده است",
            ($this->discount->usable_count and !$this->discount->checkLimitUsage()) => "کد تخفیف قبلا استفاده شده است",
            ($this->discount->is_user_specific and is_null($this->request->user_id)) => "ابتدا وارد حساب کاربری شوید",
            ($this->discount->is_user_specific and !in_array($this->request->user_id, $this->discount->getUserDiscountList())) => "کد تخفیف، متلعق به شما نمی باشد",
            ($this->discount->is_product_specific and !in_array($this->request->item_id, $this->discount->getProductDiscountList())) => "کد تخفیف، مناسب این سفارش نیست",
            ($this->discount->min_order_price and !$this->checkMinOrderPrice()) => "مقدار سفارش شما برای دریافت تخفیف کافی نیست",
            ($this->discount->first_order and $this->doesUserHasOrder()) => "کد تخفیف، فقط برای اولین سفارش قابل استفاده می باشد",
            default => $this->validationSucceed()
        };
    }

    private function validationSucceed(): string
    {
        $this->responseStatusCode = Response::HTTP_OK;
        $this->statusType = "success";
        return "کد تخفیف معتبر";
    }

    private function checkMinOrderPrice(): bool
    {
        if (empty($this->product))
            return false;
        return $this->compareWithOrderPrice();
    }

    private function compareWithOrderPrice(): bool
    {
        return $this->discount->min_order_price <= $this->orderTotalPrice;
    }

    private function getOrderTotalPrice(): float|int
    {
        $totalPrice = 0;
        if ($this->discount->is_product_specific) {
            if (in_array($this->product["item_id"], $this->discount->getProductDiscountList())) {
                $totalPrice += $this->product["complete_price"]["price"];
                if (array_key_exists("service_items", $this->product) and !empty($this->product["service_items"])) {
                    foreach ($this->product["service_items"] as $serviceItem) {
                        $totalPrice += $serviceItem["price"];
                    }
                }
            }
        } else {
            $totalPrice += $this->product["complete_price"]["price"];
//        $totalPrice -= $this->product["complete_price"]["discount"];
            if (array_key_exists("service_items", $this->product) and !empty($this->product["service_items"])) {
                foreach ($this->product["service_items"] as $serviceItem) {
                    $totalPrice += $serviceItem["price"];
//                $totalPrice -= $serviceItem["discount"];
                }
            }
        }
        $this->orderTotalPrice = $totalPrice * ($this->request->qty ?? 1);
        return $this->orderTotalPrice;
    }

    private function doesUserHasOrder(): bool
    {
        return Order::query()
            ->where("total_price", "<>", 0)
            ->whereNotNull("discount_id")
            ->where("discount", "<>", 0)
            ->where("user_id", $this->request->user_id)
            ->verified()
            ->exists();
    }

    private function calculateDiscountValue()
    {
        if ($this->discount->is_percentage) {
            if ($this->discount->max_discount_price && $this->discount->max_discount_price < $this->orderTotalPrice)
                $discountValue = $this->discount->max_discount_price * ($this->discount->value / 100);
            else
                $discountValue = $this->orderTotalPrice * ($this->discount->value / 100);
        } else
            $discountValue = min($this->orderTotalPrice, $this->discount->value);

        return $discountValue ?? 0;

        /*$discountValue = ($this->discount->is_percentage)
            ? $this->orderTotalPrice * ($this->discount->value / 100)
            : min($this->orderTotalPrice, $this->discount->value);
        if ($this->discount->max_discount_price && $this->discount->max_discount_price < $this->orderTotalPrice)
            $discountValue = $this->discount->max_discount_price * $this->discount->value;
        return $discountValue;*/
    }

}
