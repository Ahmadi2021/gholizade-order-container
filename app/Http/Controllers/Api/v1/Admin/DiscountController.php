<?php

namespace App\Http\Controllers\Api\v1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Http\Requests\Discount\CheckCodeRequest;
use App\Http\Requests\Discount\StoreDiscountRequest;
use App\Http\Requests\Discount\UpdateDiscountRequest;
use App\Http\Resources\DiscountResource;
use App\Models\Discount;
use App\Traits\FilterTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Spatie\LaravelIgnition\Exceptions\CannotExecuteSolutionForNonLocalIp;

class DiscountController extends Controller
{
    use FilterTrait;

    /**
     * Display a listing of the resource.
     *
     * @param Request $request
     * @return AnonymousResourceCollection|JsonResponse
     */
    public function getAll(Request $request): AnonymousResourceCollection|JsonResponse
    {
        try {
            $discounts = $this->model(new Discount());
            $discounts = $this->setFilter($request, $discounts);
            return DiscountResource::collection($discounts);
        } catch (Exception $exception) {
            return response()->json(data: ["status" => "error", "message" => $exception->getMessage()], status: 503);
        }
    }

    /**
     * Get all discounts with trashed
     * @param Request $request
     * @return AnonymousResourceCollection|JsonResponse
     */
    public function getAllWithTrashed(Request $request): AnonymousResourceCollection|JsonResponse
    {
        try {
            $discounts = $this->model(new Discount())->withTrashed();
            $discounts = $this->setFilter($request, $discounts);
            return DiscountResource::collection($discounts);
        } catch (Exception $exception) {
            return response()->json(data: ["status" => "error", "message" => $exception->getMessage()], status: 503);
        }
    }

    /**
     * Get filtered data
     * @param Request $request
     * @param Builder|Discount $discounts
     * @return LengthAwarePaginator
     */
    private function setFilter(Request $request, Builder|Discount $discounts): LengthAwarePaginator
    {
        if ($request->has("filters"))
            if (is_array($request->filters)) {
                $this->filters($request->filters, $request->filter_operator);
            }
        if ($request->has("order"))
            $discounts = $discounts->orderBy($request->input("columnKey"), $request->input("order"));
        return $discounts->paginate($request->input('pagination.pageSize') ?? 12);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param StoreDiscountRequest $request
     * @return DiscountResource|JsonResponse
     */
    public function store(StoreDiscountRequest $request): DiscountResource|JsonResponse
    {
        try {
            $discount = new Discount();
            $discount->title = $request->title;
            $discount->is_percentage = $request->type;
            $discount->value = str_replace(",", "", $request->value);
            $discount->expired_at = $request->expired_at?date("Y-m-d H:i:s", $request->expired_at) : null;
            $discount->usable_count = $request->usable_count ?? null;
            $discount->first_order = $request->first_order ?? false;
            $discount->min_order_price = $request->input("min_order_price") ? str_replace(",", "", $request->min_order_price) : null;
            $discount->max_discount_price = $request->input("max_discount_price") ? str_replace(",", "", $request->max_discount_price) : null;
            $discount->code = $request->code;
            $discount->is_user_specific = $request->is_user_specific ?? false;
            $discount->is_product_specific = $request->is_product_specific ?? false;
            $discount->save();
            if ($request->input("is_user_specific")) {
                $this->setUserDiscountOnStore($request, $discount);
            }
            if ($request->input("is_product_specific")) {
                $this->setProductDiscountOnStore($request, $discount);
            }
            return response()->json(data: ["status" => "success", "message" => "تخفیف با موفقیت ثبت شد"], status: 201);
        } catch (Exception $exception) {
            return response()->json(data: ["status" => "error", "message" => "خطا در ثبت تخفیف جدید" . PHP_EOL . $exception->getMessage()], status: 422);
        }
    }

    /**
     * Display the specified resource.
     * @param int $discountID
     * @return DiscountResource|JsonResponse
     */
    public function show(int $discountID): DiscountResource|JsonResponse
    {
        try {
            $discount = Discount::query()->find($discountID);
            return $discount
                ? DiscountResource::make($discount)
                : response()->json(data: ["status" => "error", "message" => "تخفیف یافت نشد"], status: 422);
        } catch (Exception $exception) {
            return response()->json(data: ["status" => "error", "message" => "سرویس موقتا غیر فعال است"], status: 503);
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param UpdateDiscountRequest $request
     * @param int $discountID
     * @return JsonResponse
     */
    public function update(UpdateDiscountRequest $request, int $discountID): JsonResponse
    {
        try {
            $discount = Discount::query()->find($discountID);
            if ($discount) {
                $discount->title = $request->title ?? $discount->title;
                $discount->value = $request->value ?? $discount->value;
                $discount->is_percentage = $request->type ?? $discount->is_percentage;
                $discount->expired_at = $request->expired_at ? date("Y-m-d H:i:s", $request->expired_at/1000) : null;
                $discount->usable_count = $request->usable_count ?? $discount->usable_count;
                $discount->first_order = $request->first_order ?? $discount->first_order;
                $discount->min_order_price = $request->input("min_order_price") ? str_replace(",", "", $request->min_order_price) : $discount->min_order_price;
                $discount->max_discount_price = $request->input("max_discount_price") ? str_replace(",", "", $request->max_discount_price) : $discount->max_discount_price;
                $discount->is_user_specific = $request->is_user_specific ?? $discount->is_user_specific;
                $discount->is_product_specific = $request->is_product_specific ?? $discount->is_product_specific;
                $this->specifyUsers($request, $discount);
                $this->specifyProducts($request, $discount);
                $discount->code = $request->code ?? $discount->code;
                $discount->save();
                return response()->json(data: ["status" => "success", "message" => "تخفیف با موفقیت بروزرسانی شد"]);
            }
            return response()->json(data: ["status" => "error", "message" => "تخفیف یافت نشد"], status: 422);
        } catch (Exception $exception) {
            return response()->json(data: ["status" => "error", "message" => $exception->getMessage()], status: 503);
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $discountID
     * @return JsonResponse
     */
    public function destroy(int $discountID): JsonResponse
    {
        try {
            $discount = Discount::query()->find($discountID);
            if ($discount) {
                $discount->delete();
                return response()->json(data: ["status" => "success", "message" => "تخفیف با موفقیت حذف شد"]);
            }
            return response()->json(data: ["status" => "error", "message" => "تخفیف یافت نشد"], status: 422);
        } catch (Exception $exception) {
            return response()->json(data: ["status" => "error", "message" => "خطا در حذف تخفیف"], status: 503);
        }
    }


    public function bulkDestroy(Request $request): JsonResponse
    {
        try {
            Discount::query()->whereIn('id', $request->discount_ids)->delete();
            return response()->json(data: ["status" => "success", "message" => "تخفیف با موفقیت حذف شد"]);
        } catch (Exception $exception) {
            return response()->json(data: ["status" => "error", "message" => "خطا در حذف تخفیف"], status: 503);
        }
    }

    /**
     * Restore the specified resource from storage.
     * @param int $discountID
     * @return JsonResponse
     */
    public function restore(int $discountID): JsonResponse
    {
        try {
            $discount = Discount::query()->withTrashed()->find($discountID);
            if ($discount) {
                $discount->restore();
                return response()->json(data: ["status" => "success", "message" => "تخفیف با موفقیت بازیابی شد"]);
            }
            return response()->json(data: ["status" => "error", "message" => "تخفیف یافت نشد"], status: 422);
        } catch (Exception $exception) {
            return response()->json(data: ["status" => "error", "message" => "خطا در بازیابی تخفیف"], status: 503);
        }
    }

    /**
     * Return a Unique Random Code
     * @return JsonResponse
     */
    public function getRandomCode(): JsonResponse
    {
        return response()->json(data: ["status" => "success", "code" => Discount::getUniqueDiscountCode()]);
    }


    /**
     * filling discount user pivot table on updating
     * @param UpdateDiscountRequest $request
     * @param Builder|Discount $discount
     * @return void
     */
    private function setUserDiscountOnUpdate(UpdateDiscountRequest $request, Builder|Discount $discount): void
    {
        $discount->users()->sync(array_map(function ($user) {
            return $user['key'];
        }, $request->user_ids));
    }

    /**
     * filling discount product pivot table on updating
     * @param UpdateDiscountRequest $request
     * @param Builder|Discount $discount
     * @return void
     */
    private function setProductDiscountOnUpdate(UpdateDiscountRequest $request, Builder|Discount $discount): void
    {
        $discount->products()->sync(array_map(function ($product) {
            return $product['key'];
        }, $request->product_ids));
    }

    /**
     * update data to pivot table of discount user on storing
     * @param StoreDiscountRequest $request
     * @param Builder|Discount $discount
     * @return void
     */
    private function setUserDiscountOnStore(StoreDiscountRequest $request, Builder|Discount $discount): void
    {
        $discount->users()->sync($request->user_ids);
    }

    /**
     * update data to pivot table of discount product on storing
     * @param StoreDiscountRequest $request
     * @param Builder|Discount $discount
     * @return void
     */
    private function setProductDiscountOnStore(StoreDiscountRequest $request, Builder|Discount $discount): void
    {
        $discount->products()->sync($request->product_ids);
    }

    /**
     * Remove data from pivot table of discount user
     * @param Discount|Builder $discount
     * @return void
     */
    private function unsetUserDiscount(Discount|Builder $discount): void
    {
        $discount->users()->detach();
    }

    /**
     * Remove data from pivot table discount product
     * @param Discount|Builder $discount
     * @return void
     */
    private function unsetProductDiscount(Discount|Builder $discount): void
    {
        $discount->products()->detach();
    }

    /**
     * set value to related tables if discount is user specific
     * @param UpdateDiscountRequest $request
     * @param Discount|Builder $discount
     * @return void
     */
    private function specifyUsers(UpdateDiscountRequest $request, Discount|Builder $discount): void
    {
        if ($request->input("is_user_specific"))
            $this->setUserDiscountOnUpdate($request, $discount);
        else
            $this->unsetUserDiscount($discount);
    }

    /**
     * set value to related tables if discount is product specific
     * @param UpdateDiscountRequest $request
     * @param Discount|Builder $discount
     * @return void
     */
    private function specifyProducts(UpdateDiscountRequest $request, Discount|Builder $discount): void
    {
        if ($request->input("is_product_specific"))
            $this->setProductDiscountOnUpdate($request, $discount);
        else
            $this->unsetProductDiscount($discount);
    }
}
