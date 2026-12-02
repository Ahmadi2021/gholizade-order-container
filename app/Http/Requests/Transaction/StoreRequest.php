<?php

namespace App\Http\Requests\Transaction;

use App\Models\Transaction;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class StoreRequest extends FormRequest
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
            "concern" => ["required", "string", Rule::in(Transaction::getConcern()),],
            "type" => ["required", "string", Rule::in([Transaction::INCREASE_TYPE, Transaction::DECREASE_TYPE]),],
            "description" => ["required", "string", "max:1024",],
            "price" => ["required", "string",],
            "by_user" => ["required", "numeric", "min:1",],
            "user_ids" => ["required", "array", "filled",],
            "user_ids.*" => ["required", "numeric", "min:1",],
        ];
    }

    public function attributes(): array
    {
        return [
            "concern" => "علت تراکنش",
            "type" => "نوع تراکنش",
            "description" => "توضیحات",
            "price" => "مبلغ",
            "by_user" => "توسط کاربر",
            "user_ids" => "کاربران",
            "user_ids.*" => "کاربر",
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            response()->json(
                data: [
                    'message' => implode(', ', $validator->errors()->all()),
                    'status' => 'error',
                    'data' => $validator->errors()->all(),
                ],
                status: Response::HTTP_UNPROCESSABLE_ENTITY
            ));
    }
}
