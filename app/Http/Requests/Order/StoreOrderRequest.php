<?php

namespace App\Http\Requests\Order;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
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
            "user_id" => ["required", "numeric"],
            "address_id" => ["nullable", "numeric"],
            "transport_id" => ["nullable", "numeric", "exists:transmissions,id"],
            "reagent" => ["nullable", "numeric"],
            "discount_code" => ["nullable", "string"],
        ];
    }

    public function messages()
    {
        return [];
    }

    public function attributes()
    {
        return [
            "user_id" => "شناسه کاربری",
            "address_id" => "شناسه آدرس",
            "reagent" => "پورسانت",
            "payment_method" => "روش پرداخت",
            "transport_id" => "شناسه جابجایی",
            "discount_code" => "کد تخفیف",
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

