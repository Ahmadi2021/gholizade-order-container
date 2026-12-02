<?php

namespace App\Jobs;

use App\Http\Controllers\ProductController;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Transaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HandleReserveOrderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private int $orderId;
    private OrderItem|Collection|Builder $orderItems;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(int $orderId, private ?int $moneyBay = null, private $installments = null)
    {
        $this->orderId = $orderId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $order = Order::query()->find($this->orderId);
        if (!$order) {
            return;
        }
        if ($order->verified)
            return;
        $this->orderItems = $order->orderItems;
        if ($this->moneyBay) {
            $this->storeTransactionLog($order->user_id, $this->moneyBay, $order->id, "error", "reduce_moneybag");
        }
        if ($order->is_installment) {
            $this->installments = $this->changeToJsonDecode($this->installments);
            $transactionPrice = str_replace(',', '', $this->installments[0]->price);
        } else
            $transactionPrice = $order->total_price - $order->discount - $this->moneyBay;

        $this->storeTransactionLog($order->user_id, $transactionPrice, $order->id, "error", "gateway");
        $products = [];
        if ($this->orderItems->isNotEmpty()) {
            (new ProductController())->restoreQuantity(orderItems: $this->orderItems);
            $this->orderItems->map(function (OrderItem $item) use (&$products) {
                $products[] = $item->post->title;
                $item->setConnection('mysql');
                $item->order_id = null;
                $item->verified = false;
                $item->save();
            });
        }
        if ($order->is_installment) {
            $this->orderItems->map(function ($orderItem) {
                $orderItem->delete();
            });
        }
        $this->addUserToUnsuccessfulOrderCampaign($order->user_id, $products);
        $order->delete();
    }

    public function changeToJsonDecode($installmentsObj)
    {
        $encodeInstallment = json_encode($installmentsObj);
        return json_decode($encodeInstallment);
    }

    private function storeTransactionLog($user_id, $price, $order, $status, $paymentMethod, $ref_id = "")
    {
        $transaction = new Transaction();
        $transaction->user_id = $user_id;
        $transaction->price = $price;
        $transaction->description = "پرداخت سفارش " . $order;
        if ($status == 'error')
            $transaction->description .= $this->cartItemName();
        $transaction->is_success = $status == 'success';
        $transaction->concern = $paymentMethod;
        $transaction->transaction_id = $ref_id;
        $transaction->type = "increase";
        $transaction->by_user = $user_id;
        $transaction->save();
        if ($paymentMethod == "reduce_moneybag") {
            $transaction->type = "decrease";
            $transaction->save();
        }
    }

    private function cartItemName()
    {
        return $this->orderItems
            ->map(fn($orderItem) => $orderItem->getProductTitle($orderItem)['title'])
            ->implode(', ');
    }

    private function addUserToUnsuccessfulOrderCampaign(int $userId, $products)
    {
        $response = Http::acceptJson()
            ->baseUrl(config('services.CrmContainer.domain'))
            ->post('/customers/add', [
                'user_id' => $userId,
                'campaign_id' => Order::UNSUCCESSFUL_ORDER_CAMPAIGN_ID,
                'event_type' => 'failed_order',
                'description' => 'خرید محصولات : ' . implode(',', $products) . PHP_EOL . 'زمان خرید : ' . jdate()->format('Y-m-d H:i:s'),
            ]);
        if (!$response->successful())
            Log::error('unsuccessful order campaign', $response->json());

    }


}
