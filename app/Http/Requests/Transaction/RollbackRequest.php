<?php

namespace App\Http\Requests\Transaction;

use App\Models\Transaction;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class RollbackRequest extends FormRequest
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
            "ids" => ["required", "array", "filled",],
            "ids.*" => ["required", "numeric", "exists:order_items,id",],
            "user_id" => ["required", "numeric", "exists:order_items,user_id",],
            "price" => ["required", "string",],
            "description" => ["required", "string",],
        ];
    }

    public function attributes(): array
    {
        return [
            "ids" => "شناسه های محصولات سفارش",
            "ids.*" => "شناسه محصول سفارش",
            "user_id" => "شناسه کاربر",
            "price" => "مبلغ",
            "description" => "توضیح",
            "type" => "نوع عملیات",
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json(
            data: [
                'status' => "error",
                'message' => implode(' , ', $validator->errors()->all()),
                'data' => $validator->errors()],
            status: 422));
    }
}
