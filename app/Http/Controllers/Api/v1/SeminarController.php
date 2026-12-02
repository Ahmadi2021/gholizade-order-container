<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;

class SeminarController extends Controller
{
    public function getMySeminars(Request $request)
    {
        $orders = OrderItem::query()->verified()->whereUser($request->user_id)->webinarOrSeminar()->latest()->get();
        $data = [];
        if (count($orders) == 0) {
            return Response::json([]);
        }
        foreach ($orders as $key => $order) {
            $getSerialOfTicket = Http::acceptJson()->baseUrl(config('services.UserContainer.domain'))->post('getSerialOfTicket', ['order_id' => $order->id, 'user_id' => $request->user_id]);
            $data[$key] = [
                'order_id' => $order->id,
                'serial' => $getSerialOfTicket->json()['serial'],
                'post_id' => $order->item_id,
            ];
        }

        $getSeminarDetail = Http::acceptJson()->baseUrl(config('services.ContentContainer.domain'))->post('getSeminarDetailFromProfile', ['data' => $data]);
        return $getSeminarDetail->json();
    }
}
