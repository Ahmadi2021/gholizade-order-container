<?php

namespace App\Http\Controllers\Api\V2\Admin\Order;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OrderItemController extends Controller
{
    public function getPostIds($userId){
        $postIds = OrderItem::query()
            ->where('user_id', $userId)
            ->where('verified',1)
            ->groupBy('item_id')
            ->pluck('item_id');
        Log::info($postIds);
        if(!$postIds)
            return response()->json(['data' => []],422);
        $postsName = $this->getPostName($postIds);
        return response()->json(['data' => $postsName ]);
    }

    public function getPostName($postIds)
    {
        $response = Http::acceptJson()
            ->baseUrl(config('services.ContentContainer.domainV2'))
            ->post('/admin/post/names', ['postIds' => $postIds]);

        if (!$response->successful()) {
            Log::error('get post name error', $response->json());
            return [];
        }
        return $response->json()['postsName'];

    }
}
