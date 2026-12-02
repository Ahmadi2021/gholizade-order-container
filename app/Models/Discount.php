<?php

namespace App\Models;

use Exception;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Discount extends Model
{
    use HasFactory, SoftDeletes;

    private Collection $products;
    private Collection $carts;
    private Discount $discount;
//    private bool $userLogin
    private $user;
    const TYPE_PERCENTAGE = true;
    const TYPE_CONSTANT = false;
    const DISCOUNT_CODE_LENGTH = 6;
    const UNAUTHORIZED = "UNAUTHORIZED";

    protected $table = "discounts";
    protected $casts = [
        "first_order" => "boolean",
        "is_percentage" => "boolean",
    ];

    /**
     * set inputs to check discount
     * @param Discount $discount
     * @param $userID
     * @param array $carts
     * @return void
     * @throws Exception
     */
    public function inputs(Discount $discount, $userID = null, array $carts = []): void
    {
        $this->user = $userID;
        empty($carts) ? $this->setCarts() : $this->carts = collect($carts);
        $this->setDiscount($discount);
    }


    /**
     * Check the discount code is not duplicate
     * @param string $discountCode
     * @return bool|JsonResponse
     */
    private static function checkDuplicateDiscountCode(string $discountCode): bool|JsonResponse
    {
        try {
            $discountCodes = self::all("code");
            return $discountCodes->contains(["code" => $discountCode]);
        } catch (Exception $exception) {
            return response()->json(data: ["status" => "error", "message" => "امکان ارائه سرویس وجود ندارد"], status: 503);
        }
    }


    /**
     * check the discount code related to a specific user or not
     * @return bool|string
     */
    public function checkUserSpecification(): string|bool
    {
        if ($this->discount->is_user_specific) {
            if (is_null($this->user))
                return false;
            foreach ($this->discount->discountUsers as $item) {
                if ($item->user_id == $this->user)
                    return true;
            }
            return self::UNAUTHORIZED;
        }
        return true;
    }

    /**
     * check the discount code related to a specific product or not
     *
     * @return bool
     */

    public function checkProductSpecification(): bool
    {
        if ($this->discount->is_product_specific) {
            $this->products = $this->getProductSpecificList();
            if ($this->carts->isNotEmpty())
                foreach ($this->carts->toArray() as $item)
                    if ($this->hasContainedProduct($item))
                        return true;
            return false;
        }
        return true;
    }

    /**
     * Get order item
     * @param $userID
     * @return Collection|array
     * @throws Exception
     */
    private function getOrderItem($userID): Collection|array
    {
        try {
            return OrderItem::query()->whereUser($userID)->notVerified()->get();
        } catch (Exception $exception) {
            throw  new Exception($exception->getMessage());
        }
    }

    /**
     * determine that discount code related to a specific product or not
     * @param $item
     * @return bool
     */
    private function hasContainedProduct($item): bool
    {
        foreach ($this->products as $product) {
            if ($product->product_id == $item["item_id"])
                return true;
        }
        return false;
    }

    /**
     * Get a specific user from user container
     * to check that owner code is correctly
     * @param $userID
     * @return PromiseInterface|Response
     * @throws RequestException
     */
    public static function getUser($userID): PromiseInterface|Response
    {
        $baseUrl = config("services.UserContainer.domain");
        return Http::acceptJson()->post($baseUrl . "/fetchUserSummeryWithPhoneDetail", ["user_id" => $userID])->throw();
    }

    /**
     * check the cart to has minimum total price
     * to using discount code
     * @return bool
     * @throws Exception
     */
    public function checkMinOrder(): bool
    {
        if ($this->discount->min_order_price)
            return $this->discount->min_order_price < $this->getTotalCart($this->carts);
        return true;
    }

    /**
     * check the discount price not over than specified price
     * @return bool
     * @throws Exception
     */
    private function hasMaxDiscount(): bool
    {
        return $this->discount->max_discount_price ?? false;
    }

    /**
     * Calculate discount from carts
     * @param Discount $discount
     * @return int|float
     * @throws Exception
     */
    public function calculateFromCart(Discount $discount): int|float
    {
        $this->setDiscount($discount);
        if ($discount->is_percentage) {
            $cartTotalPrice = $discount->getTotalCart(cart: $this->carts);
            $discountPrice = $cartTotalPrice * ($discount->value / 100);
            if ($this->hasMaxDiscount() && $discount->max_discount_price < $cartTotalPrice)
                $discountPrice = $discount->max_discount_price * ($discount->value / 100);
        } else
            $discountPrice = $this->getValidDiscountValue();
        /*$discountPrice = ($discount->is_percentage == self::TYPE_PERCENTAGE)
            ? self::getTotalCart(cart: $this->carts) * ($discount->value / 100)
            : $this->getValidDiscountValue();//discount->value;
        if ($this->hasMaxDiscount() && $discount->max_discount_price < $discountPrice)
            $discountPrice = $discount->max_discount_price;*/
        return $discountPrice;
    }

    /**
     * Calculate discount from order item
     * @param Discount $discount
     * @param OrderItem|Collection $orderItems
     * @return int|float
     * @throws Exception
     */
    public function calculateFromOrderItem(Discount $discount, OrderItem|Collection $orderItems): int|float
    {
        $this->setDiscount($discount);
        if ($discount->is_percentage) {
            $orderTotalPrice = OrderItem::getTotalPrice(orderItems: $orderItems);
            $discountPrice = $orderTotalPrice * ($discount->value / 100);
            if ($discount->max_discount_price && $discount->max_discount_price < $orderTotalPrice)
                $discountPrice = $discount->max_discount_price * ($discount->value / 100);
        } else
            $discountPrice = $this->getValidDiscountValue();
        /*$discountPrice = ($discount->is_percentage == self::TYPE_PERCENTAGE)
            ? OrderItem::getTotalPrice(orderItems: $orderItems) * ($discount->value / 100)
            : $this->getValidDiscountValue();
        if ($this->hasMaxDiscount() && $discount->max_discount_price < $discountPrice)
            $discountPrice = $discount->max_discount_price;*/
        return $discountPrice;
    }

    /**
     * @throws Exception
     */
    public function checkMaxDiscount(Discount $discount)
    {
        $this->calculateFromCart($discount);
    }

    /**
     * get total cart or order item
     *
     * @param $cart
     * @return float|int
     */
    private function getTotalCart($cart): float|int
    {
        $total = 0;
        if (empty($cart))
            return $total;
        if (isset($this->user)) {
            foreach ($cart as $orderItem) {
                if ($this->is_product_specific and !in_array($orderItem->item_id, $this->getProductDiscountList()))
                    continue;
                $total += ($orderItem->price * $orderItem->qty);
                $total += $orderItem->calculateServicesPrice();
            }
        } else {
            array_map(function ($item) use (&$total) {
                if ($this->is_product_specific and !in_array($item["item_id"], $this->getProductDiscountList()))
                    return;
                $total += ($item["price"] * $item["qty"]);
                if (array_key_exists("service_items", $item) and !empty($item["service_items"])) {
                    foreach ($item["service_items"] as $serviceItem) {
                        $servicePrice = OrderItem::getServicePrice(serviceItemId: $serviceItem);
                        $total += (!empty($servicePrice)) ? $servicePrice["price"] : 0;
                    }
                }
            }, $cart->toArray());
        }
        return $total;
    }

    /**
     * Get a specific product from content container
     * to check the discount code related to this correctly
     *
     * @param $productID
     * @return PromiseInterface|Response
     * @throws RequestException
     */
    private static function getProduct($productID): PromiseInterface|Response
    {
        $baseUrl = config("services.ContentContainer.domain");
        return Http::acceptJson()->throw()->get($baseUrl . "/product/", ["product_id" => $productID])->throw(); /// route ????
    }

    /**
     * get a unique discount code
     * @return string
     */
    public static function getUniqueDiscountCode(): string
    {
        $discountCode = "";
        for ($i = 0; $i < self::DISCOUNT_CODE_LENGTH; $i++) {
            $discountCode .= chr(rand(ord("A"), ord("Z")));//concat random character from A-Z
        }
        while (self::checkDuplicateDiscountCode($discountCode))
            $discountCode = self::getUniqueDiscountCode();
        return $discountCode;

    }

    /**
     * Counting usage of discount code
     * @param Builder|Discount $discount
     * @param int $qty
     * @return bool
     */
    public function usageCounter(Builder|Discount $discount, int $qty): bool
    {
        $discount->usage += $qty;
        return $discount->save();
    }

    /**
     * Increasing usage of discount code
     * @return bool
     */
    public function checkLimitUsage(): bool
    {
        return ($this->usage < $this->usable_count);
    }

    /**
     * Check expire date
     * @return bool
     */
    public function checkExpireDate(): bool
    {
        if (is_null($this->expired_at))
            return true;
        return now()->isBefore($this->expired_at);
    }

    /**
     * Relationship between user and discount is many to many
     * @return BelongsToMany
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            related: Discount::class,
            table: "discount_user",
            foreignPivotKey: "discount_id",
            relatedPivotKey: "user_id");
    }

    /**
     * Relationship between discount and product is many to many
     * @return BelongsToMany
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(
            related: Discount::class,
            table: "discount_product",
            foreignPivotKey: "discount_id",
            relatedPivotKey: "product_id");
    }

    /**
     * Get products by discount
     * Relationship between discount and products is one to many
     *
     * @return HasMany
     */
    public function discountProducts(): HasMany
    {
        return $this->hasMany(DiscountProducts::class, "discount_id");
    }

    /**
     * Relationship between discount and user is one to many
     * @return HasMany
     */
    public function discountUsers(): HasMany
    {
        return $this->hasMany(DiscountUsers::class, "discount_id");
    }

    /**
     * discount code must be Uppercase
     * @return Attribute
     */
    public function code(): Attribute
    {
        return Attribute::make(
            get: fn($value) => strtoupper($value),
            set: fn($value) => strtoupper($value),
        );
    }

    /**
     * query discount by code
     * @param Builder $query
     * @param string $code
     * @return Builder
     */
    public function scopeFindByCode(Builder $query, string $code): Builder
    {
        return $query->where("code", strtoupper($code));
    }

    /**
     * Set carts from order item when user logged in
     * @return void
     * @throws Exception
     */
    private function setCarts(): void
    {
        $this->carts = $this->getOrderItem($this->user);
    }

    private function getProductSpecificList(): Collection
    {
        return $this->products = $this->discount->discountProducts;
    }

    /**
     * Checking the user has not any orders yet
     * @param int $userId
     * @param int|null $orderId
     * @return bool
     */
    public function checkFirstOrder(int $userId, ?int $orderId = null): bool
    {
        return Order::query()
            ->where("total_price", "<>", 0)
            ->where(fn($query) => $query
                ->orWhere(fn($query) => $query
                    ->whereNull("discount_id")
                )->orWhere(fn($query) => $query
                    ->whereNotNull("discount_id")
                    ->where("discount", "<>", 0)
                )
            )->where("user_id", $userId)
            ->verified()
            ->where(fn($query) => (is_null($orderId)) ? $query : $query->where("id", "<>", $orderId))
            ->exists();
    }

    /**
     * Get discount by code
     * @param string $code
     * @return Discount|null
     */
    public static function getDiscount(string $code): Discount|null
    {
        return Discount::query()->findByCode($code)->first();
    }

    /**
     * Setter for discount
     * @param Discount $discount
     * @return void
     */
    public function setDiscount(Discount $discount): void
    {
        $this->discount = $discount;
    }

    /**
     * Relationship between discount and order is one to one
     * @return HasOne
     */
    public function order(): HasOne
    {
        return $this->hasOne(Order::class, "discount_id");
    }

    /**
     * @return float|int
     */
    private function getValidDiscountValue(): float|int
    {
        $totalCart = $this->getTotalCart($this->carts);
        return min($this->discount->value, $totalCart);
    }

    public function getUserDiscountList(): array
    {
        return $this->discountUsers()->pluck("user_id")->toArray();
    }

    public function getProductDiscountList(): array
    {
        return $this->discountProducts()->pluck("product_id")->toArray();
    }

    public function validate(Order $order, int $userId): bool
    {
        $expiration = $this->checkExpireDate();
        $limitation = $this->checkLimitation();
        $firstOrder = (!$this->first_order or !$this->checkFirstOrder(userId: $userId, orderId: $order->id));
        $minOrder = $this->hasMinOrder(order: $order);
        $productSpecification = $this->orderContainsSpecificProduct(order: $order);
        $userSpecification = $this->orderBelongsToSpecificUser(userId: $userId);
        return ($expiration and $limitation and $firstOrder and $minOrder and $productSpecification and $userSpecification);
    }

    public function hasMinOrder(?Order $order = null): bool
    {
        if (is_null($this->min_order_price))
            return true;
        $totalOrderPrice = 0;
        if (is_null($order))
            return false;
        if ($this->orderContainsSpecificProduct($order)) {
            $orderItems = $order->orderItems()->where("order_items.item_id", $order->orderItems()->first()->id)->get();
            foreach ($orderItems as $orderItem) {
                $totalOrderPrice += $orderItem->price * $orderItem->qty;
            }
        }

        if (empty($totalOrderPrice) and $order->orderItems()->exists()) {
            foreach ($order->orderItems as $orderItem) {
                $totalOrderPrice += ($orderItem->price * $orderItem->qty);
                if ($orderItem->services()->exists()) {
                    $totalOrderPrice += ($orderItem->services()->sum("price") * $orderItem->qty);
                }
            }
        }
        return ($this->min_order_price < $totalOrderPrice);
    }

    private function orderContainsSpecificProduct(Order $order): bool
    {
        if (!$this->is_product_specific)
            return true;
        $products = $order->orderItems()->pluck("item_id")->toArray();
        if (empty($products))
            return false;
        foreach ($products as $product)
            if ($this->discountProducts()->pluck("product_id")->contains($product))
                return true;

        return false;
    }

    private function orderBelongsToSpecificUser(?int $userId = null): bool
    {
        if (!$this->is_user_specific)
            return true;
        if (is_null($userId))
            return false;
        return $this->discountUsers()->where("user_id", $userId)->exists();
    }

    public function calculateDiscountValue(?Order $order = null): int
    {
        $discountPrice = 0;
        if (is_null($order))
            return $discountPrice;
        if ($this->is_percentage) {
            $orderTotalPrice = OrderItem::getTotalPrice(orderItems: $order->orderItems);
            $discountPrice = $orderTotalPrice * ($this->value / 100);
            if ($this->max_discount_price && ($this->max_discount_price < $orderTotalPrice))
                $discountPrice = $this->max_discount_price * ($this->value / 100);
        } else
            $discountPrice = $this->getValidDiscountValue();
        return $discountPrice;
    }

    public function changeUsage(int $qty): void
    {
        $this->usage += ($qty);
        $this->save();
    }

    private function checkLimitation(): bool
    {
        if (is_null($this->usable_count))
            return true;
        return ($this->usage < $this->usable_count);
    }
}
