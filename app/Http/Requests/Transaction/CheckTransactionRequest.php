<?php

namespace App\Http\Requests\Transaction;

use App\Models\Transaction;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CheckTransactionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return Transaction::checkUserAccess($this->input("user_id"));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            "id" => ["required", "numeric", "exists:transactions,id",],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'شناسه تراکنش',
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
