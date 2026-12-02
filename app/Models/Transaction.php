<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Transaction extends Model
{
    use HasFactory, SoftDeletes;

    public static string $landingProfileDescription = 'تکمیل پروفایل';
    protected $table = "transactions";
    protected $casts = [
        "is_verified" => "boolean",
        "is_success" => "boolean",
    ];
    const  INSTALLMENT = "1";
    const  WITHOUT_INSTALLMENT = "0";
    const FREE = "free";

    const MONETARY = "monetary";
    const SPECIAL_LINK_ORDER = "special_link_order";
    const INDIVIDUAL_INSTALLMENT_PAY = "individual_installment_pay";
    const DIRECT_INSTALLMENT_ORDER = "direct_installment_order";
    protected $fillable = ["is_verified"];
    const GATEWAY = "gateway";
    const CARD = "card";
    const CASH = "cash";
    const DIRECT_ORDER = "direct_order";
    const MONEYBAG = "moneybag";
    const COMMISSION = "commission";
    const REDUCE_MONEYBAG = "reduce_moneybag";
    const CHECKOUT = "checkout";
    const GIFT = "gift";
    const SUBSCRIBE_GIFT = "subscribe_gift";
    const REFERRAL_GIFT = "referral_gift";
    const CUSTOM_PAYMENT = "custom_payment";
    const ACCOUNTANT_PERMISSION = "accountant";
    const INSTALLMENT_PERMISSION = "installment_management";
    const PAYPAL = "paypal";
    const ACCOUNT = "account";
    const ZARINPAL = "zarinpal";
    const  INCREASE_TYPE = "increase";
    const DECREASE_TYPE = "decrease";
    const REFUND = "refund";

    public static function getConcern(): array
    {
        return [
            self::CARD,
            self::CASH,
            self::MONEYBAG,
            self::COMMISSION,
            self::REDUCE_MONEYBAG,
            self::CHECKOUT,
            self::GIFT,
            self::ACCOUNT,
            self::ZARINPAL,
            self::PAYPAL,
            self::SUBSCRIBE_GIFT,
            self::REFERRAL_GIFT,
            self::CUSTOM_PAYMENT,
            self::REFUND,
        ];
    }

    public function getType(): string
    {
        return match ($this->concern) {
            "gateway" => "پرداخت اینترنتی",
            "card" => "کارت به کارت",
            "cash" => "پرداخت نقدی",
            "moneybag" => "شارژ کیف پول",
            "commission" => "کمیسیون خرید",
            "reduce_moneybag" => "کسر از کیف پول",
            "checkout" => "تسویه حساب",
            "gift" => "دوره هدیه",
            "subscribe_gift" => "اشتراک هدیه",
            "referral_gift" => "هدیه رفرال",
            "custom_payment" => "پرداخت خاص",
            "refund" => "بازگشت وجه",
            "account" => "حساب به حساب",
            "zarinpal" => "محصول زرین پال",
            "paypal" => "پی پال",
            default => "",
        };
    }

    /**
     * Query where transactions are verified
     * @param Builder $query
     * @return Builder
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->where("is_verified", true);
    }

    /**
     * Query where transactions are pending to verifying
     * @param Builder $query
     * @return Builder
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where("is_verified", false);
    }

    /**
     * Check the user has accountant permission or not
     * @param int $userId
     * @return bool
     */
    public static function checkUserAccess(int $userId): bool
    {
        $response = Http::acceptJson()
            ->baseUrl(config("services.UserContainer.domain"))
            ->post(url: "/Admin/user/permission/check/" . Transaction::ACCOUNTANT_PERMISSION, data: ["user_id" => $userId]);
        if (!$response->successful()) {
            Log::error($response->status());
            return false;
        }
        return (bool)$response->json()["data"];
    }

    public static function installmentPermission(int $userId): bool
    {
        $response = Http::acceptJson()
            ->baseUrl(config("services.UserContainer.domain"))
            ->post(url: "/Admin/user/permission/check/" . Transaction::INSTALLMENT_PERMISSION, data: ["user_id" => $userId]);
        if (!$response->successful()) {
            Log::error($response->status());
            return false;
        }
        return (bool)$response->json()["data"];
    }

    /**
     * Relationship between order and transaction is one to one
     * @return HasOne
     */
    public function order(): HasOne
    {
        return $this->hasOne(Order::class, "transaction_id", "id");
    }

    public function orderInstallment(): HasOne
    {
        return $this->hasOne(OrderInstallments::class, 'transaction_id');
    }

    /**
     * Relationship between transaction and order-item is many to many
     */
    public function orderItems(): BelongsToMany
    {
        return $this->belongsToMany(
            related: OrderItem::class,
            table: "order_item_transaction",
            foreignPivotKey: "transaction_id",
            relatedPivotKey: "order_item_id");
    }

    public function getItems()
    {
        $products = [];
        if ($this->order) {
            foreach ($this->order->orderItems as $orderItem) {
                $products[] = $orderItem->getProductTitle($orderItem)['title'];
            }
        }

        return implode(',', $products);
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
     * Query with concern
     * @param Builder $query
     * @param string $concern
     * @return Builder
     */
    public function scopeWithConcern(Builder $query, string $concern): Builder
    {
        return $query->where("concern", $concern);
    }

    /**
     * Query with eager-loading order-items through order
     * where order-item-ids contains the inputs
     * @param Builder $query
     * @param array $orderItemIds
     * @return Builder
     */
    public function scopeWithOrderItems(Builder $query, array $orderItemIds): Builder
    {
        return $query->with("order.orderItems")
            ->whereHas("order.orderItems", fn(Builder $query) => $query
                ->whereIn("order_items.id", $orderItemIds));
    }

    /**
     * Query with type
     * where equal to increase or decrease
     * @param Builder $query
     * @param string $type
     * @return Builder
     */
    public function scopeWithType(Builder $query, string $type): Builder
    {
        return $query->where("type", $type);
    }

    public function userInfo(): Attribute
    {
        return Attribute::make(get: fn($value) => $this->getUserInfo());
    }

    public function getUserInfo()
    {
        $data = ["user_id" => $this->user_id];
        $response = Http::acceptJson()
            ->baseUrl(config('services.UserContainer.domain'))
            ->post(url: '/fetchUserSummeryDetail', data: $data);
        if (!$response->successful()) {
            Log::error("fetch-user-info:", $response->json());
            return [];
        }
        return $response->json()["data"];
    }

    public function user()
    {
        return $this->setConnection('usercontainer')->belongsTo(User::class, 'user_id');
    }

    public function byUser()
    {
        return $this->setConnection('usercontainer')->belongsTo(User::class, 'by_user');
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where("is_verified", true)->where("is_success", true);
    }

    public function scopeIncreaseType(Builder $query): Builder
    {
        return $query->where("type", self::INCREASE_TYPE);
    }

    public static function getRelatedConcern(string $paymentMethod): string
    {
        return match ($paymentMethod) {
            Order::PAYMENT_METHOD_MONEYBAG => self::REDUCE_MONEYBAG,
            Order::PAYMENT_METHOD_CASH => self::CASH,
            Order::PAYMENT_METHOD_CUSTOM => self::CUSTOM_PAYMENT,
            default => self::GATEWAY,
        };
    }

    public function paymentWithMoneybag(int $paymentPrice, int $userId = 0): bool
    {
        if (empty($userId))
            return false;

        $response = Http::acceptJson()
            ->baseUrl(config("services.UserContainer.domain"))
            ->post(
                url: "/moneybag/withdraw",
                data: [
                    "user_id" => $userId,
                    "value" => $paymentPrice
                ]);
        if (!$response->successful()) {
            Log::error("payment_price:" . $paymentPrice);
            Log::error("remove-from-user's-moneybag:" . PHP_EOL, $response->json());
            return false;
        }
        return $response->ok();
    }

    public static function makeLog(array $data): self
    {
        $transaction = new self();
        $transaction->user_id = $data["user_id"];
        $transaction->price = $data["price"];
        $transaction->description = "پرداخت سفارش " . $data["order_id"];
        $transaction->is_success = $data["status"] == 'success';
        $transaction->concern = $data["payment_method"];
        $transaction->transaction_id = $data["ref_id"];
        $transaction->type = "increase";
        $transaction->by_user = $data["user_id"];
        if ($data["payment_method"] == self::REDUCE_MONEYBAG) {
            $transaction->type = "decrease";
        }
        $transaction->save();
        return $transaction;
    }

    public function completedIncreaseType(): bool
    {
        return ($this->type === self::INCREASE_TYPE and $this->is_success === true and $this->is_verified === true);
    }

    public function transactionSource()
    {
        return $this->belongsTo(TransactionSource::class, "transaction_source_id");
    }

    public static function installmentTransactionDescription(string $number): string
    {
        return sprintf(' (پرداخت قسط %s ) ', $number);
    }

    public static function getUserName($userId)
    {
        $response = Http::acceptJson()
            ->baseUrl(config('services.UserContainer.domainV2'))
            ->get('admin/profile/user/name/'.$userId);
        if (!$response->successful()) {
            Log::error($response->status());
            return '';
        }
        return $response->json()['data'];

    }
}
