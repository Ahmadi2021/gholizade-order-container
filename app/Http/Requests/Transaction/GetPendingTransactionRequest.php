<?php

namespace App\Http\Requests\Transaction;

use App\Models\Transaction;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class GetPendingTransactionRequest extends FormRequest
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
            "user_id" => ["required", "numeric",],
        ];
    }

    public function attributes(): array
    {
        return [
            "user_id" => "شناسه کاربر",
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

    public function failedAuthorization()
    {
        throw new HttpResponseException(response()->json(
            data: [
                'status' => "error",
                'message' => "مجوز دسترسی به تراکنش ها معتبر نمی باشد",
            ],
            status: 403));
    }
}
