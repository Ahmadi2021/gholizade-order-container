<?php

namespace App\Traits;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

trait SendNotificationTrait
{
    /**
     * Storing user's notification
     * in notification container
     * @param int $user
     * @param int $operator
     * @return void
     */
    private function storeNotification(int $user, int $operator): void
    {
        $name = Order::getUserName(userId: $user);
        $data = [
            "user_id" => $operator,
            "title" => "ایجاد پروفایل برای کاربر {$name} با خطا مواجه شد",
            "url" => env("APP_URL") . "/#",
            "seen" => 0,
        ];
        $response = Http::acceptJson()
            ->baseUrl(config("services.NotificationContainer.domain"))
            ->post(url: "/store", data: $data);
        if (!$response->successful())
            Log::error("store-notification:", $response->json());
    }

    private function notifyUser(int $user, string $title): void
    {
        $response = Http::acceptJson()
            ->baseUrl(config("services.NotificationContainer.domain"))
            ->post(
                url: "/store",
                data: [
                    "user_id" => $user,
                    "title" => $title,
                    "url" => env("APP_URL") . "/#",
                    "seen" => 0,
                ]);
        if (!$response->successful())
            Log::error("notify-user:" . PHP_EOL, $response->json());
    }
}
