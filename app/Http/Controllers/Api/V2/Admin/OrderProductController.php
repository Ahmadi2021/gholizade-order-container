<?php

namespace App\Http\Controllers\Api\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderProductController extends Controller
{

    public function filterUsersByItems(Request $request): JsonResponse
    {
        try {
            $usersHaveItems = [];
            $usersDontHaveItems = [];
            $users = $request->user_ids;
            if ($request->has('with_items') and !empty($request->with_items)) {
                foreach ($request->with_items as $key => $item) {
                    $result = OrderItem::query()
                        ->where('verified', true)
                        ->where('item_id', $item)
                        ->pluck('user_id')
                        ->unique()
                        ->toArray();
                    if ($key) {
                        $usersHaveItems = array_intersect($usersHaveItems, $result);
                    } else {
                        $usersHaveItems = $result;
                    }
                }

                // $usersHaveItems = OrderItem::query()
                //     ->where('verified', true)
                //     ->whereIn('item_id', $request->with_items)
                //     ->pluck('user_id')
                //     ->unique()
                //     ->toArray();
            }

            $usersHaveItems = array_intersect($users, $usersHaveItems);

            if (!$request->has('without_items') or empty($request->without_items))
                return response()
                    ->json(data: [
                        "status" => "success",
                        "message" => "کاربران با موفقیت دریافت شد",
                        "data" => [
                            "user_ids" => $usersHaveItems
                        ]
                    ]);

            if (is_array($request->without_items) and !empty($request->without_items))
                $usersDontHaveItems = OrderItem::query()
                    ->where('verified', true)
                    ->whereIn('user_id', $usersHaveItems)
                    ->whereIn('item_id', $request->without_items)
                    ->pluck('user_id')
                    ->unique()
                    ->toArray();

            return response()->json(data: [
                "status" => "success",
                "message" => "کاربران با موفقیت دریافت شد",
                "data" => [
                    "user_ids" => array_diff($usersHaveItems, $usersDontHaveItems)
                ]
            ]);
        } catch (Exception $e) {
            Log::error(message: "filter-users-by-items:" . PHP_EOL . "Line:" . $e->getLine() . PHP_EOL . "Message:" . $e->getMessage() . PHP_EOL . "Code:" . $e->getCode() . PHP_EOL . "File:" . $e->getFile());
            return response()->json(data: ["status" => "error", "massage" => "بروز خطا در دریافت کاربران", "data" => null], status: 422);
        }
    }
}
