<?php

namespace App\Http\Requests\Discount;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CheckCodeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            "code" => ["required", "string", "exists:discounts,code"],
            "user_id" => ["nullable", "numeric"],
            "carts" => ["nullable", "array"],
        ];
    }

    public function attributes()
    {
        return [
            "code" => "کد",
            "user_id" => "شناسه کاربری",
            "carts" => "سید خرید"
        ];
    }

    public function messages()
    {
        return [
            "code.exists" => "کد تخفیف نامعتبر",
            "user_id.exists" => " کد تخفیف متعلق به شما نمی باشد",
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
