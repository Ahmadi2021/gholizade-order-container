<?php

namespace App\Http\Controllers\Api\V2\Admin\Order\Rate;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\Rate\OrderRateStoreRequest;
use App\Http\Requests\Order\Rate\OrderRateUpdateRequest;
use App\Http\Resources\Order\Rate\OrderRateIndexResource;
use App\Http\Resources\Order\Rate\OrderRateShowResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRate;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class OrderRateController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function index()
    {
        $rates = OrderRate::query()
            ->orderBy('id', 'desc')
            ->get();
        return OrderRateIndexResource::collection($rates);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(OrderRateStoreRequest $request)
    {
        $rate = new OrderRate();
        $rate->title = $request->title;
        $rate->order_count = $request->order_count;
        $rate->save();
        return response()->json(['status' => 'success', 'message' => ' طبقه بندی مشتریان با موفقیت  ایجاد شد '], 200);
    }

    /**
     * Display the specified resource.
     *
     * @param int $id
     * @return OrderRateShowResource
     */
    public function show($id)
    {
        $rate = OrderRate::findOrFail($id);
        return OrderRateShowResource::make($rate);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(OrderRateUpdateRequest $request, $id)
    {
        $rate = OrderRate::findOrFail($id);
        $rate->title = $request->title;
        $rate->order_count = $request->order_count;
        $rate->save();
        return response()->json(['status' => 'success', 'message' => 'طبقه بندی مشتریان با موفقیت ویرایش شد ']);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        if ($this->checkRateHasUser($id))
            return response()->json(['status' => 'error', 'message' => 'دارای کاربر میباشد '], 422);
        OrderRate::findOrFail($id)->delete();
        return response()->json(['status' => 'success', 'message' => 'طبقه بندی مشتریان با موفقیت حذف شد']);
    }

    public function checkRateHasUser($rateId): bool
    {
        $response = Http::acceptJson()
            ->baseUrl(config('services.UserContainer.domainV2'))
            ->get('rate/hasUser/' . $rateId);
        if (!$response->successful()) {
            Log::error('rate-delete-error', $response->json());
            return false;
        }
        return $response->json()['hasUser'];
    }

    public function getRateName(OrderRate $rate)
    {
        return response()->json(['data' => $rate->title]);
    }

}
