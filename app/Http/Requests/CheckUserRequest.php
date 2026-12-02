<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CheckUserRequest extends FormRequest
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
            "user_id" => ["required","numeric", "exists:order_items,user_id"],
        ];
    }

    public function attributes(): array
    {
        return [
            "user_id"=>"شناسه کاربر",
        ];

    }

    /**
     * Get errors when exception has been occurred
     * @param Validator $validator
     * @return void
     */
    public function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(
            data: [
                "status" => "error",
                "message" => implode(",", $validator->errors()->all()),
                "data" => $validator->errors()],
            status: 422));
    }
}
