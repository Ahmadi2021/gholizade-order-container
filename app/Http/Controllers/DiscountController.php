<?php

namespace App\Http\Controllers;

use App\Http\Requests\Discount\CheckCodeRequest;
use App\Models\Discount;
use Exception;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PhpParser\Node\Expr\Include_;

class DiscountController extends Controller
{
    private Discount $discount;

    public function __construct()
    {
        $this->discount = new Discount();
    }

    /**
     * @param CheckCodeRequest $request
     * @return JsonResponse
     * @throws Exception
     */
    public function checkDiscountCode(CheckCodeRequest $request): JsonResponse
    {
        $discount = Discount::getDiscount($request->input("code"));
        if ($discount) {
            $this->discount->inputs(discount: $discount, userID: $request->user_id, carts: (array)$request->carts);
            $expiration = $discount->checkExpireDate();
            $limitation = is_null($discount->usable_count) || $discount->checkLimitUsage();
            $needAuthenticate = $this->discount->checkUserSpecification();
            $productIdentifying = $this->discount->checkProductSpecification();
            $minOrder = $this->discount->checkMinOrder();
            $this->discount->checkMaxDiscount($discount);
            if ($discount->first_order) {
                if ($request->user_id)
                    $firstOrder = $this->discount->checkFirstOrder(userId: $request->user_id);
                else
                    return response()->json(data: ["status" => "error", "message" => "جهت استفاده از این کد ابتدا وارد حساب کاربری خود بشوید!"], status: 422);
            } else
                $firstOrder = false;

            if (!$expiration)
                return response()->json(data: ["status" => "error", "message" => "کد تخفیف منقضی شده است"], status: 422);

            if (!$limitation)
                return response()->json(data: ["status" => "error", "message" => "کد تخفیف قبلا استفاده شده است"], status: 422);

            if (!$needAuthenticate)
                return response()->json(data: ["status" => "error", "message" => "ابتدا وارد حساب کاربری شوید"], status: 422);

            if ($needAuthenticate === Discount::UNAUTHORIZED)
                return response()->json(data: ["status" => "error", "message" => "کد تخفیف، متلعق به شما نمی باشد"], status: 422);

            if (!$productIdentifying)
                return response()->json(data: ["status" => "error", "message" => "کد تخفیف، مناسب این سفارش نیست"], status: 422);

            if (!$minOrder)
                return response()->json(data: ["status" => "error", "message" => "مقدار سفارش شما برای دریافت تخفیف کافی نیست"], status: 422);

            if ($firstOrder)
                return response()->json(data: ["status" => "error", "message" => "کد تخفیف، فقط برای اولین سفارش قابل استفاده می باشد"], status: 422);

            return response()->json(data: ["status" => "success", "data" => ["discount" => $this->discount->calculateFromCart($discount)]]);
        }
        return response()->json(data: ["status" => "error", "message" => "کد تخفیف نامعتبر"], status: 422);
    }
}
