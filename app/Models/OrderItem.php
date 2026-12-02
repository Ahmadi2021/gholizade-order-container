<?php

namespace App\Models;

use App\Jobs\EnrollUserBusinessCanvasJob;
use App\Jobs\EnrollUserBusinessPlanJob;
use App\Jobs\EnrollUserBusinessValueJob;
use App\Jobs\EnrollUserBusinessWheelJob;
use App\Jobs\EnrollUserCoachingPlanJob;
use App\Jobs\EnrollUserPlanningSystem;
use App\Jobs\EnrollUserVirtualCourseJob;
use App\Jobs\IssuanceUserTicketJob;
use App\Jobs\LoggingCampaignJob;
use App\Jobs\StoreOrderedIdeaQuantityJob;
use App\Jobs\UserChecklistJob;
use App\Jobs\UserCompetitionJob;
use App\Jobs\UserQuizJob;
use App\Traits\ProfileTrait;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OrderItem extends Model
{
    use HasFactory, ProfileTrait;

    const VERIFIED = true;
    const AMOUNT_OF_RANDOM_ITEM = 10;

    const LAST_ORDERS_DAY = 7;

    const INFINITY = 9999;
    const COACHING_PLAN = "coaching_plan";
    const BUSINESS_PLAN = "business_plan";
    const BUSINESS_CANVAS = "business_canvas";
    const BUSINESS_VALUE = "business_value";
    const BUSINESS_WHEEL = "business_wheel";
    const CAMPAIGN_FLOW = "campaign_flow";
    const IDEA = "idea";
    const CHECKLIST = "checklist";
    const POSTAL_CARD = 'cart_postal';
    const PHYSICAL = "physical_product";
    const VIRTUAL = "virtual_course";
    const COMPETITION = "competition";
    const WEBINAR = "webinar";
    const FREE_COURSE = "free_course";
    const TELEGRAM_COURSE = "telegram_course";
    const PROFILE_LANDING = "profile_landing";
    const QUIZ = "quiz";
    const SEMINAR = "seminar";
    const BLOG = "blog";
    const PLANNING_SYSTEM = "planning_system";
    const FAQ = "faq";
    protected $table = "order_items";
    protected $fillable = ["order_id", "verified",];
    protected $casts = [
        "verified" => "boolean",
    ];
    private string $title;

    public static array $dontCheckStock = [
        self::IDEA, self::QUIZ,
        self::VIRTUAL, self::FREE_COURSE,
        self::COMPETITION, self::CHECKLIST, self::COACHING_PLAN,
        self::BUSINESS_PLAN, self::BUSINESS_CANVAS, self::BUSINESS_VALUE,
        self::BUSINESS_WHEEL, self::PLANNING_SYSTEM];

    public static function cleanCart(FormRequest $request)
    {
        OrderItem::query()
            ->where('user_id', $request->user_id)
            ->where('item_id', $request->item_id)
            ->where('item_type', $request->item_type)
            ->where('verified', false)
            ->eachById(function (OrderItem $orderItem) {
                $orderItem->delete();
            });
    }

    public static function getServicePrice(int $serviceItemId): array
    {
        $response = Http::acceptJson()
            ->baseUrl(config("services.ContentContainer.domainV2"))
            ->get(url: "/admin/planning/system/services/item/{$serviceItemId}/price");
        if (!$response->successful()) {
            Log::error("get-service-item-price-with-discount:", $response->json());
            return [];
        }
        return $response->json()["data"];
    }

    public static function postPackage(): array
    {
        return [
            self::PLANNING_SYSTEM,
            self::SEMINAR,
            self::WEBINAR,
            self::PHYSICAL,
        ];
    }

    /**
     * Query order item has been verified
     * @param Builder $query
     * @return Builder
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('verified', 1);
    }

    /**
     * Query order item is not verified
     * @param Builder $query
     * @return Builder
     */
    public function scopeNotVerified(Builder $query)
    {
        return $query->where("verified", 0);
    }


    /**
     * Get total order item without discount calculated
     * @param Collection $orderItems
     * @return float|int
     */
    public static function getTotalPrice(Collection $orderItems): float|int
    {
        $total = 0;
        if ($orderItems->isEmpty())
            return $total;
        foreach ($orderItems as $orderItem) {
            $total += $orderItem->getItemPrice();
            /*if ($orderItem->services()->exists())
                $total += $orderItem->services()->sum("price");*/
        }
        return $total;
    }

    /**
     * Get item price
     * @return float|int
     */
    public function getItemPrice(): float|int
    {
        return ($this->services()->exists())
            ? ($this->services()->sum("price") + $this->price) * $this->qty
            : $this->price * $this->qty;
    }

    public function getType(): string
    {
        return match ($this->item_type) {
            "blog" => "بلاگ",
            "virtual_course" => "دوره مجازی",
            "physical_product" => "محصول فیزیکی",
            "seminar" => "سمینار",
            "webinar" => "وبینار",
            "free_course" => "دوره رایگان",
            "quiz" => "تست های کسب و کار",
            "competition" => "مسابقه",
            "checklist" => "چگ لیست",
            "idea" => "ایده",
            "coaching_plan" => "مشاوره و کوچینگ",
            "business_plan" => "برنامه کسب و کار",
            "business_canvas" => "بوم مدل کسب و کار",
            "business_value" => "بوم ارزش پیشنهادی مدل کسب و کار",
            "business_wheel" => "مدل چرخ کسب و کار",
            "planning_system" => "سیستم برنامه ریزی",
            default => "",
        };
    }

    /**
     * Relationship between order and order item is one to many
     * @return BelongsTo
     */
    public function orders(): BelongsTo
    {
        return $this->belongsTo(Order::class, "order_id");
    }

    /**
     * Get order items by user id
     * @param Builder $query
     * @param $userID
     * @return Builder
     */
    public function scopeWhereUser(Builder $query, $userID)
    {
        return $query->where("user_id", $userID);
    }

    /**
     * Query by item type and id
     * @param Builder $query
     * @param $itemID
     * @param $itemType
     * @return Builder
     */
    public function scopeSameItem(Builder $query, $itemID, $itemType): Builder
    {
        return $query->where("item_type", $itemType)->where("item_id", $itemID);
    }

    public function scopeSameItemPackage(Builder $query, $itemID, $itemType, $packageId): Builder
    {
        return $query->where("item_type", $itemType)->where("item_id", $itemID)->where('package_id', $packageId);
    }

    /**
     * Get order items by item type and id
     * @param $itemID
     * @param $itemType
     * @return OrderItem|Collection
     */
    public function getOrderItemByItems($itemID, $itemType): OrderItem|Collection
    {
        return $this->query()->sameItem($itemID, $itemType)->notVerified()->get();
    }

    public function scopeFreeCourses(Builder $query): Builder
    {
        return $query->where("item_type", self::FREE_COURSE);
    }

    public function scopeVirtualCourses(Builder $query): Builder
    {
        return $query->where("item_type", self::VIRTUAL);
    }

    public function scopeWhereItemID(Builder $query, $itemID): Builder
    {
        return $query->where("item_id", $itemID);
    }

    /**
     * Query with item-type
     * @param Builder $query
     * @param string $itemType
     * @return Builder
     */
    public function scopeWhereItemType(Builder $query, string $itemType): Builder
    {
        return $query->where("item_type", $itemType);
    }

    public function scopeWebinar(Builder $query): Builder
    {
        return $query->where("item_type", self::WEBINAR);
    }

    public function scopeQuiz(Builder $query): Builder
    {
        return $query->where("item_type", self::QUIZ);
    }

    public function scopeCompetition(Builder $query): Builder
    {
        return $query->where("item_type", self::COMPETITION);
    }

    public function scopePlanningSystem(Builder $query): Builder
    {
        return $query->where("item_type", self::PLANNING_SYSTEM);
    }

    public function scopeWhereQuizExists(Builder $query, int $itemID): Builder
    {
        return $query->where("item_id", $itemID);
    }

    public function post(): BelongsTo
    {
        return $this->setConnection('content_container')->belongsTo(Post::class, "item_id");
    }

    /**
     * Get product title from content container
     * @param $item
     * @return mixed
     * @throws RequestException
     */

    public function getProductTitle($item): mixed
    {
        if (cache()->has('product.' . $item->item_id . '.info')) {
            return cache()->get('product.' . $item->item_id . '.info');
        }
        $dataRequest = ['item_id' => $item->item_id];
        if ($item->package_id)
            $dataRequest['package_id'] = $item->package_id;

        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/getPostInfo", data: $dataRequest);
        if ($response->failed())
            Log::error($response->json());
        Log::error($response->failed());
        if ($response->successful()) {
            cache()->put('product.' . $item->item_id . '.info', $response->json()["data"]);
            return $response->json()["data"];
        }
        return null;
    }


    /**
     * Get title of coaching-plan
     * @param int $itemID
     * @return array
     */
    public function getCoachingTitle(int $itemID): array
    {
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()
            ->get(url: $baseUrl . "/Admin/coaching/plans/$itemID");
        if (!$response->successful()) {
            Log::error($response->status());
            return [];
        }
        $picture = $this->getCategoryIcon();
        $data = $response->json()["data"];
        $data["picture"] = env("APP_URL") . "/storage/" . $picture;
        return $data;
    }

    public function getProductGallery(int $itemID)
    {
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/get/quizzes", data: ["item_id" => $itemID])->throw();
        return ($response->successful())
            ? $response->json()["data"]
            : null;
    }

    /**
     * Get quiz status from user container
     * @param int $userID
     * @param int $quizID
     * @return mixed|null
     */
    public function getQuizStatus(int $userID, int $quizID): mixed
    {
        $data = ["user_id" => $userID, "quiz_id" => $quizID];
        $baseUrl = config("services.UserContainer.domain");
        $response = Http::acceptJson()->post(url: $baseUrl . "/get/quiz/status", data: $data);
        if (!$response->ok())
            Log::error($response->status());
        return ($response->successful())
            ? $response->json()["data"]
            : null;
    }

    /**
     * Query with checklist item-type
     * @param Builder $query
     * @return Builder
     */
    public function scopeChecklist(Builder $query): Builder
    {
        return $query->where("item_type", self::CHECKLIST);
    }

    /**
     * Query with idea item-type
     * @param Builder $query
     * @return Builder
     */
    public function scopeIdea(Builder $query): Builder
    {
        return $query->where("item_type", self::IDEA);
    }

    /**
     * Query with coaching-plan item-type
     * @param Builder $query
     * @return Builder
     */
    public function scopeCoachingPlan(Builder $query): Builder
    {
        return $query->where("item_type", self::COACHING_PLAN);
    }

    /**
     * Query with business-plan item-type
     * @param Builder $query
     * @return Builder
     */
    public function scopeBusinessPlan(Builder $query): Builder
    {
        return $query->where("item_type", self::BUSINESS_PLAN);
    }

    /**
     * Query with business-canvas item-type
     * @param Builder $query
     * @return Builder
     */
    public function scopeBusinessCanvas(Builder $query): Builder
    {
        return $query->where("item_type", self::BUSINESS_CANVAS);
    }

    /**
     * Query with business-value item-type
     * @param Builder $query
     * @return Builder
     */
    public function scopeBusinessValue(Builder $query): Builder
    {
        return $query->where("item_type", self::BUSINESS_VALUE);
    }

    /**
     * Query with business-wheel item-type
     * @param Builder $query
     * @return Builder
     */
    public function scopeBusinessWheel(Builder $query): Builder
    {
        return $query->where("item_type", self::BUSINESS_WHEEL);
    }

    /**
     * Increment quantity of usable idea when ordered by any user
     * @param int $itemID
     * @return void
     */
    public static function incrementOrderedQuantity(int $itemID): void
    {
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::patch(url: $baseUrl . "/Admin/ideas/$itemID/increment/usage");
        if (!$response->successful())
            Log::error($response->status());
    }

    public function scopeWebinarOrSeminar(Builder $query): Builder
    {
        return $query->where(function ($query) {
            return $query->where('item_type', 'seminar')->orWhere('item_type', 'webinar');
        });
    }

    /**
     * Get all available content-types
     * @return array
     */
    public static function getAllAvailableContentType(): array
    {
        return [
            self::IDEA,
            self::CHECKLIST,
            self::QUIZ,
            self::COACHING_PLAN,
            self::BUSINESS_PLAN,
            self::BUSINESS_CANVAS,
            self::BUSINESS_VALUE,
            self::BUSINESS_WHEEL,
            self::FREE_COURSE,
            self::PHYSICAL,
            self::COMPETITION,
            self::SEMINAR,
            self::WEBINAR,
            self::VIRTUAL,
            self::PLANNING_SYSTEM,
        ];
    }

    /**
     * Query with item-type is not blog
     * @param Builder $query
     * @return Builder
     */
    public function scopeNotBlog(Builder $query): Builder
    {
        return $query->whereNot("item_type", self::BLOG);
    }

    private function getCategoryIcon(): string
    {
        $response = Http::acceptJson()
            ->baseUrl(config("services.CategoryContainer.domain"))
            ->get(url: "/admin/categories/fetch/coaching/plan/icon?");
        if (!$response->successful()) {
            Log::error($response->status());
            return "";
        }
        return $response->json()["data"] ?? "";
    }

    /**
     * Relationship between order and order-item is one to many
     * @return BelongsTo
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, "order_id");
    }

    /**
     * Query with order-id
     * @param Builder $query
     * @param int $orderId
     * @return Builder
     */
    public function scopeWhereOrder(Builder $query, int $orderId): Builder
    {
        return $query->where("order_id", $orderId);
    }

    /**
     * Query with qty
     * @param Builder $query
     * @param int $quantity
     * @return Builder
     */
    public function scopeWhereQuantity(Builder $query, int $quantity): Builder
    {
        return $query->where("qty", $quantity);
    }

    /**
     * Query with item-id, item-type, quantity and package-id if exists
     * @param Builder $query
     * @param array $data
     * @return Builder
     */
    public function scopeSameOrderItem(Builder $query, array $data): Builder
    {
        return array_key_exists("packageId", $data)
            ? $query->sameItemPackage($data["itemId"], $data["itemType"], $data["packageId"])->whereQuantity($data["qty"])
            : $query->sameItem($data["itemId"], $data["itemType"])->whereQuantity($data["qty"]);
    }

    /**
     * Relationship between transaction and order-item is many to many
     * @return BelongsToMany
     */
    public function transactions(): BelongsToMany
    {
        return $this->belongsToMany(
            related: Transaction::class,
            table: "order_item_transaction",
            foreignPivotKey: "order_item_id",
            relatedPivotKey: "transaction_id");
    }

    public static function dontCheckQuantity(): array
    {
        return [
            OrderItem::QUIZ,
            OrderItem::WEBINAR,
            OrderItem::VIRTUAL,
            OrderItem::CHECKLIST,
            OrderItem::COMPETITION,
            OrderItem::IDEA,
            OrderItem::COACHING_PLAN,
            OrderItem::BUSINESS_PLAN,
            OrderItem::BUSINESS_CANVAS,
            OrderItem::BUSINESS_VALUE,
            OrderItem::BUSINESS_WHEEL,
            self::PLANNING_SYSTEM,
        ];
    }

    public function services(): HasMany
    {
        return $this->hasMany(OrderItemService::class, "order_item_id");
    }


    /**
     * if the order contains the product
     * then related job has been dispatched
     * @return mixed
     */
    public function makeProfile(): mixed
    {
        if ($this->order()->exists() and $this->order->verified) {
            switch ($this->item_type) {
                case self::VIRTUAL:
                {
                    return $this->getCourseHelp();
                }
                case self::PLANNING_SYSTEM:
                {
                    $result = $this->makeUserProfile(
                        orderItem: $this,
                        data: [
                            "user_id" => $this->user_id,
                            "plan_id" => $this->item_id,
                            "package_id" => $this->package_id,
                            "order_item" => $this,
                            "service_item_ids" => $this->getServiceItems(),
                        ]
                    );
                    if (empty($result))
                        break;
                    dispatch(new LoggingCampaignJob(userID: $this->user_id, postID: $this->item_id, postType: self::PLANNING_SYSTEM, eventType: "buy", eventValue: true));
                    return $result;
                }

                /*case self::BUSINESS_PLAN:
                {
                    EnrollUserBusinessPlanJob::dispatch(itemID: $this->item_id, userID: $this->user_id, orderItem: $this);
                    dispatch(new LoggingCampaignJob(userID: $this->user_id, postID: $this->item_id, postType: self::BUSINESS_PLAN, eventType: "buy", eventValue: true));
                    break;
                }
                case self::COACHING_PLAN:
                {
                    EnrollUserCoachingPlanJob::dispatch(itemID: $this->item_id, userID: $this->user_id, categoryId: $this->category_id, orderItem: $this);
                    dispatch(new LoggingCampaignJob(userID: $this->user_id, postID: $this->item_id, postType: self::COACHING_PLAN, eventType: "buy", eventValue: true));
                    break;
                }
                case self::IDEA:
                {
                    StoreOrderedIdeaQuantityJob::dispatch(itemID: $this->item_id);
                    dispatch(new LoggingCampaignJob(userID: $this->user_id, postID: $this->item_id, postType: self::IDEA, eventType: "buy", eventValue: true));
                    break;
                }
                case self::QUIZ:
                {
                    dispatch(new UserQuizJob(userID: $this->user_id, itemID: $this->item_id, orderItem: $this));
                    dispatch(new LoggingCampaignJob(userID: $this->user_id, postID: $this->item_id, postType: self::QUIZ, eventType: "buy", eventValue: true));
                    break;
                }
                case self::COMPETITION:
                {
                    dispatch(new UserCompetitionJob(userID: $this->user_id, itemID: $this->item_id, orderItem: $this));
                    dispatch(new LoggingCampaignJob(userID: $this->user_id, postID: $this->item_id, postType: self::COMPETITION, eventType: "buy", eventValue: true));
                    break;
                }
                case self::CHECKLIST:
                {
                    dispatch(new UserChecklistJob(userID: $this->user_id, itemID: $this->item_id, orderItem: $this));
                    dispatch(new LoggingCampaignJob(userID: $this->user_id, postID: $this->item_id, postType: self::CHECKLIST, eventType: "buy", eventValue: true));
                    break;
                }
                case self::SEMINAR:
                {
                    dispatch(new IssuanceUserTicketJob(userID: $this->user_id, itemID: $this->item_id, orderItem: $this, packageId: $this->package_id));
                    dispatch(new LoggingCampaignJob(userID: $this->user_id, postID: $this->item_id, postType: self::SEMINAR, eventType: "buy", eventValue: true));
                    break;
                }
                case self::BUSINESS_CANVAS:
                {
                    dispatch(new EnrollUserBusinessCanvasJob(itemId: $this->item_id, userId: $this->user_id, orderItem: $this));
                    dispatch(new LoggingCampaignJob(userID: $this->user_id, postID: $this->item_id, postType: self::BUSINESS_CANVAS, eventType: "buy", eventValue: true));
                    break;
                }
                case self::BUSINESS_VALUE:
                {
                    dispatch(new EnrollUserBusinessValueJob(itemId: $this->item_id, userId: $this->user_id, orderItem: $this));
                    dispatch(new LoggingCampaignJob(userID: $this->user_id, postID: $this->item_id, postType: self::BUSINESS_VALUE, eventType: "buy", eventValue: true));
                    break;
                }
                case self::BUSINESS_WHEEL:
                {
                    dispatch(new EnrollUserBusinessWheelJob(itemId: $this->item_id, userId: $this->user_id, orderItem: $this));
                    dispatch(new LoggingCampaignJob(userID: $this->user_id, postID: $this->item_id, postType: self::BUSINESS_WHEEL, eventType: "buy", eventValue: true));
                    break;
                }*/

                default:
                    break;
            }

        }
        return [];
    }

    public function getServiceItems(): array
    {
        return ($this->services()->exists())
            ? $this->services()->pluck("service_item_id")->toArray()
            : [];
    }

    public function calculateServicesPrice(): int
    {
        $total = 0;
        if (!$this->services()->exists())
            return $total;
        foreach ($this->services as $service) {
            $servicePrice = self::getServicePrice($service->id);
            $total += (!empty($servicePrice)) ? $servicePrice["price"] : 0;
        }
        return $total;
    }

    private function getCourseHelp(): array
    {
        $getCourseDetailRequest = Http::baseUrl(config('services.ContentContainer.domainV2'))->acceptJson()
            ->post('/admin/getVirtualCourseHelp', [
                    'item_id' => $this->item_id
                ]
            );
        $courseDetail = $getCourseDetailRequest->json()['post'];
        return [
            'type' => 'virtual_course',
            'title' => $courseDetail['title'],
            'help' => $courseDetail['help']
        ];
    }

    public function findItemType(): string
    {
        return match ($this->item_type) {
            self::BLOG => "بلاگ",
            self::VIRTUAL => "دوره مجازی",
            self::PHYSICAL => "محصول فیزیکی",
            self::SEMINAR => "سمینار",
            self::WEBINAR => "وبینار",
            self::FREE_COURSE => "دوره رایگان",
            self::QUIZ => "تست های کسب و کار",
            self::COMPETITION => "مسابقه",
            self::CHECKLIST => "چک لیست",
            self::POSTAL_CARD => "کارت پستال",
            self::IDEA => "ایده",
            self::COACHING_PLAN => "مشاوره و کوچینگ",
            self::BUSINESS_PLAN => "برنامه کسب و کار",
            self::BUSINESS_CANVAS => "بوم مدل کسب و کار",
            self::BUSINESS_VALUE => "بوم ارزش پیشنهادی کسب و کار",
            self::BUSINESS_WHEEL => "مدل چرخ کسب و کار",
            self::CAMPAIGN_FLOW => "کمپین هوشمند",
            self::FAQ => "پرسش و پاسخ",
            self::PLANNING_SYSTEM => env("PLANNING_SYSTEM_MODULE", "سیستم برنامه ریزی"),
            default => "",
        };
    }
}
