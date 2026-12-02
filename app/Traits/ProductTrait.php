<?php

namespace App\Traits;

use App\Models\Discount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

trait ProductTrait
{
    private Response $response;
    private array $data = [];
    private int $stock;
    private string $title = "";
    private string $itemType = "";
    private int $userId;
    private Discount|Builder|Collection|null $discountObject = null;
    private int $discountValue = 0;
    private int $userMoneyBag = 0;

    public function findStock(int $packageId): void
    {
        if (in_array($this->itemType, OrderItem::$dontCheckStock)) {
            $this->setStock(OrderItem::INFINITY);
        }
        if (!isset($this->stock)) {
            $this->response = Http::acceptJson()
                ->baseUrl(config("services.ContentContainer.domain"))
                ->get(url: "/checkProductStock?", query: http_build_query(["package_id" => $packageId]));
            if (!$this->response->successful()) {
                Log::error("check-product-stock:", $this->response->json());
                $this->setStock(stock: 0);
            }
            $this->setStock(stock: response()->json()["data"]["qty"]);
        }
    }

    public function checkStock(?int $qty = 1): bool
    {
        return ($this->stock >= $qty);
    }

    public function getReagent(): int
    {
        return 0;
    }

    public function findProduct(FormRequest $request): array
    {
        $this->setItemType(itemType: $request->item_type);

        $this->response = Http::acceptJson()
            ->baseUrl(config("services.ContentContainer.domainV2"))
            ->post(url: "/admin/post/package/info", data: [
                "post_id" => $request->item_id,
                "package_id" => $request->package_id,
                "service_items" => $request->service_items,
            ]);
        if (!$this->response->successful()) {
            Log::error("find-product:" . PHP_EOL, $this->response->json());
            return [];
        }
        $this->title = $this->response->json()["data"]["title"];
        return $this->response->json()["data"];
    }


    /**
     * @param string $itemType
     */
    public function setItemType(string $itemType): void
    {
        $this->itemType = $itemType;
    }

    /**
     * @param int $userId
     */
    public function setUserId(int $userId): void
    {
        $this->userId = $userId;
    }

    /**
     * @param int $stock
     */
    public function setStock(int $stock): void
    {
        $this->stock = $stock;
    }


    public function calculateDiscount(Order $order, string $discountCode = ""): void
    {
        if (empty($discountCode)) {
            $this->setDiscountValue(discountValue: 0);
            return;
        }
        $this->discountObject = Discount::getDiscount(code: $discountCode);
        if (is_null($this->discountObject)) {
            $this->setDiscountValue(discountValue: 0);
            return;
        }
        if ($this->discountObject->validate(order: $order, userId: $this->getUserId()))
            $this->setDiscountValue(discountValue: $this->discountObject->calculateDiscountValue(order: $order));
    }

    /***** Getter  *****/
    /**
     * @return string
     */
    public function getItemType(): string
    {
        return $this->itemType;
    }

    public function getDiscountValue(): int
    {
        return $this->discountValue;
    }

    /**
     * @return int
     */
    public function getUserId(): int
    {
        return $this->userId;
    }


    public function getTransportPrice(): int
    {
        return 0;
    }

    /**
     * @param int $discountValue
     */
    public function setDiscountValue(int $discountValue): void
    {
        $this->discountValue = $discountValue;
    }

    public function verifyingMoneyBag(): void
    {
        $this->response = Http::acceptJson()
            ->baseUrl(config("services.UserContainer.domain"))
            ->post(url: "/moneybag/balance", data: ["user_id" => $this->getUserId()]);
        if (!$this->response->successful()) {
            Log::error("verifying-moneybag:" . PHP_EOL, $this->response->json());
            $this->setUserMoneyBag(userMoneyBag: 0);
        }
        $this->setUserMoneyBag(userMoneyBag: $this->response->json()["balance"]);
    }

    /**
     * @return int
     */
    public function getUserMoneyBag(): int
    {
        return $this->userMoneyBag;
    }

    /**
     * @param int $userMoneyBag
     */
    public function setUserMoneyBag(int $userMoneyBag): void
    {
        $this->userMoneyBag = $userMoneyBag;
    }

    public function calculateTax(int $totalPrice, int $tax = 0): int
    {
        return (empty($tax))
            ? 0
            : ($totalPrice * ($tax / 100));
    }

    public function getRedirectUrl(string $type = Transaction::MONEYBAG): string
    {
        return match (true) {
            ($type === Transaction::MONEYBAG) => env('APP_URL') . '/verifyIncreaseMoneybag',
            ($type === Transaction::DIRECT_ORDER) => env('APP_URL') . '/verify/direct/order',
            ($type === Transaction::SPECIAL_LINK_ORDER) => env('APP_URL') . '/verifyOrderSpecialInstallmentPayment',
            ($type === Transaction::DIRECT_INSTALLMENT_ORDER) => env('APP_URL') . '/verifyDirectOrder',
            ($type === Transaction::INDIVIDUAL_INSTALLMENT_PAY) => env('APP_URL') . '/verify/installment/individualPay',
            default => env('APP_URL') . '/verifyOrderPayment'
        };
    }
}
