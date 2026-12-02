<?php

namespace App\Listeners;

use App\Events\StoreTransactionEnrolFreeCourseEvent;
use App\Models\Order;
use App\Models\Transaction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class StoreTransactionEnrolFreeCourseListener
{
    /**
     * Create the event listener.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     *
     * @param StoreTransactionEnrolFreeCourseEvent $event
     * @return void
     * @throws \Illuminate\Http\Client\RequestException
     */
    public function handle(StoreTransactionEnrolFreeCourseEvent $event)
    {
        $transaction = new Transaction();
        $transaction->user_id = $event->orderItem->user_id;
        $transaction->description = "ثبت نام در " . $event->orderItem->getType() . " " . $event->orderItem->getProductTitle($event->orderItem)['title'];
        $transaction->price = $event->orderItem->price;
        $transaction->concern = "gateway";
        $transaction->is_success = true;
        $transaction->type = "increase";
        $transaction->by_user = $event->orderItem->user_id;
        $transaction->save();
        Order::query()->find($event->orderItem->order_id)->update(["transaction_id" => $transaction->id]);
    }
}
