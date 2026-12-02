<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckUserRequest;
use App\Http\Requests\RemoveProductRequest;
use App\Http\Resources\QuizResource;
use App\Jobs\HandleReserveOrderJob;
use App\Jobs\ProductExistJob;
use App\Models\OrderItem;
use Exception;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ProductController extends Controller
{
    /**
     * Remove products from cart that are not currently available
     * @param RemoveProductRequest $request
     * @return void
     */
    public function removeProduct(RemoveProductRequest $request): void
    {
        dispatch(new ProductExistJob(itemID: $request->item_id));
    }


    /**
     * Restore  reserved quantity
     *
     * @param Collection $orderItems
     * @return void
     */
    public function restoreQuantity(Collection $orderItems): void
    {
        $data = [];
        $orderItems->each(function ($orderItem, $key) use (&$data) {
            $data[$key]["qty"] = $orderItem->qty;
            $data[$key]["package_id"] = $orderItem->package_id;
        });
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()->post(
            url: $baseUrl . "/increase/qty",
            data: ["packages" => $data]);
        if (!$response->successful())
            Log::error(message: "decrease-stock-qty:" . PHP_EOL, context: $response->json());
        else
            Log::info("decrease-stock-qty:" . PHP_EOL, context: $response->json());
    }

    /**
     * Get stock quantity of product
     * @param int|null $packageId
     * @return PromiseInterface|Response
     * @throws RequestException
     */
    public static function getQuantity(int|null $packageId): PromiseInterface|Response
    {
        $baseUrl = config("services.ContentContainer.domain");
        $data = ['package_id' => $packageId];
        return Http::acceptJson()
            ->get(url: $baseUrl . "/checkProductStock", query: http_build_query($data))
            ->throw();
    }

    public function checkUserBoughtProduct(Request $request): JsonResponse
    {
        $userBought = OrderItem::query()->where('item_id', $request->product_id)->where('user_id', $request->user_id)->verified()->count() > 0;

        return response()->json([
            'userBought' => $userBought
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse|QuizResource
     */
    public function getQuizzes(Request $request): QuizResource|JsonResponse
    {
        try {
            $quizzes = OrderItem::query()->verified()->whereUser($request->user_id)->quiz()->get();
            return new QuizResource($quizzes, $request->user_id);
        } catch (Exception $exception) {
            Log::error($exception->getLine() . $exception->getFile() . $exception->getMessage() . $quizzes->toJson());
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در دریافت آزمون ها"], status: 422);
        }
    }

    /**
     * Get post-ids of the idea
     * @param CheckUserRequest $request
     * @return JsonResponse
     */
    public function getBoughtIdea(CheckUserRequest $request): JsonResponse
    {
        try {
            $itemID = OrderItem::query()->verified()->whereUser($request->user_id)->idea()->pluck("item_id")->toArray();
            if (empty($itemID))
                return response()->json(data: ["data" => []]);
            $data = $request->all();
            $data["item_ids"] = $itemID;
            $response = Http::acceptJson()
                ->baseUrl(config('services.ContentContainer.domain'))
                ->post(url: "/ideas/bought", data: $data);
            if (!$response->successful()) {
                Log::error($response->status(), ["body" => $response->json()]);
                return response()->json(data: ["status" => "error", "message" => " خطا در دریافت ایده ها"], status: 422);
            }
            return response()->json(data: $response->json()["data"]);
        } catch (Exception $exception) {
            Log::error("Line:" . $exception->getLine() . $exception->getFile() . $exception->getMessage());
            return response()->json(data: ["status" => "error", "message" => "بروز خطا در دریافت ایده ها"], status: 422);
        }
    }
}
