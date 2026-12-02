<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CheckServiceItemRule implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param string $attribute
     * @param mixed $value
     * @return bool
     */
    public function passes($attribute, $value): bool
    {
        return $this->checkServiceItem(serviceItemId: $value);
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message(): string
    {
        return 'خدمت نامعتبر';
    }

    private function checkServiceItem(int $serviceItemId): bool
    {
        $response = Http::acceptJson()
            ->baseUrl(config("services.ContentContainer.domainV2",))
            ->get(url: "/admin/planning/system/service/item/" . $serviceItemId . "/is-valid");
        if (!$response->successful()) {
            Log::error("check-service-item-validation:" . PHP_EOL, $response->json());
            return false;
        }
        return $response->json()["data"];
    }
}
