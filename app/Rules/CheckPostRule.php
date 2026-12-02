<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CheckPostRule implements Rule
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
        return $this->checkPost(postId: $value);
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message(): string
    {
        return 'متاسفانه در حال حاضر، امکان خرید این محصول وجود ندارد';
    }

    private function checkPost(int $postId): bool
    {
        $response = Http::acceptJson()
            ->baseUrl(config("services.ContentContainer.domainV2"))
            ->get(url: "/admin/post/" . $postId . "/is-valid");
        if (!$response->successful()) {
            Log::error("check-post:", $response->json());
            return false;
        }
        return $response->json()["data"];
    }
}
