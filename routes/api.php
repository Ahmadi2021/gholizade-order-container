<?php


use App\Http\Controllers\Api\v1\Admin\BankController as AdminBankController;
use App\Http\Controllers\Api\v1\Admin\DiscountController as AdminDiscountController;
use App\Http\Controllers\Api\v1\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\v1\Admin\OrderStateController;
use App\Http\Controllers\Api\v1\Admin\TransactionController as AdminTransactionController;
use App\Http\Controllers\Api\v1\Admin\TransmissionController;
use App\Http\Controllers\Api\v1\BankController;
use App\Http\Controllers\Api\v1\CartController;
use App\Http\Controllers\Api\v1\ChecklistController;
use App\Http\Controllers\Api\v1\CompetitionController;
use App\Http\Controllers\Api\v1\CourseController;
use App\Http\Controllers\Api\v1\MoneybagController;
use App\Http\Controllers\Api\v1\OrderController;
use App\Http\Controllers\Api\v1\ProductController as OrderProductController;
use App\Http\Controllers\Api\v1\SeminarController;
use App\Http\Controllers\Api\v1\TransactionController;
use App\Http\Controllers\Api\v1\TransmissionController as V1TransmissionController;
use App\Http\Controllers\Api\V2\Admin\Order\OrderItemController;
use App\Http\Controllers\Api\V2\Admin\Order\Rate\OrderRateController;
use App\Http\Controllers\Api\V2\Admin\OrderController as V2AdminOrderController;
use App\Http\Controllers\Api\V2\Admin\OrderProductController as V2AdminOrderProductController;
use App\Http\Controllers\Api\V2\Admin\Report\ReportController as V2AdminReportController;
use App\Http\Controllers\Api\V2\Admin\Transaction\InstallmentController as AdminInstallmentController;
use App\Http\Controllers\Api\V2\Admin\Transaction\SaleController;
use App\Http\Controllers\Api\V2\Admin\TransactionController as V2AdminTransactionController;
use App\Http\Controllers\Api\V2\DiscountController as V2DiscountController;
use App\Http\Controllers\Api\V2\EnrollController;
use App\Http\Controllers\Api\V2\OrderProductController as V2OrderProductController;
use App\Http\Controllers\Api\V2\User\Order\InstallmentController;
use App\Http\Controllers\Api\V2\User\Order\InstallmentIndividualPaymentController;
use App\Http\Controllers\Api\V2\User\Order\SpecilLinkInstallmentController;
use App\Http\Controllers\Api\V2\User\Post\TelegramCourseContrller;
use App\Http\Controllers\DiscountController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\Api\V2\User\Order\OrderItem\OrderItemController as V2UserOrderItemController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V2\Admin\TransactionSourceController;
use App\Http\Controllers\Api\V2\Admin\OrderInstallment\OrderInstallmentController;


/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('v1')->namespace('Api\v1')->group(function () {
    Route::post("getRegisteredSpecificCourseCount", [CourseController::class, 'getRegisteredSpecificCourseCount']);
    Route::get("getAllUserFreeCourses", [CourseController::class, "getAllUserFreeCourses"]);
    Route::get("getAllUserVirtualCourses", [CourseController::class, "getAllUserVirtualCourses"]);
    Route::post('getMySeminars', [SeminarController::class, 'getMySeminars']);
    Route::post('getMyInProgressProducts', [OrderProductController::class, 'getMyInProgressProducts']);
    Route::post('getMyReadyProducts', [OrderProductController::class, 'getMyReadyProducts']);
    Route::get("getAllUserCompetition", [CompetitionController::class, "getAllUserCompetition"]);
    Route::get("getUserChecklistCount", [ChecklistController::class, "getUserChecklistCount"]);
    Route::post('increaseMoneybag', [MoneybagController::class, 'increase']);
    Route::post('verifyMoneybagPayment', [MoneybagController::class, 'verifyPayment']);
    Route::post("fetchUserTransactions", [TransactionController::class, "fetchUserTransactions"]);
    Route::post('fetchUserPayedOrders', [AdminOrderController::class, 'fetchUserPayedOrders']);
    Route::post('getFactorDetail', [OrderController::class, 'getFactorDetail']);

    Route::post('addToCart', [CartController::class, 'addToCart']);
    Route::post('getCartItems', [CartController::class, 'getCartItems']);

    Route::post('removeCart', [CartController::class, 'removeCart']);
    Route::post('enrolFreeCourse', [OrderController::class, 'enrolFreeCourse']);
    Route::post('enrolFreeTelegramCourse', [OrderController::class, 'enrolFreeTelegramCourse']);
    Route::post('/enrollFreeSeminar', [OrderController::class, 'enrollFreeSeminar']);
    Route::post('enrolFreeCompetition', [OrderController::class, 'enrolFreeCompetition']);
    Route::post('enrolFreeQuiz', [OrderController::class, 'enrolFreeQuiz']);
    Route::post('enrolFreeChecklist', [OrderController::class, 'enrolChecklist']);
    Route::post('enrolFreeIdea', [OrderController::class, 'enrolFreeIdea']);
    Route::post('/enroll/user/idea', [OrderController::class, 'enrollUserIdea']);
    Route::post('enrolFreeCoachingPlan', [OrderController::class, 'enrolFreeCoachingPlan']);
    Route::post('enrolFreeBusinessPlan', [OrderController::class, 'enrolFreeBusinessPlan']);
    Route::post('enrollFreeBusinessCanvas', [OrderController::class, 'enrollFreeBusinessCanvas']);
    Route::post('enrollFreeBusinessValue', [OrderController::class, 'enrollFreeBusinessValue']);
    Route::post('enrollFreeBusinessWheel', [OrderController::class, 'enrollFreeBusinessWheel']);
    Route::post('enrollFreePlanningSystem', [OrderController::class, 'enrollFreePlanningSystem']);

    Route::post('getActiveBanks', [BankController::class, 'getActiveBanks']);
    Route::post('getActiveTransmissions', [V1TransmissionController::class, 'getActiveTransmissions']);

    Route::group(['prefix' => 'admin', 'namespace' => 'Admin'], function () {
        Route::post('getBankDetail', [AdminBankController::class, 'detail']);
        Route::post('getBankDetailByName', [AdminBankController::class, 'detailByName']);
        Route::post('getBanks', [AdminBankController::class, 'index']);
        Route::post('updateBank', [AdminBankController::class, 'update']);
    });

    Route::group(['prefix' => 'admin/orders', 'namespace' => 'Admin'], function () {
        Route::post('verified', [AdminOrderController::class, 'verifiedOrders']);
        Route::post('detail', [AdminOrderController::class, 'detail']);
        Route::post('update', [AdminOrderController::class, 'update']);
        Route::post("/enroll/course/by/operator", [AdminOrderController::class, "enrollProduct"]);
        Route::get("/title/customer", [AdminOrderController::class, "getCustomerOrders"]);
        Route::get("/find/users", [AdminOrderController::class, "getUsers"]);
        Route::get("/customers", [AdminOrderController::class, "getCustomers"]);
        Route::get("/list", [AdminOrderController::class, "getOrdersList"]);
        Route::get("/shipped/required", [AdminOrderController::class, "getOrdersListNeedToSend"]);
        Route::post("/remove/deleted/item/from/cart", [AdminOrderController::class, "removeDeletedItemFromCart"]);
        Route::post("/remove/deleted/package/from/cart", [AdminOrderController::class, "removeDeletedPackageFromCart"]);
        Route::post("/remove/deleted/service/item/from/cart", [AdminOrderController::class, "removeDeletedServiceItemFromCart"]);
        Route::get("/not/send/yet", [AdminOrderController::class, "getTotalOrdersHasNotSent"]);
        Route::get("/item/service-item/price", [AdminOrderController::class, "getServiceItemPrice"]);
        Route::post('getTelegramOrderItem', [AdminOrderController::class, 'getTelegramCourse']);
    });

    Route::group(['prefix' => 'admin', 'namespace' => 'Admin'], function () {
        Route::post('getTransmissions', [TransmissionController::class, 'index']);
        Route::post('transmissionDetail', [TransmissionController::class, 'detail']);
        Route::post('storeTransmission', [TransmissionController::class, 'store']);
        Route::post('updateTransmission', [TransmissionController::class, 'update']);
        Route::post('destroyTransmission', [TransmissionController::class, 'destroy']);
        //Products
        Route::post("/product/remove/", [ProductController::class, "removeProduct"]);
    });

    Route::group(['prefix' => 'admin/transactions', 'namespace' => 'Admin'], function () {
        Route::post('/index', [AdminTransactionController::class, 'index']);
        Route::post('/show/{transaction}', [AdminTransactionController::class, 'show']);
        Route::post('/index/report', [AdminTransactionController::class, 'reportFromIndex']);
        Route::post('/store', [AdminTransactionController::class, 'store']);
        Route::post('/update/{transaction}', [AdminTransactionController::class, 'update']);
        Route::post("/rollback", [AdminTransactionController::class, 'rollback']);
        Route::get("/all/pending", [AdminTransactionController::class, "getAllNotVerified"]);
        Route::get('/all/rejected', [AdminTransactionController::class, "getAllRejectedTransactions"]);
        Route::patch("/verify", [AdminTransactionController::class, "verify"]);
        Route::delete("/reject", [AdminTransactionController::class, "reject"]);
        Route::patch("/restore", [AdminTransactionController::class, "restore"]);
        Route::get("/report", [AdminTransactionController::class, "getInfo"]);
        Route::get("/pending/count", [AdminTransactionController::class, "getAllPendingCount"]);
        Route::get("/last", [AdminTransactionController::class, "getLastTransactions"]);
        Route::get("/last/month", [AdminTransactionController::class, "getLastMonthTransactions"]);
        Route::get("/last/month/price", [AdminTransactionController::class, "getLastMonthTransactionPrice"]);
    });

    Route::post("/check/discount/code", [DiscountController::class, "checkDiscountCode"]);

    //Orders
    Route::post("/orders", [OrderController::class, "store"]);
    Route::post("/verifyOrderPayment", [OrderController::class, "verifyPayment"]);
    Route::post("/orders/quiz", [ProductController::class, "getQuizzes"]);
    Route::get('checkUserBoughtProduct', [ProductController::class, 'checkUserBoughtProduct']);
    Route::post("/fetch/bought/ideas", [ProductController::class, "getBoughtIdea"]);

    Route::post('getSumUserTransactionsAmount', [TransactionController::class, 'getSumUserTransactionsAmount']);
});

//Discounts
Route::prefix("v1/admin")->group(function () {
    Route::post('bulkDestroyDiscountCodes', [AdminDiscountController::class, 'bulkDestroy']);
    Route::get("/discounts", [AdminDiscountController::class, "getAll"])->name("discounts.all");
    Route::get("/discounts/with/trashed", [AdminDiscountController::class, "getAllWithTrashed"])->name("discounts.with.trashed");
    Route::apiResource("discounts", AdminDiscountController::class)->except("index")->whereNumber("discount");
    Route::get("/discounts/random", [AdminDiscountController::class, "getRandomCode"]);
    Route::post("discounts/restore/{discount}", [AdminDiscountController::class, "restore"])->whereNumber("discount");

    Route::post('orderStates', [OrderStateController::class, 'index']);
    Route::post('orderStates/store', [OrderStateController::class, 'store']);
    Route::post('orderStates/update', [OrderStateController::class, 'update']);
});


/* VERSION TWO */
Route::prefix("v2")->namespace("Api/V2")->group(function () {
    Route::prefix("admin")->namespace("Admin")->group(function () {
        Route::post('enrollUserInFormBuilder', [\App\Http\Controllers\Api\V2\Admin\Order\EnrollController::class, 'enrollOnForm']);
        Route::prefix("orders")->group(function () {
            Route::post('product', [V2AdminOrderController::class, 'anyoneOrderTheProduct']);
            Route::post('/filter/users/by/items', [V2AdminOrderProductController::class, "filterUsersByItems"]);
            Route::post("/add/gift", [V2AdminOrderController::class, "makeGiftOrders"]);
            // installment report order
            Route::post('/installment/report', [OrderInstallmentController::class, 'report']);
            // get Installment
            Route::get('/getVirtualCourseInstallments/{post}', [OrderInstallmentController::class, 'getVirtualCourseInstallments']);

            Route::prefix('rate')->group(function () {
                Route::get('/index', [OrderRateController::class, 'index']);
                Route::get('/show/{id}', [OrderRateController::class, 'show']);
                Route::post('/store', [OrderRateController::class, 'store']);
                Route::put('/update/{id}', [OrderRateController::class, 'update']);
                Route::delete('/delete/{id}', [OrderRateController::class, 'destroy']);
            });
            Route::get('/getItemPostIds/{userId}', [OrderItemController::class, 'getPostIds']);

        });
        Route::post('/order/item/userWithMaxPurchased', [V2UserOrderItemController::class, "getUserWithMaxPurchased"]);

        Route::prefix("transactions")->group(function () {
            Route::post('/store', [V2AdminTransactionController::class, "storeTransactions"]);
            Route::post('/reports', [V2AdminReportController::class, "reports"]);
            Route::post('/dateRangeTransactions', [V2AdminReportController::class, "dateRangeTransactions"]);
            //payable Installments

            Route::post('/test', [V2AdminReportController::class, "dailyTransactionReport"]);

            Route::post('getPayableInstallments', [V2AdminTransactionController::class, 'getPayableInstallments']);
            //
            Route::get('/customers/{operatorId}', [SaleController::class, 'getCustomers']);
            // campaign
            Route::get('/campaign/supportType/getTransaction/{userId}', [V2AdminTransactionController::class, 'supportTypeCampaignGetTransactions']);

            //Transaction Source
            Route::prefix('sources')->group(function () {
                Route::post('/store', [TransactionSourceController::class, 'store']);
                Route::post('/update/{transactionSource}', [TransactionSourceController::class, 'update']);
                Route::post('/index', [TransactionSourceController::class, 'index']);
                Route::get('/show/{transactionSource}', [TransactionSourceController::class, 'show']);
                Route::delete('/destroy/{transactionSource}', [TransactionSourceController::class, 'destroy']);
                Route::post('/transactions/report', [V2AdminReportController::class, "sourceTransactionsReport"]);
            });

            Route::prefix('installments')->group(function () {
                Route::post('/', [AdminInstallmentController::class, 'fetchTransactionInstallments']);
                Route::post('/user', [AdminInstallmentController::class, 'fetchUserInstallments']);
                Route::post('/payment/store', [AdminInstallmentController::class, 'storePaymentInstallment']);
            });


        });
        Route::prefix('installments')->group(function () {
            Route::post('/not/payed/report', [V2AdminReportController::class, 'fetchAllPayableInstallmentsToReport']);
            Route::post('/monthly/report', [AdminInstallmentController::class, 'installmentMonthlyReport']);
            Route::post('/dateRange/report', [AdminInstallmentController::class, 'installmentDateRangeReport']);

        });
        Route::get('rate/name/{rate}', [OrderRateController::class, 'getRateName']);
    });
    Route::prefix("order")->group(function () {
        Route::post("/store", [V2OrderProductController::class, "storeOrder"]);
        Route::post("/verify", [V2OrderProductController::class, "verifyOrder"]);
        Route::post("/validate/discount/code", [V2DiscountController::class, "validateDiscountCode"]);

        Route::post('/enroll/profile/landing', [EnrollController::class, 'enrollProfileLanding']);
        Route::post('telegramCourse/enroll', [TelegramCourseContrller::class, 'telegramCourseEnroll']);

        Route::get("/item/randomFetch", [V2UserOrderItemController::class, "getRandomPurchasedOrderItem"]);
        // User Installment
        Route::prefix('installment')->group(function () {
            Route::post('/', [InstallmentController::class, 'fetchAllInstallments']);
            Route::get("/getPostInstallments/{postId}", [InstallmentController::class, "getPostInstallments"]);
            Route::get("/getDirectPostInstallments/{postId}", [InstallmentController::class, "getDirectPostInstallments"]);
            Route::post("/store", [InstallmentController::class, "storeInstallmentOrder"]);
            Route::post("/verifyPayment", [InstallmentController::class, "verifyPayment"]);

            Route::post("/individualPay", [InstallmentIndividualPaymentController::class, "individualPay"]);
            Route::post("verify/individualPay", [InstallmentIndividualPaymentController::class, "verifyIndividualPay"]);

            Route::get("/getDirectPostInstallments/{postId}", [InstallmentController::class, "getDirectPostInstallments"]);

            Route::post("/store/specialLink", [SpecilLinkInstallmentController::class, "storeInstallmentOrder"]);
            Route::post("/specialLink/verifyPayment", [SpecilLinkInstallmentController::class, "verifyPayment"]);
        });
    });
});
