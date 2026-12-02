<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Order extends Model
{
    use HasFactory, SoftDeletes;

    const INDIVIDUAL_INSTALLMENT_PAY = "individual_installment_pay";

    const FAILED_ENROLL_PRODUCT_MESSAGE = "متاسفانه هنگام ثبت نام خطایی رخ داده و مبلغ محصول بزودی به کیف پول شما عودت داده خواهد شد";
    const TELEGRAM_COURSE = "telegram_course";
    const VERIFIED = true;
    const NOT_VERIFIED = false;
    const FREE = 0;
    const IS_CAPITAL = 8;
    const DELAY = 17 * 60;
    const PAYMENT_METHOD_MONEYBAG = "MONEY BAG";
    const PAYMENT_METHOD_CASH = "CASH";
    const PAYMENT_METHOD_CUSTOM = "custom_payment";
    const TAX = "tax";
    const UNSUCCESSFUL_ORDER_CAMPAIGN_ID = 1000;
    protected $table = "orders";
    protected $fillable = ["verified", "transaction_id"];
    protected $casts = [
        "verified" => "boolean",
    ];

    public static function getTotalPrice(Order $order): int
    {
        $total = 0;
        foreach ($order->orderItems as $item)
            $total += ($item->price * $item->qty);
        return $total;
    }

    public static function getProductPrice(int $itemId, int $packageId = null, $serviceItems = []): array
    {
        $data = [
            "item_id" => $itemId,
            "package_id" => $packageId,
            "service_items" => $serviceItems,
        ];
        $response = Http::acceptJson()
            ->baseUrl(config("services.ContentContainer.domainV2"))
            ->post(url: "/admin/post/get/today/price", data: $data);
        if (!$response->successful()) {
            Log::error("get-product-price:", $response->json());
            return [];
        }
        return $response->json()["data"];
    }

    public static function getUserName(int $userId): string
    {
        $response = Http::acceptJson()
            ->baseUrl(url: config("services.UserContainer.domainV2"))
            ->get(url: "/admin/profile/user/name/" . $userId);
        if (!$response->successful()) {
            Log::error("get-user-name:", $response->json());
            return "نامشخص";
        }
        return $response->json()["data"] ?? "نامشخص";
    }

    /**
     * Relationship between transmission and order is one to many
     * @return BelongsTo
     */
    public function transmission(): BelongsTo
    {
        return $this->belongsTo(Transmission::class, "transport_id");
    }

    /**
     * Relationship between state and order is one to many
     * @return BelongsTo
     */
    public function state(): BelongsTo
    {
        return $this->belongsTo(related: OrderState::class, foreignKey: "order_state_id", ownerKey: "id");
    }

    /**
     * Relationship between order and order item is one to many
     * @return HasMany
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, "order_id");
    }

    /**
     * Query where transport-id not equal to null
     * @param Builder $query
     * @return Builder
     */
    public function scopePhysicalOrder(Builder $query): Builder
    {
        return $query->whereNotNull("transport_id");
    }

    /**
     * Query where order state not equal to done
     * @param Builder $query
     * @return Builder
     */
    public function scopeNotDone(Builder $query): Builder
    {
        return $query->where("order_state_id", "!=", OrderState::DONE);
    }

    /**
     * get verified orders
     * @param Builder $query
     * @return Builder
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->where("verified", self::VERIFIED);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where("title", OrderState::PENDING);
    }

    public function getUserAddress($addressID)
    {
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::acceptJson()->post($baseUrl . "/detailUserAddress", ["address_id" => $addressID])->throw();
        return $response->successful() ? $response->object()->data : false;
    }

    public function isNeededAddress($itemID): bool|null

    {
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()->post($baseUrl . "/getPostInfo", ["item_id" => $itemID]);
        return $response->successful() ? $response->object()->data->need_address : null;
    }

    /**
     * Relationship between discount and order is one to one
     * @return BelongsTo
     */
    public function discountObject(): BelongsTo
    {
        return $this->belongsTo(Discount::class, "discount_id");
    }

    public function getPayedPrice()
    {
        return $this->total_price - $this->discount + $this->transport_price;
    }

    public function getUserDetail()
    {
        $userDetailRequest = Http::baseUrl(config('services.UserContainer.domain'))->post('fetchUserInOrderDetail', ['user_id' => $this->user_id]);
        if ($userDetailRequest->successful())
            return $userDetailRequest->json();
        return null;
    }

    public function getBankTitle()
    {
        $bank = Bank::query()->where('name', $this->payment_method)->first();
        if ($bank)
            return $bank->fa_title;
        return "";
    }

    /**
     * Query where orders has not verified
     * @param Builder $query
     * @return Builder
     */
    public function scopeNotVerified(Builder $query): Builder
    {
        return $query->where("verified", false);
    }

    /**
     * Query with user-id
     * @param Builder $query
     * @param int $userId
     * @return Builder
     */
    public function scopeWhereUser(Builder $query, int $userId): Builder
    {
        return $query->where("user_id", $userId);
    }

    /**
     * Relationship between order and transaction is one to one
     * @return BelongsTo
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, "transaction_id", "id");
    }

    public function orderItemServices(): HasManyThrough
    {
        return $this->hasManyThrough(related: OrderItemService::class, through: OrderItem::class, firstKey: "order_id", secondKey: "order_item_id");
    }

    public function user()
    {
        return $this->setConnection('usercontainer')->belongsTo(User::class, 'user_id');
    }

    public function orderInstallments(): HasMany
    {
        return $this->hasMany(OrderInstallments::class, 'order_id');
    }
}
