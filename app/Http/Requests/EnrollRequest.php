<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EnrollRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            "user_id" => ["required", 'numeric',],
            "itemId" => ["required", "numeric",],
            "itemType" => ["required", "string",],
            "packageId" => ["required", "numeric",],
            "service_items" => ["array",],
            "service_items.*" => ["required", "numeric",],
        ];
    }
}
