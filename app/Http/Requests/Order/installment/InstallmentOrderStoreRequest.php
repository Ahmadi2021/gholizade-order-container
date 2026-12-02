<?php

namespace App\Http\Requests\Order\installment;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class InstallmentOrderStoreRequest extends FormRequest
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
            'payment_method' => ['required'],
            'post_id' => ['required'],
            'user_id' => ['required'],
        ];
    }

    public function attributes(): array
    {
        return [
            "payment_method" => " روش پرداخت",
            "post_id" => "شناسه پوست",
            "user_id" => "شناسه کاربر",
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'status' => "error",
            'message' => implode(' , ', $validator->errors()->all()),
            'data' => $validator->errors()
        ], 422));
    }
}
