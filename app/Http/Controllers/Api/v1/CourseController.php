<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Response;

class CourseController extends Controller
{
    public function getRegisteredSpecificCourseCount(Request $request): JsonResponse
    {
        $registeredCount = OrderItem::query()->where('item_id', $request->post_id)->verified()->groupBy(['user_id', 'item_id'])->select(['order_items.user_id', 'order_items.item_id'])->get()->count();
        return Response::json(['data' => $registeredCount]);
    }

    /**
     * Get all free courses of user
     * with details from content container
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getAllUserFreeCourses(Request $request): JsonResponse
    {
        $items = OrderItem::query()->whereUser($request->user_id)->freeCourses()->Verified()->get();
        $courseDetails = [];
        foreach ($items as $item) {
            $courseDetails[] = $this->getCourseDetail($item->item_id);
        }
        return response()->json(data: $courseDetails);
    }

    public function getAllUserVirtualCourses(Request $request): JsonResponse
    {
        $items = OrderItem::query()->whereUser($request->user_id)->virtualCourses()->Verified()->get();
        $courseDetails = [];
        foreach ($items as $item) {
            if (($item->is_installment == 1) && ($item->is_checkout == 0)) {
                $order = $item->orders;
                $installmentNumber = $order->orderInstallments()
                    ->where('status', 1)
                    ->count();
                $courseDetails[] = $this->getCourseDetail($item->item_id, $installmentNumber);

            } else {
                $courseDetails[] = $this->getCourseDetail($item->item_id);
            }
        }
        return response()->json(data: $courseDetails);
    }

    /**
     * Get Courses detail from content container
     *
     * @param $itemID
     * @return array|object|null
     */
    private function getCourseDetail($itemID, int $installmentNumber = null): array|null|object
    {
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/courseSummeryDetail", data: ["post_id" => $itemID, "installment_number" => $installmentNumber]);
        if ($response->successful())
            return $response->json(key: "data");
        return null;
    }


}
