<?php

namespace App\Http\Controllers\Api\v1;

use App\Events\StoreTransactionEnrolFreeCourseEvent;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ProductController;
use App\Http\Requests\EnrollRequest;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Resources\OrderDetailResource;
use App\Http\Resources\OrderItemShortResource;
use App\Jobs\EnrollUserBusinessCanvasJob;
use App\Jobs\EnrollUserBusinessPlanJob;
use App\Jobs\EnrollUserBusinessValueJob;
use App\Jobs\EnrollUserBusinessWheelJob;
use App\Jobs\EnrollUserCoachingPlanJob;
use App\Jobs\EnrollUserInSeminarJob;
use App\Jobs\EnrollUserPlanningSystem;
use App\Jobs\FailedTransactionJob;
use App\Jobs\HandleReserveOrderJob;
use App\Jobs\IncreaseMoneybagJob;
use App\Jobs\IssuanceUserTicketJob;
use App\Jobs\LoggingCampaignJob;
use App\Jobs\ProductExistJob;
use App\Jobs\ReduceCapacityVirtualCourseJob;
use App\Jobs\ReduceMoneybagJob;
use App\Jobs\RemoveCampaignerJob;
use App\Jobs\RemoveFromStockJob;
use App\Jobs\StoreOrderedIdeaQuantityJob;
use App\Jobs\UserChecklistJob;
use App\Jobs\UserCompetitionJob;
use App\Jobs\UserQuizJob;
use App\Models\Bank;
use App\Models\Discount;
use App\Models\DiscountProducts;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemService;
use App\Models\OrderRate;
use App\Models\OrderState;
use App\Models\Transaction;
use App\Models\Transmission;
use App\Services\Mellat;
use App\Services\Saman;
use App\Services\Zarinpal;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use phpseclib3\Math\BigInteger;

class OrderController extends Controller
{
    private ?Transmission $transmission = null;
    private array|object|false $userAddress = false;
    private $orderPrice;
    private string $title = "کالای مورد نظر";
    private int $moneybag;
    private Discount $discount;
    private bool $isPhysical = false;
    private bool $isAddressNeeded = false;
    private array $itemQuantity = [];
    private int $userID;
    private int $itemID;
    private int $categoryId;
    private Order|Builder|EloquentCollection|null $order;
    private Transaction|Builder|EloquentCollection|null $transaction = null;
    private OrderItemService|Builder|EloquentCollection|null $service = null;
    private int $stockQuantity = 0;
    private $competitionID;
    private $socialAccount;
    private $userCompetitionId;
    private int $checklistID;
    private $userChecklistId = [];
    private array $taskIds = [];

    const DEFAULT_GATEWAY = "ZARINPAL";


    /**
     * Enrol free checklist
     * @param Request $request
     * @return JsonResponse
     */
    public function enrolChecklist(Request $request): JsonResponse
    {
        try {
            $productPrice = Order::getProductPrice(itemId: $request->itemId, packageId: $request->packageId);
            if (empty($productPrice))
                return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
            if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
                Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
                return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
            }
            DB::beginTransaction();
            $this->userID = $request->user_id;
            $this->itemID = $request->itemId;
            if ($request->itemType == OrderItem::CHECKLIST) {
                $this->order = $this->fillOrderProperties($request);
                $orderItem = $this->fillOrderItemProperties($request);
                event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
                if ($this->getChecklistWithTaskIds()) {
                    $this->StoreUserChecklist(orderItem: $orderItem);
                }
                dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: OrderItem::CHECKLIST, eventType: "buy", eventValue: true));
            }
            DB::commit();
            return Response::json(['status' => 'success', 'data' => ['user_checklist_id' => $this->userChecklistId]]);
        } catch (Exception $exception) {
            DB::rollBack();
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
    }

    /**
     * Get checklist info from content container
     * @return bool
     */
    private function getChecklistWithTaskIds(): bool
    {
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()->get(url: $baseUrl . "/Admin/checklist/$this->itemID/with/tasks/ids");
        if (!$response->successful()) {
            Log::error($baseUrl . "/Admin/checklist/$this->itemID/with/tasks/ids");
            Log::error($response);
            return false;
        } else {
            Log::info($response);
            $this->checklistID = $response["data"]["checklist_id"];
            foreach ($response["data"]["tasks"] as $task) {
                $this->taskIds[] = $task["id"];
            }
            return true;
        }
    }

    /**
     * Store the checklist info that bought by user
     * in user container
     * @param OrderItem $orderItem
     * @return void
     */
    private function StoreUserChecklist(OrderItem $orderItem): void
    {
        $data = [
            "checklist_id" => $this->checklistID,
            "user_id" => $this->userID,
            "tasks" => $this->taskIds,
        ];
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/checklists", data: $data);
        if (!$response->successful()) {
            Log::error($response);
            $this->userChecklistId = [];
            FailedTransactionJob::dispatch(orderItem: $orderItem);
        } else {
            $this->userChecklistId = $response->json()['data']['user_checklist_id'];
        }
    }

    /**
     * Enrol free quiz
     * @param Request $request
     * @return JsonResponse
     */
    public function enrolFreeQuiz(Request $request): JsonResponse
    {
        try {
            $productPrice = Order::getProductPrice(itemId: $request->itemId, packageId: $request->packageId);
            if (empty($productPrice))
                return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
            if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
                Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
                return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
            }
            DB::beginTransaction();
            $this->userID = $request->user_id;
            $this->itemID = $request->itemId;
            $userQuizId = null;
            if ($request->itemType == OrderItem::QUIZ) {
                $userQuizId = $this->createUserQuiz();
            }
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
            DB::commit();
            dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: OrderItem::QUIZ, eventType: "buy", eventValue: true));
            return Response::json(['data' => ['user_quiz_id' => $userQuizId], 'status' => 'success']);
        } catch (Exception $exception) {
            DB::rollBack();
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
    }

    private function getQuizID()
    {
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()->get(url: $baseUrl . "/Admin/quizzes/$this->itemID/id")->throw();
        if (!$response->successful()) {
            Log::error($response->status());
            return false;
        } else {
            Log::info($response->json());
            return $response->json()["quiz_id"];
        }
    }

    private function createUserQuiz()
    {
        $data = ["user_id" => $this->userID, "quiz_id" => $this->getQuizID()];
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/quizzes/", data: $data)->throw();
        if (!$response->successful())
            return null;
        return $response->json()['data']['user_quiz_id'];
    }

    /**
     * Enrol free competition
     * @param Request $request
     * @return JsonResponse
     */
    public function enrolFreeCompetition(Request $request): JsonResponse
    {
        try {
            $productPrice = Order::getProductPrice($request->itemId);
            if (empty($productPrice))
                return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
            if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
                Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
                return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
            }
            DB::beginTransaction();
            $this->userID = $request->user_id;
            $this->itemID = $request->itemId;
            $this->socialAccount = $request->social_account;
            if ($request->itemType == OrderItem::COMPETITION) {
                if ($this->userHasCompetition())
                    return Response::json(['status' => 'error', 'message' => 'شما قبلا در این مسابقه شرکت کرده اید.']);
                $this->createUserCompetition();
            }
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
            DB::commit();
            dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: OrderItem::COMPETITION, eventType: "buy", eventValue: true));
            return Response::json(['status' => 'success', 'data' => ['user_competition_id' => $this->userCompetitionId] ,'message' => 'شما با موفقیت در مسابقه شرکت کردید']);

        } catch (Exception $exception) {
            DB::rollBack();
            Log::error("Line:" . $exception->getLine() . $exception->getMessage() . $exception->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
    }

    public function createUserCompetition()
    {
        if ($this->getCompetitionID())
            $this->postUserCompetition();
    }

    private function getCompetitionID(): bool
    {
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()->get(url: $baseUrl . "/Admin/competitions/$this->itemID/id")->throw();
        if (!$response->successful()) {
            Log::error($response);
            return false;
        } else {
            $this->competitionID = $response->json()["competition_id"];
            return true;
        }
    }

    private function postUserCompetition()
    {
        $data = [
            "user_id" => $this->userID,
            "competition_id" => $this->competitionID,
            "social_account" => $this->socialAccount,
        ];
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/competitions/", data: $data)->throw();
        if (!$response->successful())
            Log::error($response->status());
        $this->userCompetitionId = $response->json()['data']['user_competition_id'];
    }

    /**
     * Enrol free course
     * @param Request $request
     * @return JsonResponse
     */
    public function enrolFreeCourse(Request $request): JsonResponse
    {
        $this->userID = $request->user_id;
        $this->itemID = $request->itemId;
        $productPrice = Order::getProductPrice(itemId: $request->itemId, packageId: $request->packageId);
        if (empty($productPrice))
            return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
        if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
            Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
            return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
        }
        if ($request->itemType == OrderItem::FREE_COURSE && $this->userHasCourse())
            return Response::json(['status' => 'error', 'message' => 'شما قبلا در این دوره شرکت کرده اید.']);
        DB::beginTransaction();
        try {
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Line:" . $e->getLine() . $e->getMessage() . $e->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
        DB::commit();
        dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: OrderItem::FREE_COURSE, eventType: "buy", eventValue: true));
        return Response::json(['status' => 'success']);
    }

    /**
     * Enrol free telegram course
     * @param Request $request
     * @return JsonResponse
     */
    public function enrolFreeTelegramCourse(Request $request): JsonResponse
    {
        $this->userID = $request->user_id;
        $this->itemID = $request->itemId;
        $productPrice = Order::getProductPrice(itemId: $request->itemId, packageId: $request->packageId);
        if (empty($productPrice))
            return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
        if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
            Log::error("try-enroll-not-free-telegram-course:", ["user_id" => $request->user_id]);
            return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
        }
        if ($request->itemType == OrderItem::TELEGRAM_COURSE && $this->userHasTelegramCourse())
            return Response::json(['status' => 'error', 'message' => 'شما قبلا در این دوره شرکت کرده اید.']);
        DB::beginTransaction();
        try {
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Line:" . $e->getLine() . $e->getMessage() . $e->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
        DB::commit();
        dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: OrderItem::TELEGRAM_COURSE, eventType: "buy", eventValue: true));
        return Response::json(['status' => 'success']);
    }

    /**
     * Enrolling the user in the seminar
     *
     * @param Request $request
     * @return JsonResponse
     * @throws RequestException
     */
    public function enrollFreeSeminar(Request $request): JsonResponse
    {
        $productPrice = Order::getProductPrice(itemId: $request->itemId, packageId: $request->packageId);
        if (empty($productPrice))
            return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
        if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
            Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
            return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
        }
        $this->userID = $request->user_id;
        $this->itemID = $request->itemId;
        $this->categoryId = $request->category_id;
        if (($request->itemType == OrderItem::SEMINAR && $this->userHasSeminar()) or ($request->itemType == OrderItem::WEBINAR && $this->userHasWebinar()))
            return Response::json(['status' => 'error', 'message' => 'شما قبلا این سمینار را خریداری کرده اید.']);
        if ($request->itemType == OrderItem::SEMINAR) {
            $response = ProductController::getQuantity(packageId: $request->packageId);
            if (!$response->successful()) {
                Log::error("get-stock-qty:", $response->json());
                return response()->json(data: ["status" => "error", "message" => "در حال حاضر امکان شرکت در سمینار وجود ندارد"]);
            }
            $this->stockQuantity = $response->object()->data?->qty ?? 0;
            if ($this->checkStockQuantity(1))
                return Response::json(['status' => 'error', 'message' => 'متاسفانه ظرفیت سمینار تکمیل شده است']);
        }
        DB::beginTransaction();
        try {
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
            if ($request->itemType == OrderItem::SEMINAR)
                IssuanceUserTicketJob::dispatch(userID: $this->userID, itemID: $this->itemID, orderItem: $orderItem, packageId: $orderItem->package_id);
            DB::commit();
            dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: $request->itemType, eventType: "buy", eventValue: true));
            dispatch(job: new RemoveFromStockJob(itemID: $request->packageId, quantity: 1));
            return Response::json(['status' => 'success']);
        } catch (Exception|RequestException $e) {
            DB::rollBack();
            Log::error(message: "Line:" . $e->getLine() . PHP_EOL . "Message:" . $e->getMessage() . PHP_EOL . "Code:" . $e->getCode() . PHP_EOL . "File:" . $e->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
    }

    /**
     * Enrol the free idea by user
     * @param Request $request
     * @return JsonResponse
     */
    public function enrolFreeIdea(Request $request): JsonResponse
    {
        $productPrice = Order::getProductPrice($request->itemId);
        if (empty($productPrice))
            return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
        if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
            Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
            return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
        }
        $this->userID = $request->user_id;
        $this->itemID = $request->itemId;
        if ($request->itemType == OrderItem::IDEA && $this->userHasIdea())
            return Response::json(['status' => 'error', 'message' => 'شما قبلا این ایده را خریداری کرده اید.']);
        DB::beginTransaction();
        try {
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            StoreOrderedIdeaQuantityJob::dispatch(itemID: $this->itemID);
            event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
            DB::commit();
            dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: OrderItem::IDEA, eventType: "buy", eventValue: true));
            return Response::json(['status' => 'success']);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Line:" . $e->getLine() . $e->getMessage() . $e->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
    }

    /**
     * Enrolling user idea
     * @param Request $request
     * @return JsonResponse
     */
    public function enrollUserIdea(Request $request): JsonResponse
    {
        $productPrice = Order::getProductPrice($request->itemId);
        if (empty($productPrice))
            return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
        if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
            Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
            return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
        }
        $this->userID = $request->user_id;
        $this->itemID = $request->itemId;
        if ($request->itemType == OrderItem::IDEA && $this->userHasIdea())
            return Response::json(['status' => 'error', 'message' => 'شما قبلا این ایده را خریداری کرده اید.']);
        DB::beginTransaction();
        try {
            $this->storeTransaction($request);
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            DB::commit();
            return Response::json(['status' => 'success']);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Line:" . $e->getLine() . $e->getMessage() . $e->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
    }

    public function enrolFreeCoachingPlan(Request $request): JsonResponse
    {
        $productPrice = Order::getProductPrice($request->itemId);
        if (empty($productPrice))
            return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
        if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
            Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
            return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
        }
        $this->userID = $request->user_id;
        $this->itemID = $request->itemId;
        $this->categoryId = $request->category_id;
        if ($request->itemType == OrderItem::COACHING_PLAN && $this->userHasCoachingPlan())
            return Response::json(['status' => 'error', 'message' => 'شما قبلا این برنامه مشاوره را خریداری کرده اید.']);
        DB::beginTransaction();
        try {
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
            EnrollUserCoachingPlanJob::dispatch(itemID: $this->itemID, userID: $this->userID, categoryId: $this->categoryId, orderItem: $orderItem);
            DB::commit();
            dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: OrderItem::COACHING_PLAN, eventType: "buy", eventValue: true));
            return Response::json(['status' => 'success']);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Line:" . $e->getLine() . $e->getMessage() . $e->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
    }

    /**
     * Enrolling free business-plan
     * @param Request $request
     * @return JsonResponse
     */
    public function enrolFreeBusinessPlan(Request $request): JsonResponse
    {
        $this->userID = $request->user_id;
        $this->itemID = $request->itemId;
        DB::beginTransaction();
        try {
            $productPrice = Order::getProductPrice($request->itemId);
            if (empty($productPrice))
                return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
            if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
                Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
                return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
            }
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
            EnrollUserBusinessPlanJob::dispatch(itemID: $this->itemID, userID: $this->userID, orderItem: $orderItem);
            DB::commit();
            dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: OrderItem::BUSINESS_PLAN, eventType: "buy", eventValue: true));
            return Response::json(['status' => 'success']);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Line:" . $e->getLine() . $e->getMessage() . $e->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
    }

    /**
     * Enrolling user in the business-canvas
     * @param Request $request
     * @return JsonResponse
     */
    public function enrollFreeBusinessCanvas(Request $request): JsonResponse
    {
        $this->userID = $request->user_id;
        $this->itemID = $request->itemId;
        DB::beginTransaction();
        try {
            $productPrice = Order::getProductPrice($request->itemId);
            if (empty($productPrice))
                return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
            if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
                Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
                return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
            }
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
            $response = (new EnrollUserBusinessCanvasJob(itemId: $this->itemID, userId: $this->userID, orderItem: $orderItem))->makeProfile();
            DB::commit();
            if (empty($response))
                FailedTransactionJob::dispatch(orderItem: $orderItem);
            else
                dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: OrderItem::BUSINESS_CANVAS, eventType: "buy", eventValue: true));
            return Response::json(['status' => 'success', 'profile_id' => $response]);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error(message: "Line:" . $e->getLine() . PHP_EOL . "Message:" . $e->getMessage() . PHP_EOL . "Code:" . $e->getCode() . PHP_EOL . "File:" . $e->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
    }

    /**
     * Enrolling user in the business-value
     * @param Request $request
     * @return JsonResponse
     */
    public function enrollFreeBusinessValue(Request $request): JsonResponse
    {
        try {
            $productPrice = Order::getProductPrice($request->itemId);
            if (empty($productPrice))
                return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
            if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
                Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
                return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
            }
            $this->userID = $request->user_id;
            $this->itemID = $request->itemId;
            DB::beginTransaction();
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
            $response = (new EnrollUserBusinessValueJob(itemId: $this->itemID, userId: $this->userID, orderItem: $orderItem))->makeProfile();
            DB::commit();
            if (empty($response))
                FailedTransactionJob::dispatch(orderItem: $orderItem);
            else
                dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: OrderItem::BUSINESS_VALUE, eventType: "buy", eventValue: true));
            return Response::json(['status' => 'success', 'profile_id' => $response]);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error(message: "Line:" . $e->getLine() . PHP_EOL . "Message:" . $e->getMessage() . PHP_EOL . "Code:" . $e->getCode() . PHP_EOL . "File:" . $e->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
    }

    /**
     * Enrolling user in the business-wheel
     * @param Request $request
     * @return JsonResponse
     */
    public function enrollFreeBusinessWheel(Request $request): JsonResponse
    {
        $this->userID = $request->user_id;
        $this->itemID = $request->itemId;
        DB::beginTransaction();
        try {
            $productPrice = Order::getProductPrice($request->itemId);
            if (empty($productPrice))
                return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);
            if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
                Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
                return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
            }
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
            $response = (new EnrollUserBusinessWheelJob(itemId: $this->itemID, userId: $this->userID, orderItem: $orderItem))->makeProfile();
            DB::commit();
            if (empty($response))
                FailedTransactionJob::dispatch(orderItem: $orderItem);
            else
                dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: OrderItem::BUSINESS_WHEEL, eventType: "buy", eventValue: true));
            return Response::json(['status' => 'success', 'profile_id' => $response]);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error(message: "Line:" . $e->getLine() . PHP_EOL . "Message:" . $e->getMessage() . PHP_EOL . "Code:" . $e->getCode() . PHP_EOL . "File:" . $e->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
    }

    public function enrollFreePlanningSystem(EnrollRequest $request): JsonResponse
    {
        $this->userID = $request->user_id;
        $this->itemID = $request->itemId;
        DB::beginTransaction();
        try {
            $productPrice = Order::getProductPrice(itemId: $request->itemId, packageId: $request->packageId, serviceItems: $request->service_items);
            if (empty($productPrice))
                return response()->json(data: ["status" => "error", "message" => "متاسفانه در حال حاضر امکان خرید این محصول وجود ندارد"], status: 422);

            if (($productPrice["price"] !== Order::FREE) or (($productPrice["price"] - $productPrice["discount"]) !== Order::FREE)) {
                Log::error("try-enroll-not-free-product:", ["user_id" => $request->user_id]);
                return response()->json(data: ["status" => "error", "message" => "این محصول رایگان نمی باشد"], status: 422);
            }
            $this->order = $this->fillOrderProperties($request);
            $orderItem = $this->fillOrderItemProperties($request);
            $this->storeOrderItemServices(request: $request, orderItem: $orderItem);
            event(new StoreTransactionEnrolFreeCourseEvent($request->user_id, $orderItem));
            dispatch(new EnrollUserPlanningSystem(itemId: $this->itemID, packageId: $orderItem->package_id, userId: $this->userID, orderItem: $orderItem, services: $orderItem->services));
            DB::commit();
            dispatch(new LoggingCampaignJob(userID: $this->userID, postID: $this->itemID, postType: OrderItem::PLANNING_SYSTEM, eventType: "buy", eventValue: true));
            dispatch(new RemoveFromStockJob(itemID: $request->packageId, quantity: 1));
            return Response::json(['status' => 'success']);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error(message: "enrolling-free-planning-system:" . "Line:" . $e->getLine() . PHP_EOL . "Message:" . $e->getMessage() . PHP_EOL . "Code:" . $e->getCode() . PHP_EOL . "File:" . $e->getFile());
            return Response::json(data: ['status' => 'error', 'message' => 'خطایی رخ داده است'], status: 422);
        }
    }

    public function userHasCourse(): bool
    {
        return OrderItem::query()->where('user_id', $this->userID)->where('item_type', 'free_course')->where('item_id', $this->itemID)->count() > 0;
    }

    public function userHasTelegramCourse(): bool
    {
        return OrderItem::query()->where('user_id', $this->userID)->where('item_type', OrderItem::TELEGRAM_COURSE)->where('item_id', $this->itemID)->count() > 0;
    }

    /**
     * check the user has not participated in competition priorly
     * @return bool
     */
    public function userHasCompetition(): bool
    {
        return OrderItem::query()->whereUser($this->userID)->competition()->whereItemID($this->itemID)->exists();
    }

    private function getTransmissionObject($transmissionId)
    {
        return Transmission::query()->find($transmissionId);
    }

    private function getTransmissionPrice()
    {
        if ($this->transmission->pricing_type == 'constant')
            return $this->transmission->price;
        return $this->calculateTransmission();
    }

    public function getTaxValue()
    {
        $getTaxRequest = Http::retry(3, 100)->baseUrl(env('APP_URL') . '/api/v1')->timeout(100000)->acceptJson()->get('getTax');
        return $getTaxRequest->json()['tax'];
    }

    /**
     * storing an order
     * @param StoreOrderRequest $request
     * @return JsonResponse
     * @throws Exception
     */
    public function store(StoreOrderRequest $request): JsonResponse
    {
        try {
            $this->order = $order = new Order();
            $this->userID = $request->user_id;
            $orderItems = $this->getOrderItems($request->user_id);
            $order->transport_price = 0;
            if (!$request->payment_method)
                $request->payment_method = Bank::query()->where('status', 'active')->where('name', '<>', Order::PAYMENT_METHOD_MONEYBAG)->first()->name;
            if (count($orderItems) == 0)
                return Response::json(['status' => 'error', 'message' => 'سبد خرید شما خالی است!'], 422);
            if (!$this->checkProductExist($orderItems))
                return response()->json(data: ["status" => "error", "message" => "متاسفانه {$this->title} درحال حاضر موجود نیست"], status: 422);
            $this->checkProductIsPhysical($orderItems);
            if ($this->checkNeededAddress($orderItems, $order) or $this->isPhysical) {
                if (!$request->has('address_id') or !$request->address_id or !$request->transport_id or !$request->has('transport_id'))
                    return Response::json(['status' => 'error', 'message' => 'انتخاب آدرس و شیوه ارسال الزامیست'], 422);
                $this->userAddress = $this->order->getUserAddress(addressID: $request->address_id);
                $order = $this->setAddressDetail($order);
                $this->transmission = $this->getTransmissionObject(transmissionId: $request->transport_id);
                $order->transport_id = $this->transmission?->id;
                if ($this->checkUserAddress())
                    return response()->json(data: ["status" => "error", "message" => "روش ارسال انتخابی برای این آدرس مجاز نمی باشد"], status: 422);
                $order->transport_price = $this->getTransmissionPrice();
                if (is_null($order->transport_price))
                    return response()->json(data: ["status" => "error", "message" => "درحال حاضر امکان ارسال به آدرس شما مقدور نمی باشد"], status: 422);
                $order->order_state_id = OrderState::PENDING;
            } else {
                $order->order_state_id = OrderState::DONE;
            }
            $order->user_id = $request->user_id;
            $order->reagent = $this->getReagent();
            $totalPrice = OrderItem::getTotalPrice($orderItems);
            $order->total_price = $totalPrice + ($request->tax / 100 * $totalPrice) + $order->transport_price;
            $order->tax = ($request->tax / 100 * $totalPrice);
            $order->payment_method = $request->payment_method;

            $this->hasDiscountCode($request, $orderItems, $order);
            $this->orderPrice = $order->total_price - $order->discount;

            if ($request->payment_method == Order::PAYMENT_METHOD_MONEYBAG) {

                if ($this->paymentWithMoneybag($request, $order, $orderItems)) {
                    $this->storeTransactionLog($order->user_id, $this->orderPrice, $order->id, "success", "reduce_moneybag");
                    $this->orderContainsTheProduct(order: $order, orderItems: $orderItems);
                    $this->editUserRate($order->user_id);
                    return response()->json(data: ["status" => "success", "message" => "سفارش با موفقیت ثبت شد", 'address' => env('FRONT_APP_URL', 'http://next.local') . '/profile/accounting'], status: 202);
                }
                $this->orderPrice = $this->moneybagDifference();
            }

            if ($request->payment_method == Order::PAYMENT_METHOD_MONEYBAG)
                $bank = Bank::query()->where('status', 'active')->where('name', '<>', 'MONEY BAG')->first();
            else
                $bank = Bank::query()->where('name', $request->payment_method)->first();

            if (!$bank)
                return Response::json(['status' => 'error', 'message' => 'بانک انتخاب شده صحیح نیست'], 422);

            if ($bank->need_verification) {
                $order->verified = Order::NOT_VERIFIED;
                $order->save();
                return response()->json(data: ["status" => "success", "message" => "سفارش موقتا ثبت شد. در صورتی که نیاز به ارسال مشخصات پرداخت می باشد از طریق پروفایل کاربری، قسمت پشتیبانی اطلاعات لازم را بارگزاری کنید."], status: 201);
            }

            $order->verified = Order::NOT_VERIFIED;
            $result = $order->save();
            if ($result) {
                $this->setOrderID($order, $orderItems);
                $location = $this->getGatewayUrl($bank, $request->user_id, $this->orderPrice, $order->id);
                $decreased = $this->decreaseQuantity($orderItems);
                if ($decreased) {
                    dispatch(new HandleReserveOrderJob((int)$order->id))->delay($order::DELAY);

                    return response()->json(data: [
                        "status" => "success",
                        "message" => "سفارش با موفقیت ثبت شد",
                        'address' => $location,
                        'order_id' => $order->id,
                        'moneybag' => ($request->payment_method == Order::PAYMENT_METHOD_MONEYBAG) ? $this->moneybag : 0,
                        'price' => $this->orderPrice,
                        'gateway' => $bank->name
                    ], status: 201);
                } else
                    return response()->json(data: ["status" => "error", "message" => "ثبت سفارش ناموفق"], status: 500);
            }
            $this->revertDiscountUsage($order->discount);
            return response()->json(data: ["status" => "error", "message" => "ثبت سفارش ناموفق"], status: 503);

        } catch (Exception $exception) {
            Log::error($exception);
            return response()->json(data:
                ["status" => "error", "message" => "ثبت سفارش ناموفق" . PHP_EOL . $exception->getMessage() . PHP_EOL . $exception->getLine() . PHP_EOL . $exception->getFile()], status: 503);
        }
    }

    public function editUserRate($userId)
    {
        $userRateIds = [];
        $rates = OrderRate::query()
            ->orderBy('order_count','asc')
            ->get();
        $totalScore = OrderItem::query()
            ->where('user_id', $userId)
            ->where('verified', 1)
            //    ->where('price', '>', 0)
            ->get()
            ->sum(fn($orderItem) => $orderItem->post->score ?? 0);
        $rateId = null;
        foreach ($rates as $rate) {
            if ($totalScore == $rate->order_count) {
                $rateId = $rate->id;
                break;
            } else if ($totalScore < $rate->order_count) {
                break;
            }
            $rateId = $rate->id;
        }
        $userRateIds[] =
            [
                'user_id' => $userId,
                'order_rate_id' => $rateId,
            ];
        $this->storeUserRateIds($userRateIds);
    }

    public function storeUserRateIds($userRateIds)
    {
        $response = Http::acceptJson()
            ->baseUrl(config('services.UserContainer.domainV2'))
            ->post('/rate/edit/users' ,['userRateIds' => $userRateIds]);
        if(!$response->successful())
            return false;
        return $response->json();
    }

    public function getGatewayUrl(Bank $bank, $user_id, $price, $order_id)
    {
        if ($bank->name == "ZARINPAL") {
            $gateway = new Zarinpal($user_id, "order", $order_id);
        }
        if ($bank->name === 'SAMAN') {
            $gateway = new Saman($user_id, "order", $order_id);
        }
        if ($bank->name === 'MELLAT') {
            $gateway = new Mellat($user_id, "order", $order_id);
        }

        $gateway->setPrice($price * 10);
        $result = $gateway->sendRequest();
        if ($result['status'] == 'success')
            return $result['address'];
    }

    /**
     * Get order items
     * @param $userID
     * @return mixed
     */
    private function getOrderItems($userID): mixed
    {
        return OrderItem::query()->whereUser($userID)->notVerified()->get();
    }


    private function storeTransactionLog($user_id, $price, $order, $status, $paymentMethod, $ref_id = "")
    {
        $transaction = new Transaction();
        $transaction->user_id = $user_id;
        $transaction->price = $price;
        $transaction->description = "پرداخت سفارش " . $order;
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
        $this->order->update(["transaction_id" => $transaction->id]);
    }

    public function verifyPayment(Request $request)
    {
        $this->order = $this->findOrder($request->input("order_id"));
        if (is_null($this->order))
            return Response::json(['status' => 'error', 'message' => 'خطا! تراکنش یافت نشد'], 422);

        if ($this->order->payment_method == Order::PAYMENT_METHOD_MONEYBAG) {
            $moneybag = $this->getUserMoneyBagBalance($request->user_id);
            $moneybag = $moneybag->balance;
            if ($moneybag < $request->moneybag) {
                dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag));
                return Response::json(['status' => 'error', 'message' => 'خطا! مبلغ کیف پول شما کمتر از مبلغ مورد نیاز برای انجام این تراکنش می باشد'], 422);
            }
        }
        if ($request->gateway == 'ZARINPAL') {
            $zarinpal = new Zarinpal($request->user_id, 'order', $request->order_id);
            $result = $zarinpal->verifyPayment(['Authority' => $request->Authority, 'amount' => $request->price * 10]);
            $ref_id = ($result['ref_id'] ?? null);

            if ($result['status'] == 'success') {
                $this->verifyOrder($request->order_id);
                $this->storeTransactionLog($request->user_id, $request->price, $request->order_id, $result['status'], "gateway", $ref_id);
                dispatch(new ReduceMoneybagJob($request->user_id, $request->moneybag, $request->order_id));
                dispatch(new RemoveCampaignerJob($request->user_id));
                $this->orderContainsTheProduct(order: $this->order, orderItems: $this->order->orderItems);
                $this->editUserRate($request->user_id);
                return Response::json($result);
            } else {
                dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag));
                return Response::json(['status' => 'error', 'message' => $result['message']]);
            }
        }

        if ($request->gateway === "SAMAN") {
            $saman = new Saman($request->user_id, 'order', $request->order_id);
            $result = $saman->verifyPayment(['Authority' => $request->Authority, 'amount' => $request->price * 10, 'Status' => $request->Status, 'RefNum' => $request->RefNum]);
            $ref_id = ($result['ref_id'] ?? null);
            if ($result['status'] == 'success') {
                $this->verifyOrder($request->order_id);
                $this->storeTransactionLog($request->user_id, $request->price, $request->order_id, $result['status'], "gateway", $ref_id);
                dispatch(new ReduceMoneybagJob($request->user_id, $request->moneybag, $request->order_id));
                dispatch(new RemoveCampaignerJob($request->user_id));
                $this->orderContainsTheProduct(order: $this->order, orderItems: $this->order->orderItems);
                $this->editUserRate($request->user_id);
                return Response::json($result);
            } else {
                dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag));
                return Response::json(['status' => 'error', 'message' => $result['message']]);
            }
        }
        if ($request->gateway === "MELLAT") {
            $mellat = new Mellat($request->user_id, 'order', $request->order_id);
            if ($request->ResCode != 0) {
                dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag));
                return Response::json(['status' => 'error', 'message' => $mellat->getErrorMessage($request->ResCode)]);
            }
            $fields = ["orderId" => $request->order_id, 'SaleReferenceId' => $request->SaleReferenceId, 'refId' => $request->RefId];

            $result = $mellat->verifyPayment($fields);
            $ref_id = ($result['ref_id'] ?? null);
            if ($result['status'] == 'success') {
                $this->verifyOrder($request->order_id);
                $this->storeTransactionLog($request->user_id, $request->price, $request->order_id, $result['status'], "gateway", $ref_id);
                dispatch(new ReduceMoneybagJob($request->user_id, $request->moneybag, $request->order_id));
                dispatch(new RemoveCampaignerJob($request->user_id));
                $this->orderContainsTheProduct(order: $this->order, orderItems: $this->order->orderItems);
                $this->editUserRate($request->user_id);
                return Response::json($result);
            } else {
                dispatch(new HandleReserveOrderJob((int)$request->order_id, $request->moneybag));
                return Response::json(['status' => 'error', 'message' => $result['message']]);
            }
        }
    }

    private function verifyOrder($order_id)
    {
        $order = Order::query()->find($order_id);
        $order->verified = 1;
        $order->save();

        foreach ($order->orderItems as $item) {
            $item->verified = 1;
            $item->save();
        }
    }


    /**
     * Set transmission info
     * @param Order $order
     * @param $transportID
     * @return void
     */
    private function setTransportInfo(Order &$order, $transportID): void
    {
//        $transmission = Transmission::query()->find($transportID);
//        if ($transmission) {
//            $order->transport_id = $transportID;
//            $order->transport_price = $transmission->price;
//        } else {
//            $order->transport_id = null;
//            $order->transport_price = 0;
//        }
    }

    /**
     * Get moneybag balance of user
     * from user container
     * @param $userID
     * @return mixed
     */
    public function getUserMoneyBagBalance($userID): mixed
    {
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/moneybag/balance", data: ["user_id" => $userID]);
        if (!$response->successful())
            Log::error($response->status(), [$response->body()]);
        return $response->ok() ? $response->object() : false;
    }

    /**
     * Check balance of user money bag with total price of order
     * @param int $user_id
     * @return bool
     */
    private function checkBalanceMoneyBag(int $user_id): bool
    {
        $moneybag = $this->getUserMoneyBagBalance($user_id);
        if ($moneybag !== false) {
            $this->moneybag = $moneybag->balance;
            return $this->moneybag >= ($this->orderPrice);
        }
        return false;
    }

    /**
     * Check the product has needed to address
     * @param mixed $orderItems
     * @param Order $order
     * @return bool
     */
    private function checkNeededAddress(mixed $orderItems, Order $order): bool
    {
        foreach ($orderItems as $item) {
            if ($item->item_type !== OrderItem::COACHING_PLAN)
                if ($order->isNeededAddress(itemID: $item->item_id)) {
                    $this->isAddressNeeded = true;
                    return true;
                }
        }
        return false;
    }

    /**
     * check the product is physical or not
     * @param mixed $orderItems
     * @return void
     */
    private function checkProductIsPhysical(mixed $orderItems): void
    {
        $orderItems->map(function ($item) {
            if ($item->item_type == OrderItem::PHYSICAL)
                $this->isPhysical = true;
        });
    }


    /**
     * Set order address
     *
     * @param Order $order
     * @return Order
     */
    private function setAddressDetail(Order $order): Order
    {
        if ($this->userAddress !== false) {
            $order->address = $this->userAddress->city . " " . $this->userAddress->address . "، کد پستی:" . $this->userAddress->zipcode;
            $order->lat = null;
            $order->lng = null;
        }
        return $order;
    }


    /**
     * Get discount price by discount code
     *
     * @param mixed $discount_code
     * @param OrderItem|Collection $orderItems
     * @param int $userID
     * @return float|int
     * @throws Exception
     */
    private function calculateDiscount(mixed $discount_code, OrderItem|Collection $orderItems, int $userID): float|int
    {
        $discount = Discount::getDiscount($discount_code);
        if ($discount) {
            $this->discount = $discount;
            $discount->inputs($discount, $userID);
            if ($this->validateDiscount(userId: $userID)) {
                $discountPrice = $discount->calculateFromOrderItem($discount, $orderItems);
                $this->discount->usageCounter($this->discount, qty: +1);
                return $discountPrice;
            }
        }
        return 0;
    }

    /**
     * Calculate of difference of moneybag with order price
     * @return float|int
     */
    private function moneybagDifference(): float|int
    {
        return $this->orderPrice - $this->moneybag;
    }

    /**
     * if product is physical, and we have an address
     * then set address info for the order
     * @param $request
     * @param Order $order
     * @return Order
     */
    private function checkSendingMethod($request, Order $order): Order
    {
        if ($this->isAddressNeeded || $this->isPhysical) {
            if ($request->has("address_id")) {
                $addressDetail = $order->getUserAddress($request->address_id);
                if ($addressDetail) {
                    $this->setAddressDetail($order);
                }
                $this->setTransportInfo($order, $request->transport_id);
                $order->order_state_id = OrderState::PENDING;
            }
        } else
            $order->order_state_id = OrderState::DONE;
        return $order;
    }

    /**
     * pay the order with moneybag
     *
     * @param $request
     * @param Order $order
     * @param OrderItem|Collection $orderItems
     * @return bool
     * @throws RequestException
     */
    private function paymentWithMoneybag($request, Order &$order, OrderItem|Collection $orderItems): bool
    {
        if ($this->checkBalanceMoneyBag($request->user_id)) {
            if ($this->withdrawFromMoneyBag($request->user_id)) {
                $order->verified = Order::VERIFIED;
                $order->save();
                $this->order = $order;
                $this->setOrderIDAndVerified($order, $orderItems);
                $this->decreaseQuantity($orderItems);
                return true;
            }
        }
        return false;
    }


    private function getReagent(): int
    {
        return 0;
    }

    /**
     * decreasing quantity of product when has been ordered it
     *
     * @param OrderItem|EloquentCollection $orderItems
     * @return bool
     * @throws RequestException
     */
    private function decreaseQuantity(OrderItem|EloquentCollection $orderItems): bool
    {
        $this->removeFromStock($orderItems);
        if (!empty($this->itemQuantity)) {
            $baseUrl = config("services.ContentContainer.domain");
            $response = Http::acceptJson()->post(url: $baseUrl . "/decrease/qty", data: ["packages" => $this->itemQuantity])->throw();
            if (!$response->ok())
                Log::error($response->status(), [$response->json()]);
            return $response->successful();
        }
        return true;
    }

    /**
     * decreasing quantity of product when has been ordered it
     *
     * @param OrderItem|EloquentCollection $orderItems
     * @return void
     */
    private function removeFromStock(OrderItem|EloquentCollection $orderItems): void
    {
        $orderItems->map(function ($item) {
            if (!in_array($item->item_type, [OrderItem::QUIZ, OrderItem::WEBINAR, OrderItem::VIRTUAL, OrderItem::CHECKLIST, OrderItem::COMPETITION, OrderItem::IDEA, OrderItem::COACHING_PLAN])) {
                $product = [];
                $product["package_id"] = $item->package_id;
                $product["qty"] = $item->qty;
                $this->itemQuantity[] = $product;
            }
        });
    }

    /**
     * Validating discount code
     *
     * @param int $userId
     * @return int
     * @throws Exception
     */
    private function validateDiscount(int $userId): int
    {
        $expiration = $this->discount->checkExpireDate();
        $limitUsage = is_null($this->discount->usable_count) || $this->discount->checkLimitUsage();
        $firstOrder = (!$this->discount->first_order or !$this->discount->checkFirstOrder(userId: $userId));
        $minOrder = $this->discount->checkMinOrder();
        $productSpecification = $this->discount->checkProductSpecification();
        $userSpecification = $this->discount->checkUserSpecification();
        return $expiration && $limitUsage && $firstOrder && $minOrder && $productSpecification && $userSpecification;
    }

    /**
     * compare stock quantity with quantity of order
     *
     * @param $qty
     * @return bool
     */
    private function checkStockQuantity($qty): bool
    {
        return $this->stockQuantity >= $qty;
    }

    /**
     * Get product title from content container
     *
     * @param array|object $item
     * @param $response
     * @return void
     */
    public function getProductTitle(array|object $item, $response): void
    {
        if (!empty($response)) {
            $this->title = $item->itemType . " - ";
            $this->title .= $response->title;
        }
    }

    /**
     * Check the product exist at the moment
     *
     * @param mixed $orderItems
     * @return bool
     * @throws RequestException
     */
    private function checkProductExist(mixed $orderItems): bool
    {
        foreach ($orderItems as $item) {
            if (!in_array($item->item_type, OrderItem::dontCheckQuantity())) {
                $response = ProductController::getQuantity($item->package_id);
                if ($response->successful()) {
                    $this->stockQuantity = $response->object()->data->qty;
                    if (!$this->checkStockQuantity($item->qty)) {
                        $this->getProductTitle($item, (new DiscountProducts())->getProductInfo($item->item_id, $item->package_id));
                        return false;
                    }
                }
            }
        }
        return true;
    }


    /**
     * Revert discount usage if order failed
     * @param $discount
     * @return void
     */
    private function revertDiscountUsage($discount = null): void
    {
        if (!is_null($discount) || $discount !== 0) {
            $this->discount?->usageCounter($this->discount, -1);
        }
    }

    /**
     * Set order id and verified that
     * on each item of order
     * @param Order $order
     * @param OrderItem|EloquentCollection $orderItems
     * @return void
     */
    private function setOrderIDAndVerified(Order $order, OrderItem|EloquentCollection $orderItems): void
    {
        $orderItems->each(function ($item) use ($order) {
            $item->order_id = $order->id;
            $item->verified = OrderItem::VERIFIED;
            $item->save();
        });
    }


    /**
     * Set order id and verified that
     * on each item of order
     * @param Order $order
     * @param OrderItem|EloquentCollection $orderItems
     * @return void
     */
    private function setOrderID(Order $order, OrderItem|EloquentCollection $orderItems): void
    {
        $orderItems->each(function ($item) use ($order) {
            $item->order_id = $order->id;
            $item->save();
        });
    }


    /**
     * Withdraw order price from user's moneybag
     * @param $user_id
     * @return bool
     * @throws RequestException
     */
    private function withdrawFromMoneyBag($user_id): bool
    {
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::post(
            url: $baseUrl . "/moneybag/withdraw",
            data: ["user_id" => $user_id, "value" => ($this->orderPrice)])->throw();
        if (!$response->ok())
            Log::error($response->status());
        return $response->ok();
    }

    /**
     * if order has discount code
     * then calculate that or not set zero
     * @param StoreOrderRequest $request
     * @param mixed $orderItems
     * @param Order $order
     * @return void
     * @throws Exception
     */
    private function hasDiscountCode(StoreOrderRequest $request, mixed &$orderItems, Order &$order): void
    {
        if ($request->has("discount_code") and $request->discount_code) {
            $order->discount = $this->calculateDiscount($request->discount_code, $orderItems, $request->user_id);
            $order->discount_id = ($order->discount !== 0) ? $this->discount?->id : null;
        } else {
            $order->discount = 0;
            $order->discount_id = null;
        }
    }


    private function fillOrderProperties(Request $request): Order
    {
        $order = new Order();
        $order->user_id = $request->user_id;
        $order->transport_price = Order::FREE;
        $order->total_price = Order::FREE;
        $order->order_state_id = OrderState::DONE;
        $order->payment_method = Order::PAYMENT_METHOD_MONEYBAG;
        $order->verified = 1;
        $order->transaction_id = $this->transaction?->id;
        $order->save();
        return $order;
    }

    private function fillOrderItemProperties(Request $request): OrderItem
    {
        $orderItem = new OrderItem();
        $orderItem->item_type = $request->itemType;
        $orderItem->item_id = $request->itemId;
        $orderItem->price = Order::FREE;
        $orderItem->user_id = $request->user_id;
        $orderItem->order_id = $this->order->id;
        $orderItem->package_id = $request->packageId ?? null;
        $orderItem->qty = 1;
        $orderItem->verified = 1;
        $orderItem->save();
        return $orderItem;
    }

    /**
     * Check the order item of user contain the idea or not
     * @return bool
     */
    private function userHasIdea(): bool
    {
        return OrderItem::query()->whereUser($this->userID)->idea()->whereItemID($this->itemID)->exists();
    }


    /**
     * Check the order item of user contain the coaching-plan or not
     * @return bool
     */
    private function userHasCoachingPlan(): bool
    {
        return OrderItem::query()->whereUser($this->userID)->coachingPlan()->whereItemID($this->itemID)->exists();
    }


    /**
     * if the order contains the product
     * then related job has been dispatched
     * @param Order|null $order
     * @param mixed $orderItems
     * @return void
     */
    private function orderContainsTheProduct(?Order $order, mixed $orderItems): void
    {
        if ($order->verified) {
            $orderItems->map(function ($item) {
                switch ($item->item_type) {
                    case OrderItem::BUSINESS_PLAN:
                    {
                        EnrollUserBusinessPlanJob::dispatch(itemID: $item->item_id, userID: $item->user_id, orderItem: $item);
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::BUSINESS_PLAN, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::COACHING_PLAN:
                    {
                        EnrollUserCoachingPlanJob::dispatch(itemID: $item->item_id, userID: $item->user_id, categoryId: $item->category_id, orderItem: $item);
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::COACHING_PLAN, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::IDEA:
                    {
                        StoreOrderedIdeaQuantityJob::dispatch(itemID: $item->item_id);
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::IDEA, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::QUIZ:
                    {
                        dispatch(new UserQuizJob(userID: $item->user_id, itemID: $item->item_id, orderItem: $item));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::QUIZ, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::COMPETITION:
                    {
                        dispatch(new UserCompetitionJob(userID: $item->user_id, itemID: $item->item_id, orderItem: $item));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::COMPETITION, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::CHECKLIST:
                    {
                        dispatch(new UserChecklistJob(userID: $item->user_id, itemID: $item->item_id, orderItem: $item));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::CHECKLIST, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::SEMINAR:
                    {
                        dispatch(new IssuanceUserTicketJob(userID: $item->user_id, itemID: $item->item_id, orderItem: $item, packageId: $item->package_id));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::SEMINAR, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::BUSINESS_CANVAS:
                    {
                        dispatch(new EnrollUserBusinessCanvasJob(itemId: $item->item_id, userId: $item->user_id, orderItem: $item));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::BUSINESS_CANVAS, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::BUSINESS_VALUE:
                    {
                        dispatch(new EnrollUserBusinessValueJob(itemId: $item->item_id, userId: $item->user_id, orderItem: $item));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::BUSINESS_VALUE, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::BUSINESS_WHEEL:
                    {
                        dispatch(new EnrollUserBusinessWheelJob(itemId: $item->item_id, userId: $item->user_id, orderItem: $item));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::BUSINESS_WHEEL, eventType: "buy", eventValue: true));
                        break;
                    }
                    case OrderItem::PLANNING_SYSTEM:
                    {
                        dispatch(new EnrollUserPlanningSystem(itemId: $item->item_id, packageId: $item->package_id, userId: $item->user_id, orderItem: $item, services: $item->services));
                        dispatch(new LoggingCampaignJob(userID: $item->user_id, postID: $item->item_id, postType: OrderItem::PLANNING_SYSTEM, eventType: "buy", eventValue: true));
                        break;
                    }
                    default:
                        return null;
                }
            });
        }
    }

    /**
     * Storing the transaction of the enroll idea
     * @param Request $request
     * @return void
     */
    private function storeTransaction(Request $request): void
    {
        $transaction = new Transaction();
        $transaction->user_id = $this->userID;
        $transaction->description = "ثبت نام در دوره رایگان " . $request->title;
        $transaction->price = Order::FREE;
        $transaction->concern = "gateway";
        $transaction->is_success = true;
        $transaction->type = "increase";
        $transaction->by_user = $this->userID;
        $transaction->save();
        $this->transaction = $transaction;
    }

    public function getFactorDetail(Request $request)
    {
        $order = Order::query()->find($request->order_id);
        return OrderDetailResource::make($order);
    }

    private function calculateTransmission(): null|int
    {
        if ($this->byLocationCondition()) {
            if ($this->userAddress !== false) {
                if ($this->tehranCityCondition())
                    return $this->transmission->zone()
                        ->where(fn($query) => $query->whereZone($this->userAddress->zone))
                        ->first()?->price;
                if ($this->otherCityCondition())
                    return $this->transmission->province()
                        ->where(fn($query) => $query
                            ->whereProvince($this->userAddress->province_id)
                            ->whereCity($this->userAddress->city_id)
                        )->first()?->price;
            }
            return null;
        }
        return $this->transmission->price;
    }

    /**
     * Check some condition to check user's selected transport-method
     * id correct or not
     *
     * check that:
     * 1)-> transmission for tehran but user's address is not in tehran city
     * 2)-> transmission for other cities but user's address in tehran city
     * 3)-> transmission for other cities but user's city has different with transmission-method
     * @return bool
     */
    private function checkUserAddress(): bool
    {
        return ($this->conditionOne() and $this->conditionTwo() and $this->conditionThree());
    }

    private function byLocationCondition(): bool
    {
        return ($this->transmission->pricing_type == Transmission::BY_LOCATION);
    }

    private function tehranCityCondition(): bool
    {
        return ($this->transmission->for_tehran and $this->userAddress->province_id == Transmission::TEHRAN_PROVINCE and $this->userAddress->city_id == Transmission::TEHRAN_CITY);
    }

    private function otherCityCondition(): bool
    {
        return ($this->transmission->for_other_cities and $this->userAddress->city_id != Transmission::TEHRAN_CITY);
    }

    /**
     * Transmission for tehran
     * and user's address it's not in tehran city
     * @return bool
     */
    private function conditionOne(): bool
    {
        return ($this->transmission->for_tehran and $this->userAddress->city_id != Transmission::TEHRAN_CITY);
    }

    /**
     * Transmission for other city
     * and user's address in tehran city
     * @return bool
     */
    private function conditionTwo(): bool
    {
        return ($this->transmission->for_other_cities and $this->userAddress->city_id == Transmission::TEHRAN_CITY);
    }

    /**
     * Transmission for other city
     * and user from city where has been different
     * with transmission-method
     * @return bool
     */
    private function conditionThree(): bool
    {
        return ($this->transmission->for_other_cities and $this->userAddress->city_id != $this->transmission->province->city_id);
    }

    private function userHasSeminar()
    {
        return OrderItem::query()->sameItem($this->itemID, OrderItem::SEMINAR)->whereUser($this->userID)->exists();
    }

    private function userHasWebinar()
    {
        return OrderItem::query()->sameItem($this->itemID, OrderItem::WEBINAR)->whereUser($this->userID)->exists();
    }

    private function storeOrderItemServices(Request $request, OrderItem $orderItem)
    {
        if ($request->input("service_items") and !empty($request->input("service_items")))
            foreach ($request->input("service_items") as $item) {
                $this->service = new OrderItemService();
                $this->service->order_item_id = $orderItem->id;
                $this->service->service_type = $request->itemType;
                $this->service->service_item_id = $item;
                $this->service->price = 0;
                $this->service->save();
            }
    }

    private function findOrder(int $orderId): Model|EloquentCollection|Builder|array|null
    {
        return Order::query()->find($orderId);
    }

    public function getTelegramCourse(Request $request)
    {
        $user_id = $request->id;
        $orderItems = OrderItem::where(['item_type' => OrderItem::TELEGRAM_COURSE, 'user_id' => $user_id])
            ->get();
        return OrderItemShortResource::collection($orderItems);
    }
}
